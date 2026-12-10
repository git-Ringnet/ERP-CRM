<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketingSupplierTransaction extends Model
{
    use HasFactory;

    /** Tiền tố ghi chú của công nợ hãng nhập tay (đầu kỳ). */
    public const OPENING_PREFIX = '[Nợ đầu kỳ] ';

    /** Tiền tố ghi chú của bút toán trừ quỹ khi nghiệm thu sự kiện (không qua ticket). */
    public const SETTLEMENT_PREFIX = '[Quyết toán] ';

    protected $fillable = [
        'supplier_id',
        'marketing_supplier_fund_id',
        'marketing_event_id',
        'marketing_request_id',
        'type', // incoming, expense, receivable, collected
        'amount',
        'status', // pending, collected
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function fund()
    {
        return $this->belongsTo(MarketingSupplierFund::class, 'marketing_supplier_fund_id');
    }

    public function event()
    {
        return $this->belongsTo(MarketingEvent::class, 'marketing_event_id');
    }

    public function request()
    {
        return $this->belongsTo(MarketingRequest::class, 'marketing_request_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Công nợ nhập tay (không sinh từ ticket thanh toán) và hãng chưa trả: được sửa / xoá.
     * Nợ sinh từ ticket hoặc đã thu thì không cho sửa / xoá để giữ đúng sổ quỹ.
     */
    public function isEditableOpeningReceivable(): bool
    {
        return $this->type === 'receivable'
            && $this->status === 'pending'
            && $this->marketing_request_id === null
            && str_starts_with((string) $this->note, self::OPENING_PREFIX);
    }

    /** Nội dung công nợ nhập tay, bỏ tiền tố "[Nợ đầu kỳ]". */
    public function getOpeningNoteAttribute(): string
    {
        $note = (string) $this->note;
        return str_starts_with($note, self::OPENING_PREFIX) ? substr($note, strlen(self::OPENING_PREFIX)) : $note;
    }

    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'incoming'   => 'Đầu vào hãng cấp',
            'expense'    => 'Chi phí sự kiện',
            'receivable' => 'Hãng nợ (Chưa thu)',
            'collected'  => 'Đã thu nợ',
            'adjustment' => 'Điều chỉnh quỹ',
            'top_up'     => 'Bổ sung quỹ',
            default      => $this->type,
        };
    }
}
