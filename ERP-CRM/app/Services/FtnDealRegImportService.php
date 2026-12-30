<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FtnDealRegImportService
{
    private const FTN_TABS = ['Opportunity', 'Expired', 'Reject'];

    /** Trạng thái đã kết thúc / đang chờ xử lý trong ERP: file FTN không được ghi đè. */
    private const PROTECTED_STATUSES = [
        'closed_won' => 'Dự án đã Closed Won',
        'closed_lost' => 'Dự án đã Closed Lost',
        'cancelled' => 'Dự án đã hủy',
        'duplicate' => 'Dự án trùng',
        'submitted' => 'Dự án chưa được tiếp nhận',
        'pending' => 'Dự án chưa được tiếp nhận',
        'incomplete' => 'Dự án đang bị trả về, chờ Sales điều chỉnh',
    ];

    /**
     * Parse and validate an uploaded FTN Deal Reg Excel/CSV file (supports multi-tab Form update.xlsx
     * with Opportunity / Expired / Reject tabs as well as single-sheet templates).
     *
     * @return array{ok: bool, error?: string, valid: array, invalid: array, missing?: array, summary?: array}
     */
    public function parseAndPreview(string $filePath): array
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => 'File không đúng định dạng Excel/CSV hoặc bị lỗi: ' . $e->getMessage(),
                'valid' => [],
                'invalid' => [],
            ];
        }

        // Determine which sheets to scan: Opportunity / Expired / Reject if present, else active sheet
        $sheetsToScan = [];
        foreach ($spreadsheet->getAllSheets() as $candidate) {
            $title = trim($candidate->getTitle());
            foreach (self::FTN_TABS as $tabName) {
                if (strcasecmp($title, $tabName) === 0) {
                    $sheetsToScan[$tabName] = $candidate;
                    break;
                }
            }
        }
        if (empty($sheetsToScan)) {
            $active = $spreadsheet->getActiveSheet();
            $sheetsToScan[$active->getTitle() ?: 'Sheet1'] = $active;
        }

        // Preload projects and Sales users once for fast in-memory matching
        // FTN import must only ever match Fortinet projects. Eager-loading the
        // vendor also avoids a query for every row checked below.
        $projects = Project::with(['vendor', 'manager:id,email', 'secondaryManager:id,email'])->get();
        $usersByEmail = [];
        foreach (User::select('id', 'name', 'email')->whereNotNull('email')->get() as $u) {
            $em = mb_strtolower(trim((string) $u->email));
            if ($em !== '') {
                $usersByEmail[$em] = $u;
            }
        }
        $byCode = [];
        $byDealId = [];
        $byName = [];
        $byMst = [];
        foreach ($projects as $p) {
            // Mã dự án là định danh chính xác: giữ mọi dự án để báo rõ lỗi "không thuộc FTN" khi gõ nhầm mã
            if (!empty($p->code)) {
                $byCode[mb_strtolower(trim($p->code))] = $p;
            }
            // Các khóa dò mềm (deal ID, tên, MST) chỉ lấy dự án FTN, tránh trùng với dự án hãng khác
            if (!$p->isFtnProject()) {
                continue;
            }
            if (!empty($p->vendor_deal_id)) {
                $byDealId[mb_strtolower(trim($p->vendor_deal_id))][$p->id] = $p;
            }
            if (!empty($p->name)) {
                $byName[mb_strtolower(trim($p->name))][$p->id] = $p;
            }
            if (!empty($p->name_en)) {
                $byName[mb_strtolower(trim($p->name_en))][$p->id] = $p;
            }
            $mst = $this->normalizeTaxCode((string) $p->eu_tax_code);
            if ($mst !== '') {
                $byMst[$mst][] = $p;
            }
        }

        $valid = [];
        $newProjects = [];
        $invalid = [];
        $matchedAnyHeader = false;
        $matchedIds = [];
        $skippedTabs = [];

        foreach ($sheetsToScan as $tabLabel => $sheet) {
            $rows = $this->readSheetRows($sheet);
            if (count($rows) < 2) {
                continue;
            }

            // Locate header row within first 6 rows
            $headerIdx = null;
            $colMap = [];
            for ($i = 0; $i < min(6, count($rows)); $i++) {
                $mapped = $this->mapHeaderColumns($rows[$i]);
                if ($mapped !== null) {
                    $headerIdx = $i;
                    $colMap = $mapped;
                    break;
                }
            }

            if ($headerIdx === null) {
                $skippedTabs[] = $tabLabel;
                continue;
            }
            $matchedAnyHeader = true;

            $tabLower = mb_strtolower($tabLabel);
            $isRejectTab = str_contains($tabLower, 'reject');
            $isExpiredTab = str_contains($tabLower, 'expired');

            for ($r = $headerIdx + 1; $r < count($rows); $r++) {
                $row = $rows[$r];
                $excelRowNum = $r + 1;

                // Quick empty row check
                $hasData = false;
                foreach ($row as $cell) {
                    if ($cell !== null && trim((string) $cell) !== '') {
                        $hasData = true;
                        break;
                    }
                }
                if (!$hasData) {
                    continue;
                }

                $dealId = isset($colMap['deal_id']) ? trim((string) ($row[$colMap['deal_id']] ?? '')) : '';
                $projectCode = isset($colMap['project_code']) ? trim((string) ($row[$colMap['project_code']] ?? '')) : '';
                $projectName = isset($colMap['project_name']) ? trim((string) ($row[$colMap['project_name']] ?? '')) : '';
                $taxCode = isset($colMap['tax_code']) ? $this->normalizeTaxCode((string) ($row[$colMap['tax_code']] ?? '')) : '';
                $approvalStatus = isset($colMap['status']) ? trim((string) ($row[$colMap['status']] ?? '')) : '';
                $stage = isset($colMap['stage']) ? trim((string) ($row[$colMap['stage']] ?? '')) : '';
                $rawExpired = isset($colMap['expired_date']) ? ($row[$colMap['expired_date']] ?? null) : null;
                $nextStep = isset($colMap['next_step']) ? trim((string) ($row[$colMap['next_step']] ?? '')) : '';
                $note = isset($colMap['note']) ? trim((string) ($row[$colMap['note']] ?? '')) : '';

                // AM là điều kiện bắt buộc: dự án khớp phải có Sales / Distributor AM trùng email AM trong file
                $amEmails = [];
                foreach ($colMap['am'] ?? [] as $amIdx) {
                    array_push($amEmails, ...$this->extractEmails((string) ($row[$amIdx] ?? '')));
                }
                $amEmails = array_values(array_unique($amEmails));
                $amLabel = implode(', ', $amEmails);
                if (!$amEmails) {
                    $invalid[] = [
                        'type' => 'no_am',
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'identifier' => $projectCode ?: ($projectName ?: ($taxCode ?: '(Trống)')),
                        'end_user' => isset($colMap['end_user']) ? trim((string) ($row[$colMap['end_user']] ?? '')) : '',
                        'reason' => 'Thiếu email AM (cột Distributor AM / AM_TH) nên không đối chiếu được',
                    ];
                    continue;
                }
                $amMatches = fn (Project $p) => (bool) array_intersect($amEmails, $this->projectAmEmails($p));

                $timestamp = isset($colMap['timestamp']) ? $this->parseTimestamp($row[$colMap['timestamp']] ?? null) : null;

                $endUser = isset($colMap['end_user']) ? trim((string) ($row[$colMap['end_user']] ?? '')) : '';
                $euVi = isset($colMap['eu_name_vi']) ? trim((string) ($row[$colMap['eu_name_vi']] ?? '')) : $endUser;
                $euEn = isset($colMap['eu_name_en']) ? trim((string) ($row[$colMap['eu_name_en']] ?? '')) : '';
                $euAbbr = isset($colMap['eu_name_abbr']) ? trim((string) ($row[$colMap['eu_name_abbr']] ?? '')) : '';
                if ($endUser === '') {
                    $endUser = $euVi !== '' ? $euVi : $euEn;
                }
                $rawTaxCode = isset($colMap['tax_code']) ? trim((string) ($row[$colMap['tax_code']] ?? '')) : '';

                $identifierLabel = $projectCode ?: ($dealId ?: ($projectName ?: ($endUser ?: ($taxCode ?: '(Trống)'))));

                $project = $this->matchProjectInMemory(
                    $projectCode,
                    $dealId,
                    $projectName,
                    $taxCode,
                    $byCode,
                    $byDealId,
                    $byName,
                    $byMst,
                    $amMatches
                );

                if (!$project) {
                    $candidates = $this->ambiguousCandidates($projectCode, $dealId, $projectName, $taxCode, $byCode, $byDealId, $byName, $byMst);
                    $sameAm = array_filter($candidates, $amMatches);
                    $codes = fn (array $list) => implode(', ', array_slice(array_map(fn (Project $p) => $p->code, $list), 0, 10)) . (count($list) > 10 ? '...' : '');
                    if (count($sameAm) > 1) {
                        $invalid[] = [
                            'type' => 'ambiguous',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => $endUser,
                            'reason' => 'Khớp với nhiều dự án: ' . $codes($sameAm),
                        ];
                        continue;
                    }
                    if ($candidates !== []) {
                        $invalid[] = [
                            'type' => 'am_mismatch',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => $endUser,
                            'reason' => 'Khớp End User với dự án ' . $codes($candidates)
                                . ' nhưng AM khác (file: ' . $amLabel . '; ERP: '
                                . (implode(', ', array_unique(array_merge(...array_map(fn (Project $p) => $this->projectAmEmails($p), array_slice($candidates, 0, 3))))) ?: 'trống') . ')',
                        ];
                        continue;
                    }

                    // SAL-PRJ-040..043: Dự án chưa có trên hệ thống -> kiểm tra điều kiện tạo mới
                    if ($euVi === '' && $euEn === '') {
                        $invalid[] = [
                            'type' => 'new_missing_eu',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => '',
                            'reason' => 'Dự án mới thiếu End User nên không tạo được dự án',
                        ];
                        continue;
                    }
                    if ($rawTaxCode === '' || $taxCode === '') {
                        $invalid[] = [
                            'type' => 'new_missing_tax',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => $endUser,
                            'reason' => 'Dự án mới thiếu Tax Code (MST) nên không tạo được dự án',
                        ];
                        continue;
                    }
                    $salesUser = null;
                    foreach ($amEmails as $em) {
                        if (isset($usersByEmail[$em])) {
                            $salesUser = $usersByEmail[$em];
                            break;
                        }
                    }
                    if (!$salesUser) {
                        $invalid[] = [
                            'type' => 'new_no_sales',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => $endUser,
                            'reason' => 'Không tìm thấy tài khoản Sales trên hệ thống khớp với AM (' . $amLabel . ')',
                        ];
                        continue;
                    }
                    $expiredDate = $this->parseExcelDate($rawExpired);
                    if ($expiredDate === null && !$isRejectTab) {
                        $invalid[] = [
                            'type' => 'bad_date',
                            'tab' => $tabLabel,
                            'row' => $excelRowNum,
                            'identifier' => $identifierLabel,
                            'end_user' => $endUser,
                            'reason' => 'Thiếu hoặc sai định dạng Expired date',
                        ];
                        continue;
                    }

                    $mappedRegStatus = $this->resolveRegistrationStatus($tabLabel, $approvalStatus, $stage) ?? 'update_status';
                    $displayNewStatus = $isExpiredTab
                        ? 'Expired'
                        : ($isRejectTab ? 'Reject' : ($approvalStatus !== '' ? $approvalStatus : ($stage !== '' ? $stage : $tabLabel)));

                    $amRaw = isset($colMap['distributor_am_raw']) ? trim((string) ($row[$colMap['distributor_am_raw']] ?? '')) : '';
                    $netRaw = isset($colMap['net_value']) ? $row[$colMap['net_value']] : null;
                    $netVal = is_numeric($netRaw) ? (float) $netRaw : (float) preg_replace('/[^\d.]/', '', (string) $netRaw);
                    $estCloseDate = isset($colMap['est_close_date']) ? $this->parseExcelDate($row[$colMap['est_close_date']] ?? null) : null;
                    $dealTypeRaw = isset($colMap['deal_type']) ? mb_strtolower(trim((string) ($row[$colMap['deal_type']] ?? ''))) : '';
                    $dealType = str_contains($dealTypeRaw, 'trade') ? 'trade_up' : ($dealTypeRaw !== '' ? 'new_buy' : null);

                    $dedupeKey = ($taxCode !== '' ? $taxCode : mb_strtolower($endUser)) . '|' . $salesUser->id . '|' . mb_strtolower($projectName);

                    $newProjects[] = [
                        'dedupe_key' => $dedupeKey,
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'ftn_project_code' => $projectCode ?: $dealId,
                        'project_name' => $projectName !== '' ? $projectName : ($euVi !== '' ? $euVi : $euEn),
                        'end_user' => $endUser,
                        'eu_name_vi' => $euVi !== '' ? $euVi : $euEn,
                        'eu_name_en' => $euEn,
                        'eu_name_abbr' => $euAbbr,
                        'tax_code' => $rawTaxCode,
                        'address' => isset($colMap['address']) ? trim((string) ($row[$colMap['address']] ?? '')) : '',
                        'province' => isset($colMap['province']) ? trim((string) ($row[$colMap['province']] ?? '')) : '',
                        'work_with' => isset($colMap['work_with']) ? trim((string) ($row[$colMap['work_with']] ?? '')) : '',
                        'si_company' => isset($colMap['si_company']) ? trim((string) ($row[$colMap['si_company']] ?? '')) : '',
                        'si_pic_name' => isset($colMap['si_pic_name']) ? trim((string) ($row[$colMap['si_pic_name']] ?? '')) : '',
                        'si_pic_title' => isset($colMap['si_pic_title']) ? trim((string) ($row[$colMap['si_pic_title']] ?? '')) : '',
                        'si_pic_phone' => isset($colMap['si_pic_phone']) ? trim((string) ($row[$colMap['si_pic_phone']] ?? '')) : '',
                        'si_pic_email' => isset($colMap['si_pic_email']) ? trim((string) ($row[$colMap['si_pic_email']] ?? '')) : '',
                        'sales_user_id' => $salesUser->id,
                        'sales_name' => $salesUser->name,
                        'sales_email' => $salesUser->email,
                        'distributor_am' => $amRaw !== '' ? $amRaw : $amLabel,
                        'new_status' => $displayNewStatus,
                        'mapped_registration_status' => $mappedRegStatus,
                        'new_expired_date' => $expiredDate?->format('Y-m-d'),
                        'new_expired_date_display' => $expiredDate ? $expiredDate->format('d/m/Y') : '-',
                        'new_next_step' => $nextStep,
                        'note' => $note,
                        'net_value' => $netVal > 0 ? $netVal : null,
                        'est_close_date' => $estCloseDate?->format('Y-m-d'),
                        'deal_type' => $dealType,
                        'timestamp' => $timestamp?->format('Y-m-d H:i:s'),
                    ];
                    continue;
                }
                $matchedIds[$project->id] = true;

                if (!$project->isFtnProject()) {
                    $invalid[] = [
                        'type' => 'not_ftn',
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'identifier' => "{$project->code} - {$project->name}",
                        'end_user' => $endUser,
                        'reason' => 'Dự án không thuộc hãng FTN/Fortinet; file FTN không áp dụng cho dự án này',
                    ];
                    continue;
                }

                if ($protectedReason = $this->protectedReason($project)) {
                    $invalid[] = [
                        'type' => 'protected',
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'identifier' => "{$project->code} - {$project->name}",
                        'end_user' => $endUser,
                        'reason' => $protectedReason . '; giữ nguyên, không cập nhật từ file',
                    ];
                    continue;
                }

                $expiredDate = $this->parseExcelDate($rawExpired);
                if ($expiredDate === null && !$isRejectTab) {
                    $invalid[] = [
                        'type' => 'bad_date',
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'identifier' => "{$project->code} - {$project->name}",
                        'end_user' => $endUser,
                        'reason' => 'Thiếu hoặc sai định dạng Expired date',
                    ];
                    continue;
                }

                // Dự án đã được gia hạn trên ERP (vd. khôi phục từ Hết hạn kèm Expired date mới): dòng có Expired date
                // đã qua và cũ hơn ngày đang lưu là dữ liệu cũ, không được lùi ngày hay chuyển dự án về Hết hạn lại
                $currentExpiry = $project->vendor_quote_valid_until;
                if ($expiredDate && $currentExpiry && $expiredDate->lt(today()) && $expiredDate->lt($currentExpiry->copy()->startOfDay())) {
                    $invalid[] = [
                        'type' => 'protected',
                        'tab' => $tabLabel,
                        'row' => $excelRowNum,
                        'identifier' => "{$project->code} - {$project->name}",
                        'end_user' => $endUser,
                        'reason' => 'Dự án đã được gia hạn đến ' . $currentExpiry->format('d/m/Y') . ', Expired date trong file ('
                            . $expiredDate->format('d/m/Y') . ') cũ hơn; giữ nguyên, không cập nhật từ file',
                    ];
                    continue;
                }

                $mappedRegStatus = $this->resolveRegistrationStatus($tabLabel, $approvalStatus, $stage);
                $displayNewStatus = $isExpiredTab
                    ? 'Expired'
                    : ($isRejectTab ? 'Reject' : ($approvalStatus !== '' ? $approvalStatus : ($stage !== '' ? $stage : $tabLabel)));

                $valid[] = [
                    'tab' => $tabLabel,
                    'row' => $excelRowNum,
                    'project_id' => $project->id,
                    'project_code' => $project->code,
                    'project_name' => $project->name,
                    'end_user' => $endUser,
                    'ftn_project_code' => $projectCode ?: $dealId,
                    'old_status' => $project->ftn_status ?: $project->registration_status_badge['label'],
                    'new_status' => $displayNewStatus,
                    'mapped_registration_status' => $mappedRegStatus,
                    'old_expired_date' => $project->vendor_quote_valid_until ? $project->vendor_quote_valid_until->format('d/m/Y') : '-',
                    'new_expired_date' => $expiredDate ? $expiredDate->format('Y-m-d') : null,
                    'new_expired_date_display' => $expiredDate ? $expiredDate->format('d/m/Y') : '-',
                    'old_next_step' => $project->next_step ?: '-',
                    'new_next_step' => $nextStep,
                    'note' => $note,
                    'timestamp' => $timestamp?->format('Y-m-d H:i:s'),
                ];
            }
        }

        // Một dự án có nhiều dòng (vd. cả tab Opportunity và Expired): lấy dòng có Timestamp mới nhất
        $rowsPerProject = array_count_values(array_column($valid, 'project_id'));
        [$valid, $olderRows] = $this->keepLatestRowPerProject($valid);
        array_push($invalid, ...$olderRows);

        if (!empty($newProjects)) {
            [$newProjects, $olderNewRows] = $this->keepLatestNewRows($newProjects);
            array_push($invalid, ...$olderNewRows);
        }

        if (!$matchedAnyHeader) {
            return [
                'ok' => false,
                'error' => 'File không đúng mẫu sheet FTN (thiếu cột bắt buộc: Project Code/Mã dự án, Approval Status/Tình trạng, Expired date, Next Step History). Không có dữ liệu nào được cập nhật.',
                'valid' => [],
                'new_projects' => [],
                'invalid' => [],
            ];
        }

        // Chiều ngược lại: dự án FTN đang chạy trong ERP mà không khớp được dòng nào trong file
        $missing = $projects
            ->filter(fn (Project $p) => !isset($matchedIds[$p->id]) && $p->isFtnProject() && $p->isActiveForecastEligible())
            ->map(fn (Project $p) => [
                'project_id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'end_user' => $p->eu_name_vi ?: $p->eu_name_en,
                'tax_code' => $p->eu_tax_code,
                'status' => $p->registration_status_badge['label'],
            ])
            ->values()
            ->all();

        $byType = array_count_values(array_column($invalid, 'type'));

        return [
            'ok' => true,
            'valid' => $valid,
            'new_projects' => $newProjects,
            'invalid' => $invalid,
            'missing' => $missing,
            'summary' => [
                'total_rows' => count($valid) + count($newProjects) + count($invalid),
                'valid_rows' => count($valid),
                'valid_projects' => count($valid),
                'new_projects' => count($newProjects),
                'duplicated_projects' => count(array_filter($rowsPerProject, fn ($n) => $n > 1)),
                'unmatched' => ($byType['unmatched'] ?? 0) + ($byType['new_missing_eu'] ?? 0) + ($byType['new_missing_tax'] ?? 0) + ($byType['new_no_sales'] ?? 0),
                'ambiguous' => $byType['ambiguous'] ?? 0,
                'am_mismatch' => ($byType['am_mismatch'] ?? 0) + ($byType['no_am'] ?? 0),
                'protected' => $byType['protected'] ?? 0,
                'older' => $byType['older'] ?? 0,
                'other_invalid' => ($byType['bad_date'] ?? 0) + ($byType['not_ftn'] ?? 0),
                'skipped_tabs' => $skippedTabs,
            ],
        ];
    }

    /**
     * Apply validated preview rows to the database (logged by Project::LogsActivity + notify Sales PIC).
     */
    /** Độ dài tối đa các cột chuỗi của bảng projects (đọc 1 lần). */
    private ?array $projectColumnLengths = null;

    /** Các dòng tạo dự án mới bị lỗi ở lần import gần nhất: [['row' => ..., 'tab' => ..., 'name' => ..., 'error' => ...]] */
    private array $createFailures = [];

    public function createFailures(): array
    {
        return $this->createFailures;
    }

    /**
     * Cắt bớt các giá trị chuỗi dài hơn độ dài cột (vd tên dự án trên file FTN > 255 ký tự) để không làm lỗi cả lần import.
     */
    private function fitProjectColumns(array $data): array
    {
        $this->projectColumnLengths ??= collect(DB::select(
            "select COLUMN_NAME as c, CHARACTER_MAXIMUM_LENGTH as l from information_schema.COLUMNS
             where TABLE_SCHEMA = database() and TABLE_NAME = 'projects' and DATA_TYPE in ('varchar', 'char')"
        ))->mapWithKeys(fn ($r) => [$r->c => (int) $r->l])->all();

        foreach ($data as $column => $value) {
            $max = $this->projectColumnLengths[$column] ?? null;
            if ($max && is_string($value) && mb_strlen($value) > $max) {
                $data[$column] = rtrim(mb_substr($value, 0, $max - 1)) . '…';
            }
        }

        return $data;
    }

    public function applyUpdates(array $validRows): int
    {
        $updatedCount = 0;
        foreach ($validRows as $row) {
            $project = Project::find($row['project_id'] ?? 0);
            // Kiểm tra lại vì trạng thái có thể đã đổi sau bước xem trước
            if (!$project || !$project->isFtnProject() || $this->protectedReason($project)) {
                continue;
            }

            $updateData = [];
            if (!empty($row['new_expired_date'])) {
                $updateData['vendor_quote_valid_until'] = $row['new_expired_date'];
            }
            if (($row['new_status'] ?? '') !== '') {
                $tabPrefix = !empty($row['tab']) ? "[{$row['tab']}] " : '';
                $updateData['ftn_status'] = $tabPrefix . $row['new_status'];
            }
            // Dự án đang tạm dừng: chỉ đổi khi hãng báo kết thúc, không tự mở lại
            $keepOnHold = $project->registration_status === 'on_hold'
                && !in_array($row['mapped_registration_status'] ?? null, ['expired', 'vendor_rejected', 'closed_won', 'closed_lost', 'cancelled'], true);
            if (!empty($row['mapped_registration_status']) && !$keepOnHold) {
                $updateData['registration_status'] = $row['mapped_registration_status'];
            }
            $clearUpdateReminder = false;
            $newNextLines = $this->newNextStepLines($project->next_step, $row['new_next_step'] ?? '');
            if ($newNextLines) {
                // SAL-PRJ-036: giữ nguyên nội dung đã có, chỉ nối thêm các dòng chưa có. Cột Next Step History
                // trong file là lịch sử cộng dồn nên phải so từng dòng, không so cả khối
                $existingNext = trim((string) $project->next_step);
                $block = implode("\n", $newNextLines);
                $updateData['next_step'] = $existingNext === ''
                    ? $block
                    : $existingNext . "\n[FTN " . now()->format('d/m/Y') . '] ' . $block;

                // SAL-PRJ-034: mốc "đã cập nhật" là thời gian ghi ở dòng Next step mới nhất, không phải ngày upload.
                // Dùng cột riêng: không đụng last_sales_updated_at (mốc nhắc Forecast cuối tháng)
                $latestAt = $this->latestNextStepTime($newNextLines);
                if (!$project->last_next_step_updated_at || $latestAt->gt($project->last_next_step_updated_at)) {
                    $updateData['last_next_step_updated_at'] = $latestAt;
                    if ($latestAt->gt(now()->subDays(30))) {
                        $updateData['last_sales_reminded_at'] = null;
                        $updateData['missed_update_count'] = 0;
                        $clearUpdateReminder = true;
                    }
                }
            }
            if (!empty($row['ftn_project_code']) && empty($project->vendor_deal_id)) {
                $updateData['vendor_deal_id'] = $row['ftn_project_code'];
            }

            if (empty($updateData)) {
                continue;
            }

            $project->update($this->fitProjectColumns($updateData));
            if ($clearUpdateReminder) {
                // Thông báo nhắc Sales cập nhật (NotificationService::notifyProjectSalesUpdateRequested)
                Notification::where('type', 'project_update_requested')
                    ->where('is_read', false)
                    ->where('link', 'like', '%/projects/' . $project->id)
                    ->update(['is_read' => true]);
            }
            $updatedCount++;

            // Notify Sales PIC & Secondary PIC according to tab (Opportunity / Expired / Reject)
            $recipients = array_unique(array_filter([$project->manager_id, $project->secondary_manager_id]));
            $tab = $row['tab'] ?? 'FTN';
            $color = match (mb_strtolower($tab)) {
                'expired' => 'orange',
                'reject' => 'red',
                default => 'green',
            };
            $expDisplay = $row['new_expired_date_display'] ?? '-';
            $msg = "Dự án {$project->code} ({$project->name}) được cập nhật từ tab {$tab} (FTN): Trạng thái: {$row['new_status']}, Expired date: {$expDisplay}";
            if ($newNextLines) {
                $msg .= ', Next step mới: ' . mb_strimwidth(implode(' | ', $newNextLines), 0, 300, '...');
            }

            foreach ($recipients as $userId) {
                Notification::create([
                    'user_id' => $userId,
                    'type' => 'project_ftn_update',
                    'title' => "Cập nhật ĐKDA từ file FTN ({$tab})",
                    'message' => $msg,
                    'link' => route('projects.show', $project->id),
                    'icon' => 'file-excel',
                    'color' => $color,
                    'is_read' => false,
                ]);
            }
        }

        return $updatedCount;
    }

    /**
     * SAL-PRJ-041, 043: Tạo dự án mới từ các dòng chưa có trên hệ thống trong file FTN.
     */
    public function applyCreates(array $newRows): int
    {
        if (empty($newRows)) {
            return 0;
        }

        $ftnVendor = Supplier::where('name', 'like', '%Fortinet%')
            ->orWhere('code', 'like', '%FTN%')
            ->first();

        $createdCount = 0;
        $this->createFailures = [];
        foreach ($newRows as $row) {
            $tab = $row['tab'] ?? 'FTN';
            $regStatus = $row['mapped_registration_status'] ?: 'update_status';
            $projectStatus = match ($regStatus) {
                'closed_won' => 'completed',
                'closed_lost', 'cancelled' => 'cancelled',
                default => 'in_progress',
            };

            $workWith = mb_strtolower((string) ($row['work_with'] ?? ''));
            $hasSi = !empty($row['si_company']) && ($workWith === '' || str_contains($workWith, 'si'));
            $nextStep = trim((string) ($row['new_next_step'] ?? ''));
            $startDate = now()->toDateString();
            $endDate = $row['est_close_date']
                ?: ($row['new_expired_date'] ?: now()->addMonths(3)->toDateString());

            // Tên dự án trên file FTN có thể rất dài: giữ tên đầy đủ trong ghi chú, tên dự án cắt theo độ dài cột
            $note = $row['note'] ?: null;
            if (mb_strlen((string) $row['project_name']) > 255) {
                $note = trim('Tên dự án đầy đủ (FTN): ' . $row['project_name'] . ($note ? "\n" . $note : ''));
            }

            $data = $this->fitProjectColumns([
                'code' => $this->generateNextProjectCode(),
                'name' => $row['project_name'],
                'name_en' => $row['eu_name_en'] ?: null,
                'customer_name' => $row['eu_name_vi'],
                'address' => $row['address'] ?: null,
                'note' => $note,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $projectStatus,
                'manager_id' => $row['sales_user_id'],
                'vendor_id' => $ftnVendor?->id,
                'distributor_am' => $row['distributor_am'] ?: null,
                'assigned_team' => 'po_team',
                'eu_name_vi' => $row['eu_name_vi'],
                'eu_name_en' => $row['eu_name_en'] ?: null,
                'eu_name_abbr' => $row['eu_name_abbr'] ?: null,
                'eu_tax_code' => $row['tax_code'],
                'eu_province' => $row['province'] ?: null,
                'collaborate_type' => $hasSi ? 'partner' : 'end_user',
                'collaborate_company' => $hasSi ? $row['si_company'] : $row['eu_name_vi'],
                'collaborate_tax_code' => $hasSi ? null : $row['tax_code'],
                'collaborate_pic_name' => $row['si_pic_name'] ?: null,
                'collaborate_pic_title' => $row['si_pic_title'] ?: null,
                'collaborate_pic_phone' => $row['si_pic_phone'] ?: null,
                'collaborate_pic_email' => $row['si_pic_email'] ?: null,
                'net_to_tech_horizon' => $row['net_value'],
                'deal_type' => $row['deal_type'],
                'intake_status' => 'registered',
                'submitted_at' => $row['timestamp'] ?: now(),
                'registration_status' => $regStatus,
                'ftn_status' => "[{$tab}] " . ($row['new_status'] ?? $tab),
                'vendor_deal_id' => !empty($row['ftn_project_code']) ? $row['ftn_project_code'] : null,
                'vendor_quote_valid_until' => $row['new_expired_date'] ?: null,
                'next_step' => $nextStep !== '' ? $nextStep : null,
                'last_next_step_updated_at' => $nextStep !== '' ? $this->latestNextStepTime(preg_split('/\r\n|\r|\n/', $nextStep) ?: []) : null,
            ]);

            // Mỗi dòng một savepoint: 1 dòng lỗi không làm hủy cả lần import (cập nhật các dự án khác vẫn được lưu)
            try {
                $project = DB::transaction(fn () => Project::create($data));
            } catch (\Throwable $e) {
                $this->createFailures[] = [
                    'tab' => $tab,
                    'row' => $row['row'] ?? null,
                    'name' => $row['project_name'] ?? '',
                    'error' => $e->getMessage(),
                ];
                Log::error('FTN import: không tạo được dự án mới từ dòng ' . ($row['row'] ?? '?') . " ({$tab}): " . $e->getMessage());
                continue;
            }

            $createdCount++;

            if (!empty($row['sales_user_id'])) {
                $color = match (mb_strtolower($tab)) {
                    'expired' => 'orange',
                    'reject' => 'red',
                    default => 'green',
                };
                Notification::create([
                    'user_id' => $row['sales_user_id'],
                    'type' => 'project_ftn_update',
                    'title' => "Tạo ĐKDA mới từ file FTN ({$tab})",
                    'message' => "Dự án {$project->code} ({$project->name}) được tạo mới từ tab {$tab} của file FTN và gán cho bạn.",
                    'link' => route('projects.show', $project->id),
                    'icon' => 'file-excel',
                    'color' => $color,
                    'is_read' => false,
                ]);
            }
        }

        return $createdCount;
    }

    private function generateNextProjectCode(): string
    {
        $prefix = 'DA-';
        $codes = Project::where('code', 'like', $prefix . '%')->pluck('code');
        $maxNumber = 0;
        foreach ($codes as $code) {
            $numPart = substr($code, strlen($prefix));
            if (is_numeric($numPart)) {
                $maxNumber = max($maxNumber, (int) $numPart);
            }
        }

        $newNumber = $maxNumber + 1;
        $candidate = $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
        while (Project::where('code', $candidate)->exists()) {
            $newNumber++;
            $candidate = $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Khử trùng lặp các dòng tạo dự án mới trong cùng file (lấy dòng Timestamp mới nhất).
     *
     * @return array{0: array, 1: array}
     */
    private function keepLatestNewRows(array $rows): array
    {
        $winner = [];
        foreach ($rows as $i => $row) {
            $key = $row['dedupe_key'];
            $current = $winner[$key] ?? null;
            if ($current === null || strcmp((string) $row['timestamp'], (string) $rows[$current]['timestamp']) >= 0) {
                $winner[$key] = $i;
            }
        }

        $kept = [];
        $older = [];
        foreach ($rows as $i => $row) {
            if ($winner[$row['dedupe_key']] === $i) {
                $kept[] = $row;
                continue;
            }
            $latest = $rows[$winner[$row['dedupe_key']]];
            $older[] = [
                'type' => 'older',
                'tab' => $row['tab'],
                'row' => $row['row'],
                'identifier' => $row['project_name'],
                'end_user' => $row['end_user'],
                'reason' => sprintf(
                    'Dự án mới có dòng mới hơn: [%s] dòng %d (%s); dòng này không dùng',
                    $latest['tab'],
                    $latest['row'],
                    $latest['new_status']
                ),
            ];
        }

        return [$kept, $older];
    }

    /**
     * Các dòng Next step trong file chưa có trong nội dung đang lưu (so từng dòng, bỏ qua khoảng trắng,
     * hoa thường và nhãn "[FTN dd/mm/yyyy]" hệ thống tự thêm khi nối).
     *
     * @return string[]
     */
    private function newNextStepLines(?string $existing, ?string $incoming): array
    {
        $key = fn (string $line) => mb_strtolower(trim(preg_replace(['~^\s*\[FTN \d{1,2}/\d{1,2}/\d{4}\]\s*~u', '/\s+/u'], ['', ' '], $line)));
        $known = [];
        foreach (preg_split('/\R/u', (string) $existing) as $line) {
            if (trim($line) !== '') {
                $known[$key($line)] = true;
            }
        }

        $new = [];
        foreach (preg_split('/\R/u', (string) $incoming) as $line) {
            $k = $key($line);
            if ($k !== '' && !isset($known[$k])) {
                $known[$k] = true;
                $new[] = trim($line);
            }
        }

        return $new;
    }

    /**
     * Thời gian mới nhất ghi ở đầu các dòng Next step (dạng "2026-12-08 23:10:13 - ..."), không lấy thời gian
     * trong tương lai. Không dòng nào ghi thời gian thì tính là vừa cập nhật.
     */
    private function latestNextStepTime(array $lines): Carbon
    {
        $latest = null;
        foreach ($lines as $line) {
            if (preg_match('/^(\d{4}-\d{1,2}-\d{1,2}[ T]\d{1,2}:\d{2}(?::\d{2})?)/', $line, $m)) {
                try {
                    $at = Carbon::parse(str_replace('T', ' ', $m[1]));
                } catch (\Throwable) {
                    continue;
                }
                if ($at->lte(now()) && (!$latest || $at->gt($latest))) {
                    $latest = $at;
                }
            }
        }

        return $latest ?? now();
    }

    private function mapHeaderColumns(array $headerRow): ?array
    {
        $map = [];
        foreach ($headerRow as $idx => $raw) {
            $h = mb_strtolower(trim((string) $raw));
            $hNorm = trim(preg_replace('/[\s_\-]+/', ' ', $h));
            if ($hNorm === '') {
                continue;
            }

            // Các cột AM: Distributor AM, AM_VN, AM_TH, AM_VSS, Distributor AM_TechHorizon... (không lấy Fortinet AM)
            if (str_starts_with($hNorm, 'distributor am') || preg_match('/^am( |$)/', $hNorm)) {
                $map['am'][] = $idx;
                if ($hNorm === 'distributor am' && !isset($map['distributor_am_raw'])) {
                    $map['distributor_am_raw'] = $idx;
                }
                continue;
            }
            if (!isset($map['timestamp']) && $hNorm === 'timestamp') {
                $map['timestamp'] = $idx;
            } elseif (!isset($map['deal_id']) && (str_contains($hNorm, 'deal id') || str_contains($hNorm, 'dealreg') || str_contains($hNorm, 'deal reg'))) {
                $map['deal_id'] = $idx;
            } elseif (!isset($map['project_code']) && ($hNorm === 'project code' || str_contains($hNorm, 'mã dự án') || str_contains($hNorm, 'ma du an') || $hNorm === 'code')) {
                $map['project_code'] = $idx;
            } elseif (!isset($map['project_name']) && ($hNorm === 'project name' || str_contains($hNorm, 'tên dự án') || str_contains($hNorm, 'ten du an'))) {
                $map['project_name'] = $idx;
            } elseif (!isset($map['eu_name_vi']) && str_contains($hNorm, 'end user') && str_contains($hNorm, 'vietnamese')) {
                $map['eu_name_vi'] = $idx;
                $map['end_user'] = $map['end_user'] ?? $idx;
            } elseif (!isset($map['eu_name_en']) && str_contains($hNorm, 'end user') && str_contains($hNorm, 'english')) {
                $map['eu_name_en'] = $idx;
            } elseif (!isset($map['eu_name_abbr']) && str_contains($hNorm, 'end user') && str_contains($hNorm, 'abbreviated')) {
                $map['eu_name_abbr'] = $idx;
            } elseif (!isset($map['end_user']) && (str_contains($hNorm, 'end user') || str_contains($hNorm, 'khách hàng'))) {
                $map['end_user'] = $idx;
            } elseif (!isset($map['tax_code']) && (str_contains($hNorm, 'tax code') || str_contains($hNorm, 'mst') || str_contains($hNorm, 'mã số thuế'))) {
                $map['tax_code'] = $idx;
            } elseif (!isset($map['address']) && $hNorm === 'address') {
                $map['address'] = $idx;
            } elseif (!isset($map['province']) && $hNorm === 'province') {
                $map['province'] = $idx;
            } elseif (!isset($map['work_with']) && str_contains($hNorm, 'work with')) {
                $map['work_with'] = $idx;
            } elseif (!isset($map['si_company']) && (str_contains($hNorm, 'si/eu company') || str_contains($hNorm, 'si/eu_company'))) {
                $map['si_company'] = $idx;
            } elseif (!isset($map['si_pic_name']) && (str_contains($hNorm, 'si/eu pic name') || str_contains($hNorm, 'si/eu_pic name'))) {
                $map['si_pic_name'] = $idx;
            } elseif (!isset($map['si_pic_title']) && (str_contains($hNorm, 'si/eu pic job') || str_contains($hNorm, 'si/eu_pic job'))) {
                $map['si_pic_title'] = $idx;
            } elseif (!isset($map['si_pic_phone']) && (str_contains($hNorm, 'si/eu pic phone') || str_contains($hNorm, 'si/eu_pic phone'))) {
                $map['si_pic_phone'] = $idx;
            } elseif (!isset($map['si_pic_email']) && (str_contains($hNorm, 'si/eu pic email') || str_contains($hNorm, 'si/eu_pic email'))) {
                $map['si_pic_email'] = $idx;
            } elseif (!isset($map['net_value']) && (str_contains($hNorm, 'estimated value') || str_contains($hNorm, 'net to fortinet'))) {
                $map['net_value'] = $idx;
            } elseif (!isset($map['est_close_date']) && str_contains($hNorm, 'estimated close date')) {
                $map['est_close_date'] = $idx;
            } elseif (!isset($map['deal_type']) && str_contains($hNorm, 'deal type')) {
                $map['deal_type'] = $idx;
            } elseif (!isset($map['status']) && (str_contains($hNorm, 'approval status') || str_contains($hNorm, 'tình trạng') || str_contains($hNorm, 'trạng thái') || $hNorm === 'status' || str_contains($hNorm, 'registration status'))) {
                $map['status'] = $idx;
            } elseif (!isset($map['stage']) && $hNorm === 'stage') {
                $map['stage'] = $idx;
            } elseif (!isset($map['expired_date']) && (str_contains($hNorm, 'expired') || str_contains($hNorm, 'expiry') || str_contains($hNorm, 'hết hạn'))) {
                $map['expired_date'] = $idx;
            } elseif (!isset($map['next_step']) && (str_contains($hNorm, 'next step') || str_contains($hNorm, 'nextstep') || str_contains($hNorm, 'bước tiếp'))) {
                $map['next_step'] = $idx;
            } elseif (!isset($map['note']) && $hNorm === 'note') {
                $map['note'] = $idx;
            }
        }

        $hasIdentifier = isset($map['deal_id']) || isset($map['project_code']) || isset($map['project_name']) || isset($map['tax_code']);
        $hasRequiredFtnCols = (isset($map['status']) || isset($map['stage'])) && isset($map['expired_date']) && isset($map['next_step']);

        return ($hasIdentifier && $hasRequiredFtnCols) ? $map : null;
    }

    private function matchProjectInMemory(
        string $code,
        string $dealId,
        string $name,
        string $taxCode,
        array $byCode,
        array $byDealId,
        array $byName,
        array $byMst,
        callable $amMatches
    ): ?Project {
        // Mọi bước chỉ nhận dự án có AM khớp với file; khóa trùng nhiều dự án thì không đoán, thử tiếp thông tin khác
        $single = function (array $list) use ($amMatches): ?Project {
            $list = array_filter($list, $amMatches);
            return count($list) === 1 ? reset($list) : null;
        };

        foreach (array_filter([$code, $dealId], fn ($v) => $v !== '') as $key) {
            $k = mb_strtolower($key);
            if ($found = $single(isset($byCode[$k]) ? [$byCode[$k]] : [])) {
                return $found;
            }
            if ($found = $single($byDealId[$k] ?? [])) {
                return $found;
            }
        }
        if ($name !== '') {
            // Tên dự án hay trùng chung chung: loại các dự án có MST khác với MST trong file
            $found = $single(array_filter(
                $byName[mb_strtolower($name)] ?? [],
                fn (Project $p) => $this->taxCodesCompatible($taxCode, $this->normalizeTaxCode((string) $p->eu_tax_code))
            ));
            if ($found) {
                return $found;
            }
        }
        if ($taxCode !== '' && ($found = $single($byMst[$taxCode] ?? []))) {
            return $found;
        }

        return null;
    }

    /** Email trong một ô AM, vd. "Huong Trinh|huong.trinh@techhorizonvn.com". */
    private function extractEmails(string $value): array
    {
        preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $value, $m);

        return array_map('mb_strtolower', $m[0]);
    }

    /** Email AM của dự án trong ERP: Sales phụ trách chính, Sales phụ và Distributor AM lúc đăng ký. */
    private function projectAmEmails(Project $project): array
    {
        return array_values(array_unique([
            ...$this->extractEmails((string) $project->manager?->email),
            ...$this->extractEmails((string) $project->secondaryManager?->email),
            ...$this->extractEmails((string) $project->distributor_am),
        ]));
    }

    /**
     * Đọc dữ liệu sheet, ô công thức lấy giá trị đã lưu sẵn trong file. Không tính lại vì file tải từ
     * Google Sheets chứa hàm riêng (QUERY, IMPORTRANGE...) mà PhpSpreadsheet trả về #NAME?.
     */
    private function readSheetRows(Worksheet $sheet): array
    {
        $rows = $sheet->toArray(null, false, true, false);
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if (is_string($value) && str_starts_with($value, '=')) {
                    $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($c + 1) . ($r + 1));
                    if ($cell->isFormula()) {
                        $value = $cell->getOldCalculatedValue();
                    }
                }
                // Ô lỗi (#NAME?, #REF!, #N/A...) coi như trống
                if (is_string($value) && preg_match('~^#(NAME\?|REF!|N/A|VALUE!|DIV/0!|NUM!|NULL!|ERROR!)$~', trim($value))) {
                    $value = null;
                }
                $rows[$r][$c] = $value;
            }
        }

        return $rows;
    }

    /**
     * Chuẩn hóa MST để so khớp: chỉ giữ chữ số và bỏ số 0 ở đầu (Excel hay làm mất số 0 đầu của MST).
     */
    private function normalizeTaxCode(string $value): string
    {
        return ltrim(preg_replace('/\D+/', '', $value), '0');
    }

    /**
     * Hai MST (đã chuẩn hóa) không mâu thuẫn: một bên trống, giống nhau, hoặc là MST chi nhánh của nhau.
     */
    private function taxCodesCompatible(string $a, string $b): bool
    {
        return $a === '' || $b === '' || str_starts_with($a, $b) || str_starts_with($b, $a);
    }

    /**
     * Các dự án khớp một dòng trong file theo mã / End User, chưa xét AM (khi không xác định được duy nhất một dự án).
     *
     * @return Project[]
     */
    private function ambiguousCandidates(
        string $code,
        string $dealId,
        string $name,
        string $taxCode,
        array $byCode,
        array $byDealId,
        array $byName,
        array $byMst
    ): array {
        $found = [];
        foreach (array_filter([$code, $dealId], fn ($v) => $v !== '') as $key) {
            if ($p = $byCode[mb_strtolower($key)] ?? null) {
                $found[$p->id] = $p;
            }
            foreach ($byDealId[mb_strtolower($key)] ?? [] as $p) {
                $found[$p->id] = $p;
            }
        }
        if ($taxCode !== '') {
            foreach ($byMst[$taxCode] ?? [] as $p) {
                $found[$p->id] = $p;
            }
        }
        if ($name !== '') {
            foreach ($byName[mb_strtolower($name)] ?? [] as $p) {
                if ($this->taxCodesCompatible($taxCode, $this->normalizeTaxCode((string) $p->eu_tax_code))) {
                    $found[$p->id] = $p;
                }
            }
        }

        return array_values($found);
    }

    /**
     * Giữ một dòng cho mỗi dự án: Timestamp mới nhất thắng; dòng thiếu Timestamp coi là cũ nhất;
     * bằng nhau thì lấy dòng đọc sau cùng. Các dòng còn lại trả về để báo trong danh sách bỏ qua.
     *
     * @return array{0: array, 1: array}
     */
    private function keepLatestRowPerProject(array $rows): array
    {
        $winner = [];
        foreach ($rows as $i => $row) {
            $current = $winner[$row['project_id']] ?? null;
            if ($current === null || strcmp((string) $row['timestamp'], (string) $rows[$current]['timestamp']) >= 0) {
                $winner[$row['project_id']] = $i;
            }
        }

        $kept = [];
        $older = [];
        foreach ($rows as $i => $row) {
            if ($winner[$row['project_id']] === $i) {
                $kept[] = $row;
                continue;
            }
            $latest = $rows[$winner[$row['project_id']]];
            $older[] = [
                'type' => 'older',
                'tab' => $row['tab'],
                'row' => $row['row'],
                'identifier' => "{$row['project_code']} - {$row['project_name']}",
                'end_user' => $row['end_user'],
                'reason' => sprintf(
                    'Dự án có dòng mới hơn: [%s] dòng %d (%s%s); dòng này (%s, Timestamp %s) không dùng',
                    $latest['tab'],
                    $latest['row'],
                    $latest['new_status'],
                    $latest['timestamp'] ? ', Timestamp ' . $this->formatTimestamp($latest['timestamp']) : '',
                    $row['new_status'],
                    $row['timestamp'] ? $this->formatTimestamp($row['timestamp']) : 'trống'
                ),
            ];
        }

        return [$kept, $older];
    }

    private function formatTimestamp(string $value): string
    {
        return Carbon::parse($value)->format('d/m/Y H:i');
    }

    /**
     * Timestamp của Google Form: số serial Excel, hoặc chuỗi dạng m/d/Y H:i:s khi xuất CSV.
     */
    private function parseTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (is_numeric($value)) {
            return $this->parseExcelDate($value);
        }

        $str = trim((string) $value);
        foreach (['m/d/Y H:i:s', 'n/j/Y G:i:s', 'm/d/Y H:i', 'n/j/Y G:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
            $dt = \DateTime::createFromFormat('!' . $fmt, $str);
            $errors = \DateTime::getLastErrors();
            if ($dt && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return Carbon::instance($dt);
            }
        }

        return $this->parseExcelDate($str);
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
        // Validate strictly without rollover (so '1/26/2027' parses as m/d/Y, not rolled-over d/m/Y)
        foreach (['d/m/Y', 'j/n/Y', 'm/d/Y', 'n/j/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d'] as $fmt) {
            $dt = \DateTime::createFromFormat('!' . $fmt, $str);
            $errors = \DateTime::getLastErrors();
            if ($dt && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return Carbon::instance($dt);
            }
        }

        try {
            return Carbon::parse($str);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Lý do không được ghi đè dự án bằng dữ liệu file FTN, null nếu được phép cập nhật.
     */
    private function protectedReason(Project $project): ?string
    {
        if (isset(self::PROTECTED_STATUSES[$project->registration_status])) {
            return self::PROTECTED_STATUSES[$project->registration_status];
        }

        return match ($project->status) {
            'completed' => 'Dự án đã hoàn thành',
            'cancelled' => 'Dự án đã hủy',
            default => null,
        };
    }

    private function resolveRegistrationStatus(string $tabLabel, string $approvalStatus, string $stage): ?string
    {
        $tab = mb_strtolower(trim($tabLabel));
        if (str_contains($tab, 'expired')) {
            return 'expired';
        }
        if (str_contains($tab, 'reject')) {
            return 'vendor_rejected';
        }

        $combined = mb_strtolower(trim($approvalStatus . ' ' . $stage));
        if ($combined === '') {
            return null;
        }

        return match (true) {
            str_contains($combined, 'won') || str_contains($combined, 'thắng') => 'closed_won',
            str_contains($combined, 'lost') || str_contains($combined, 'thua') => 'closed_lost',
            str_contains($combined, 'reject') || str_contains($combined, 'từ chối') => 'vendor_rejected',
            str_contains($combined, 'expir') || str_contains($combined, 'hết hạn') => 'expired',
            str_contains($combined, 'cancel') || str_contains($combined, 'hủy') => 'cancelled',
            str_contains($combined, 'quot') || str_contains($combined, 'báo giá') => 'vendor_quoted',
            str_contains($combined, 'approv') || str_contains($combined, 'register') || str_contains($combined, 'đã đk') => 'update_status',
            str_contains($combined, 'process') || str_contains($combined, 'pending') || str_contains($combined, 'chờ') => 'vendor_processing',
            // Không rõ trạng thái (vd. Open): giữ nguyên trạng thái hiện tại của dự án
            default => null,
        };
    }
}
