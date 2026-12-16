<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Danh mục Phòng ban (cấu hình được).
 *
 * Nhân viên vẫn lưu tên phòng ban ở users.department (chuỗi) như trước; đổi tên ở đây thì
 * các bảng đang lưu tên phòng ban được cập nhật theo (xem RENAME_COLUMNS).
 */
class Department extends Model
{
    /** Các cột đang lưu tên phòng ban dạng chuỗi */
    public const RENAME_COLUMNS = [
        ['users', 'department'],
        ['user_groups', 'department'],
        ['department_kpis', 'department'],
        ['department_kpi_criteria', 'department'],
        ['technical_tickets', 'department'],
    ];

    protected $fillable = ['name', 'description', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static ?Collection $cache = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::$cache = null);
        static::deleted(fn () => static::$cache = null);
    }

    public static function allCached(): Collection
    {
        return static::$cache ??= static::orderBy('sort_order')->orderBy('name')->get();
    }

    public static function flushCache(): void
    {
        static::$cache = null;
    }

    public static function active(): Collection
    {
        return static::allCached()->where('is_active', true)->values();
    }

    /**
     * Tên phòng ban cho ô chọn: các phòng ban đang hoạt động, giữ cả giá trị hiện tại nếu không còn trong danh mục.
     */
    public static function options(?string $current = null): array
    {
        $names = static::active()->pluck('name')->all();
        $current = trim((string) $current);
        if ($current !== '' && !in_array(mb_strtolower($current), array_map('mb_strtolower', $names), true)) {
            $names[] = $current;
        }

        return $names;
    }

    public static function findByName(?string $name): ?self
    {
        $name = mb_strtolower(trim((string) $name));

        return $name === '' ? null : static::allCached()->first(fn ($d) => mb_strtolower($d->name) === $name);
    }

    public function members()
    {
        return User::where('department', $this->name);
    }

    /** Đổi tên và cập nhật mọi nơi đang lưu tên cũ */
    public function rename(string $newName): void
    {
        $old = $this->name;
        DB::transaction(function () use ($old, $newName) {
            $this->update(['name' => $newName]);
            if ($old === $newName) {
                return;
            }
            foreach (self::RENAME_COLUMNS as [$table, $column]) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    DB::table($table)->where($column, $old)->update([$column => $newName]);
                }
            }
        });
    }

    /** Số bản ghi đang dùng tên phòng ban này */
    public function usageCounts(): array
    {
        $counts = [];
        foreach (self::RENAME_COLUMNS as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $counts[$table] = DB::table($table)->where($column, $this->name)->count();
            }
        }

        return $counts;
    }
}
