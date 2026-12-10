<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketingSupplierFund extends Model
{
    use HasFactory;

    public const TYPE_BRAND = 'brand';
    public const TYPE_UNION = 'union';

    protected $fillable = [
        'fund_type',
        'supplier_id',
        'name',
        'quarter',
        'year',
        'amount',
        'used_amount',
        'remaining_amount',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount'           => 'decimal:2',
        'used_amount'      => 'decimal:2',
        'remaining_amount' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function isUnion(): bool
    {
        return $this->fund_type === self::TYPE_UNION;
    }

    /**
     * Tên chủ quỹ: tên hãng với Quỹ Hãng, "Quỹ Công đoàn" với quỹ công đoàn.
     */
    public function getOwnerNameAttribute(): string
    {
        return $this->isUnion() ? 'Quỹ Công đoàn' : ($this->supplier->name ?? 'Hãng');
    }

    /**
     * Danh sách quỹ cho ô "Trừ vào quỹ" khi nghiệm thu sự kiện.
     */
    public static function completionOptions(): array
    {
        return static::with('supplier:id,name')->latest()->get()->map(fn (self $f) => [
            'id'          => $f->id,
            'label'       => $f->owner_name . ' - ' . $f->name . ' (còn ' . number_format((float) $f->remaining_amount) . ' đ)',
            'fund_type'   => $f->fund_type ?: self::TYPE_BRAND,
            'supplier_id' => $f->supplier_id,
            'owner'       => mb_strtolower($f->owner_name),
            'fund_name'   => mb_strtolower(trim((string) $f->name)),
        ])->values()->all();
    }

    public function getFundTypeLabelAttribute(): string
    {
        return $this->isUnion() ? 'Quỹ Công đoàn' : 'Quỹ Hãng';
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transactions()
    {
        return $this->hasMany(MarketingSupplierTransaction::class, 'marketing_supplier_fund_id');
    }
}
