<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Import cơ cấu Phòng ban / Team, Line Manager và Leader từ file nhân sự.
 *
 * Cột nhận diện theo tiêu đề: Mã nhân viên, Tên nhân viên, Phòng ban, Team, Line Manager, Email.
 * Team có dạng "BU1/ Mr Tùng Team" được tách thành team con nhiều cấp.
 *
 * Leader tự xác định:
 * - Người có cấp dưới và có Line Manager ngoài phòng ban (hoặc không có Line Manager) là Leader của phòng ban và team của mình.
 * - Người là Line Manager của thành viên khác cùng team là Leader của team đó.
 * Import chỉ bổ sung, không xoá Leader / phòng ban đã khai báo tay.
 */
class TaskOrgImporter
{
    protected array $report = [
        'departments_created' => 0,
        'users_updated' => 0,
        'leaders_added' => 0,
        'unmatched' => [],
        'unmatched_managers' => [],
    ];

    public function import(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $rows = $sheet->toArray(null, true, true, false);
        if (count($rows) < 2) {
            throw new \RuntimeException('File không có dữ liệu.');
        }

        // Dòng tiêu đề: dòng đầu tiên (trong 10 dòng) có cột Tên nhân viên và Phòng ban
        $cols = [];
        $headerIndex = null;
        foreach (array_slice($rows, 0, 10, true) as $i => $row) {
            $cols = $this->detectColumns($row);
            if (isset($cols['name'], $cols['department'])) {
                $headerIndex = $i;
                break;
            }
        }
        if ($headerIndex === null) {
            throw new \RuntimeException('Không tìm thấy dòng tiêu đề có cột "Tên nhân viên" và "Phòng ban".');
        }
        $rows = array_slice($rows, $headerIndex + 1, null, true);

        DB::transaction(function () use ($rows, $cols) {
            $entries = [];
            foreach ($rows as $index => $row) {
                $name = $this->clean($row[$cols['name']] ?? null);
                $deptName = $this->clean($row[$cols['department']] ?? null);
                if ($name === '') {
                    continue;
                }
                $user = $this->matchUser(
                    $this->clean($row[$cols['code'] ?? -1] ?? null),
                    Str::lower($this->clean($row[$cols['email'] ?? -1] ?? null)),
                    $name
                );
                if (!$user) {
                    $this->report['unmatched'][] = 'Dòng ' . ($index + 1) . ": {$name}";
                    continue;
                }
                if ($deptName === '') {
                    continue;
                }
                $team = $this->clean($row[$cols['team'] ?? -1] ?? null);
                $top = $this->findOrCreate($deptName, null);
                $unit = $top;
                foreach (array_filter(array_map([$this, 'clean'], preg_split('#/#', $team))) as $teamName) {
                    if (Str::lower($teamName) === Str::lower($unit->name)) {
                        continue;
                    }
                    $unit = $this->findOrCreate($teamName, $unit->id);
                }
                $entries[] = [
                    'user' => $user,
                    'name' => $name,
                    'top' => $top,
                    'unit' => $unit,
                    'manager' => $this->clean($row[$cols['manager'] ?? -1] ?? null),
                ];
            }

            // Tên trong file -> user (dùng cho cột Line Manager)
            $byName = [];
            foreach ($entries as $e) {
                $byName[Str::lower($e['name'])] ??= $e['user'];
            }

            Department::flushCache();
            foreach ($entries as $e) {
                $manager = null;
                if ($e['manager'] !== '') {
                    $manager = $byName[Str::lower($e['manager'])] ?? $this->matchUser(null, '', $e['manager']);
                    if (!$manager) {
                        $this->report['unmatched_managers'][] = "{$e['name']} → {$e['manager']}";
                    }
                }
                $user = $e['user'];
                $user->forceFill([
                    'org_department_id' => $e['unit']->id,
                    'line_manager_id' => $manager && $manager->id !== $user->id ? $manager->id : null,
                ]);
                if ($user->isDirty()) {
                    $user->saveQuietly();
                    $this->report['users_updated']++;
                }
            }

            // Leader
            $unitOf = collect($entries)->mapWithKeys(fn ($e) => [$e['user']->id => $e]);
            foreach ($entries as $e) {
                $user = $e['user'];
                $managerId = $user->line_manager_id;
                $managerEntry = $managerId ? $unitOf->get($managerId) : null;
                $managerOutside = !$managerEntry || $managerEntry['top']->id !== $e['top']->id;
                $hasReports = collect($entries)->contains(fn ($o) => $o['user']->line_manager_id === $user->id);
                // Chỉ người có cấp dưới mới là Leader phòng ban (bỏ qua tài khoản phụ / người chưa khai Line Manager)
                if ($managerOutside && $hasReports) {
                    $this->addLeader($e['top'], $user);
                    $this->addLeader($e['unit'], $user);
                }
                $managesTeammate = collect($entries)->contains(fn ($o) => $o['user']->line_manager_id === $user->id && $o['unit']->id === $e['unit']->id);
                if ($managesTeammate) {
                    $this->addLeader($e['unit'], $user);
                }
            }
        });

        TaskAccess::flush();

        return $this->report;
    }

    protected function detectColumns(array $header): array
    {
        $cols = [];
        foreach ($header as $i => $label) {
            $l = Str::lower(Str::ascii($this->clean($label)));
            if ($l === '') {
                continue;
            }
            if (str_contains($l, 'ma nhan vien') || $l === 'ma nv') {
                $cols['code'] ??= $i;
            } elseif (str_contains($l, 'ten nhan vien') || $l === 'ho ten' || $l === 'ten') {
                $cols['name'] ??= $i;
            } elseif (str_contains($l, 'phong ban')) {
                $cols['department'] ??= $i;
            } elseif (str_contains($l, 'line manager') || str_contains($l, 'quan ly truc tiep')) {
                $cols['manager'] ??= $i;
            } elseif (str_starts_with($l, 'team') || str_contains($l, 'nhom')) {
                $cols['team'] ??= $i;
            } elseif (str_contains($l, 'email')) {
                $cols['email'] ??= $i;
            }
        }

        return $cols;
    }

    protected function clean($value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value));
    }

    protected function matchUser(?string $code, string $email, string $name): ?User
    {
        if ($code) {
            if ($u = User::where('employee_code', $code)->first()) {
                return $u;
            }
        }
        if ($email !== '') {
            if ($u = User::whereRaw('LOWER(email) = ?', [$email])->first()) {
                return $u;
            }
        }
        $byName = User::where('name', $name)->get();

        return $byName->count() === 1 ? $byName->first() : null;
    }

    protected function findOrCreate(string $name, ?int $parentId): Department
    {
        $existing = Department::query()
            ->where(fn ($q) => $parentId ? $q->where('parent_id', $parentId) : $q->whereNull('parent_id'))
            ->get()
            ->first(fn ($d) => Str::lower($this->clean($d->name)) === Str::lower($name));
        if ($existing) {
            return $existing;
        }
        $this->report['departments_created']++;

        return Department::create([
            'name' => $name,
            'parent_id' => $parentId,
            'sort_order' => (int) Department::where('parent_id', $parentId)->max('sort_order') + 1,
        ]);
    }

    protected function addLeader(Department $department, User $user): void
    {
        $exists = DB::table('department_leaders')->where('department_id', $department->id)->where('user_id', $user->id)->exists();
        if (!$exists) {
            $department->leaders()->attach($user->id);
            $this->report['leaders_added']++;
        }
    }
}
