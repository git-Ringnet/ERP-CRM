<?php

namespace App\Services;

use App\Models\Project;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class FtnDealRegImportService
{
    /**
     * Parse and validate an uploaded FTN Deal Reg Excel/CSV file without persisting changes.
     *
     * @return array{ok: bool, error?: string, valid: array, invalid: array}
     */
    public function parseAndPreview(string $filePath): array
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => 'File không đúng định dạng Excel/CSV hoặc bị lỗi: ' . $e->getMessage(),
                'valid' => [],
                'invalid' => [],
            ];
        }

        // Prefer a sheet named FTN / Fortinet / Deal Reg if present, otherwise active sheet
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($spreadsheet->getAllSheets() as $candidate) {
            $title = mb_strtolower(trim($candidate->getTitle()));
            if (str_contains($title, 'ftn') || str_contains($title, 'fortinet') || str_contains($title, 'deal')) {
                $sheet = $candidate;
                break;
            }
        }

        $rows = $sheet->toArray(null, true, true, false);
        if (count($rows) < 2) {
            return [
                'ok' => false,
                'error' => 'File không đúng mẫu sheet FTN (không có dòng dữ liệu). Không có dữ liệu nào được cập nhật.',
                'valid' => [],
                'invalid' => [],
            ];
        }

        // Locate header row within first 5 rows
        $headerIdx = null;
        $colMap = [];
        for ($i = 0; $i < min(5, count($rows)); $i++) {
            $mapped = $this->mapHeaderColumns($rows[$i]);
            if ($mapped !== null) {
                $headerIdx = $i;
                $colMap = $mapped;
                break;
            }
        }

        if ($headerIdx === null) {
            return [
                'ok' => false,
                'error' => 'File không đúng mẫu sheet FTN (thiếu cột bắt buộc: Mã dự án/Deal ID, Tình trạng dự án, Expired date, Next step). Không có dữ liệu nào được cập nhật.',
                'valid' => [],
                'invalid' => [],
            ];
        }

        $valid = [];
        $invalid = [];

        for ($r = $headerIdx + 1; $r < count($rows); $r++) {
            $row = $rows[$r];
            $excelRowNum = $r + 1;

            // Skip completely empty rows
            $nonEmpty = array_filter($row, fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $dealId = isset($colMap['deal_id']) ? trim((string) ($row[$colMap['deal_id']] ?? '')) : '';
            $projectCode = isset($colMap['project_code']) ? trim((string) ($row[$colMap['project_code']] ?? '')) : '';
            $projectName = isset($colMap['project_name']) ? trim((string) ($row[$colMap['project_name']] ?? '')) : '';
            $ftnStatus = isset($colMap['status']) ? trim((string) ($row[$colMap['status']] ?? '')) : '';
            $rawExpired = isset($colMap['expired_date']) ? $row[$colMap['expired_date']] ?? null : null;
            $nextStep = isset($colMap['next_step']) ? trim((string) ($row[$colMap['next_step']] ?? '')) : '';

            $identifierLabel = $projectCode ?: ($dealId ?: ($projectName ?: '(Trống)'));
            $project = $this->findMatchingProject($projectCode, $dealId, $projectName);

            if (!$project) {
                $invalid[] = [
                    'row' => $excelRowNum,
                    'identifier' => $identifierLabel,
                    'reason' => 'Không tìm thấy dự án trên hệ thống',
                ];
                continue;
            }

            $expiredDate = $this->parseExcelDate($rawExpired);
            if ($expiredDate === null) {
                $invalid[] = [
                    'row' => $excelRowNum,
                    'identifier' => "{$project->code} - {$project->name}",
                    'reason' => 'Thiếu hoặc sai định dạng Expired date',
                ];
                continue;
            }

            $valid[] = [
                'row' => $excelRowNum,
                'project_id' => $project->id,
                'project_code' => $project->code,
                'project_name' => $project->name,
                'old_status' => $project->ftn_status ?: $project->registration_status_label,
                'new_status' => $ftnStatus !== '' ? $ftnStatus : ($project->ftn_status ?: $project->registration_status_label),
                'mapped_registration_status' => $this->mapRegistrationStatus($ftnStatus),
                'old_expired_date' => $project->vendor_quote_valid_until ? $project->vendor_quote_valid_until->format('d/m/Y') : '-',
                'new_expired_date' => $expiredDate->format('Y-m-d'),
                'new_expired_date_display' => $expiredDate->format('d/m/Y'),
                'old_next_step' => $project->next_step ?: '-',
                'new_next_step' => $nextStep,
            ];
        }

        return [
            'ok' => true,
            'valid' => $valid,
            'invalid' => $invalid,
        ];
    }

    /**
     * Apply validated preview rows to the database (each update is logged by Project::LogsActivity).
     */
    public function applyUpdates(array $validRows): int
    {
        $updatedCount = 0;
        foreach ($validRows as $row) {
            $project = Project::find($row['project_id'] ?? 0);
            if (!$project) {
                continue;
            }

            $updateData = [
                'vendor_quote_valid_until' => $row['new_expired_date'],
            ];

            if (($row['new_status'] ?? '') !== '') {
                $updateData['ftn_status'] = $row['new_status'];
            }
            if (!empty($row['mapped_registration_status'])) {
                $updateData['registration_status'] = $row['mapped_registration_status'];
            }
            if (array_key_exists('new_next_step', $row) && $row['new_next_step'] !== '') {
                $updateData['next_step'] = $row['new_next_step'];
            }

            $project->update($updateData);
            $updatedCount++;
        }

        return $updatedCount;
    }

    private function mapHeaderColumns(array $headerRow): ?array
    {
        $map = [];
        foreach ($headerRow as $idx => $raw) {
            $h = mb_strtolower(trim((string) $raw));
            $hNorm = preg_replace('/[\s_\-]+/', ' ', $h);
            if ($hNorm === '') {
                continue;
            }

            if (!isset($map['deal_id']) && (str_contains($hNorm, 'deal id') || str_contains($hNorm, 'dealreg') || str_contains($hNorm, 'deal reg') || $hNorm === 'id deal')) {
                $map['deal_id'] = $idx;
            } elseif (!isset($map['project_code']) && (str_contains($hNorm, 'mã dự án') || str_contains($hNorm, 'ma du an') || $hNorm === 'project code' || $hNorm === 'code')) {
                $map['project_code'] = $idx;
            } elseif (!isset($map['project_name']) && (str_contains($hNorm, 'tên dự án') || str_contains($hNorm, 'ten du an') || str_contains($hNorm, 'project name'))) {
                $map['project_name'] = $idx;
            } elseif (!isset($map['status']) && (str_contains($hNorm, 'tình trạng') || str_contains($hNorm, 'trạng thái') || $hNorm === 'status' || str_contains($hNorm, 'registration status'))) {
                $map['status'] = $idx;
            } elseif (!isset($map['expired_date']) && (str_contains($hNorm, 'expired') || str_contains($hNorm, 'expiry') || str_contains($hNorm, 'hết hạn'))) {
                $map['expired_date'] = $idx;
            } elseif (!isset($map['next_step']) && (str_contains($hNorm, 'next step') || str_contains($hNorm, 'nextstep') || str_contains($hNorm, 'bước tiếp'))) {
                $map['next_step'] = $idx;
            }
        }

        $hasIdentifier = isset($map['deal_id']) || isset($map['project_code']) || isset($map['project_name']);
        $hasRequiredFtnCols = isset($map['status']) && isset($map['expired_date']) && isset($map['next_step']);

        return ($hasIdentifier && $hasRequiredFtnCols) ? $map : null;
    }

    private function findMatchingProject(string $code, string $dealId, string $name): ?Project
    {
        if ($code !== '') {
            $p = Project::where('code', $code)->first();
            if ($p) {
                return $p;
            }
        }
        if ($dealId !== '') {
            $p = Project::where('vendor_deal_id', $dealId)->first();
            if ($p) {
                return $p;
            }
        }
        if ($name !== '') {
            $p = Project::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orWhereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])
                ->first();
            if ($p) {
                return $p;
            }
        }

        return null;
    }

    private function parseExcelDate(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
            } catch (\Throwable $e) {
                return null;
            }
        }

        $str = trim((string) $value);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'm/d/Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $str);
            } catch (\Throwable $e) {
                // try next format
            }
        }

        try {
            return Carbon::parse($str);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function mapRegistrationStatus(string $status): ?string
    {
        $s = mb_strtolower(trim($status));
        if ($s === '') {
            return null;
        }

        return match (true) {
            str_contains($s, 'won') || str_contains($s, 'thắng') => 'closed_won',
            str_contains($s, 'lost') || str_contains($s, 'thua') => 'closed_lost',
            str_contains($s, 'reject') || str_contains($s, 'từ chối') => 'vendor_rejected',
            str_contains($s, 'expir') || str_contains($s, 'hết hạn') => 'expired',
            str_contains($s, 'cancel') || str_contains($s, 'hủy') => 'cancelled',
            str_contains($s, 'quot') || str_contains($s, 'báo giá') => 'vendor_quoted',
            str_contains($s, 'approv') || str_contains($s, 'register') || str_contains($s, 'đã đk') => 'registered',
            str_contains($s, 'process') || str_contains($s, 'pending') || str_contains($s, 'chờ') => 'vendor_processing',
            default => null,
        };
    }
}
