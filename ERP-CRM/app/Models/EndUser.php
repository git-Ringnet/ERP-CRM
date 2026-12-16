<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * End User (EU): khách hàng cuối của dự án / đơn bán.
 * Tách riêng khỏi danh sách Khách hàng (Partner – bên mua hàng của mình).
 */
class EndUser extends Model
{
    protected $fillable = [
        'name',
        'name_en',
        'abbr',
        'tax_code',
        'tax_key',
        'province',
        'industry',
        'address',
        'contact_name',
        'contact_position',
        'contact_phone',
        'contact_email',
        'note',
        'created_by',
    ];

    /** Các trường bổ sung từ ĐKDA / SO khi EU đang để trống (không ghi đè dữ liệu đã có). */
    private const FILLABLE_FROM_SOURCE = [
        'name_en', 'abbr', 'tax_code', 'province', 'industry', 'address',
        'contact_name', 'contact_position', 'contact_phone', 'contact_email',
    ];

    protected static function booted(): void
    {
        static::saving(function (EndUser $eu) {
            $eu->tax_key = self::normalizeTaxCode($eu->tax_code);
        });
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('name_en', 'like', "%{$search}%")
                ->orWhere('abbr', 'like', "%{$search}%")
                ->orWhere('tax_code', 'like', "%{$search}%")
                ->orWhere('contact_name', 'like', "%{$search}%")
                ->orWhere('contact_phone', 'like', "%{$search}%")
                ->orWhere('contact_email', 'like', "%{$search}%");
        });
    }

    /** MST chuẩn hóa để so khớp: bỏ khoảng trắng, dấu chấm, nháy; chữ thường. Giá trị giữ chỗ (N/A...) -> null. */
    public static function normalizeTaxCode(?string $tax): ?string
    {
        if (Sale::isPlaceholderEu($tax)) {
            return null;
        }
        $key = mb_strtolower(preg_replace("/[\s.'`]+/u", '', (string) $tax));

        return $key !== '' ? mb_substr($key, 0, 100) : null;
    }

    /**
     * Tìm EU theo MST (ưu tiên) hoặc đúng tên; chưa có thì tạo mới.
     * EU đã có: chỉ bổ sung các trường đang trống, không ghi đè thông tin đã chỉnh sửa trong danh sách EU.
     */
    public static function syncFrom(array $data): ?self
    {
        $name = trim((string) ($data['name'] ?? ''));
        if (Sale::isPlaceholderEu($name)) {
            $name = '';
        }
        $taxKey = self::normalizeTaxCode($data['tax_code'] ?? null);
        if ($name === '' && $taxKey === null) {
            return null;
        }

        $eu = null;
        if ($taxKey !== null) {
            $eu = self::where('tax_key', $taxKey)->orderBy('id')->first();
        }
        if (!$eu && $name !== '') {
            $eu = self::where('name', $name)
                ->when($taxKey !== null, fn ($q) => $q->whereNull('tax_key'))
                ->orderBy('id')->first();
        }

        $clean = [];
        foreach (self::FILLABLE_FROM_SOURCE as $field) {
            $val = trim((string) ($data[$field] ?? ''));
            if ($val !== '' && !Sale::isPlaceholderEu($val)) {
                $clean[$field] = $val;
            }
        }

        if (!$eu) {
            if ($name === '') {
                return null; // Không tạo EU chỉ có MST mà không có tên
            }

            return self::create(array_merge($clean, [
                'name' => $name,
                'created_by' => $data['created_by'] ?? auth()->id(),
            ]));
        }

        $missing = [];
        foreach ($clean as $field => $val) {
            if (blank($eu->{$field})) {
                $missing[$field] = $val;
            }
        }
        if ($missing) {
            $eu->update($missing);
        }

        return $eu;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name . ($this->abbr ? " ({$this->abbr})" : '');
    }
}
