<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class Project extends Model
{
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        // Thông tin EU của ĐKDA -> danh sách End User (không tạo vào danh sách Khách hàng)
        static::saving(function (Project $project) {
            $euFields = ['eu_name_vi', 'eu_name_en', 'eu_tax_code'];
            if ($project->isDirty($euFields) || (!$project->end_user_id && ($project->eu_name_vi || $project->eu_name_en))) {
                $eu = $project->syncEndUser();
                if ($eu || $project->isDirty($euFields)) {
                    $project->end_user_id = $eu?->id;
                }
            }
        });

        // Sales sửa S/N ở ĐKDA -> cập nhật S/N trên Yêu cầu đặt hàng gửi PO Team (chiều Sales -> PO Team)
        static::updated(function (Project $project) {
            // SO của dự án không nhập EU riêng -> theo EU của dự án
            if ($project->wasChanged('end_user_id')) {
                Sale::where('project_id', $project->id)
                    ->where(fn ($q) => $q->whereNull('end_user_id')->orWhere('end_user_id', $project->getOriginal('end_user_id')))
                    ->where(fn ($q) => $q->whereNull('eu_name')->orWhere('eu_name', ''))
                    ->update(['end_user_id' => $project->end_user_id]);
            }
            if ($project->wasChanged('sn_numbers')) {
                $project->syncSerialNumbersToOrderRequests((string) $project->getOriginal('sn_numbers'));
            }
        });
    }

    /** Chuẩn hóa danh sách S/N để so sánh: tách theo dấu phẩy/chấm phẩy/xuống dòng, bỏ trùng, sắp xếp. */
    public static function normalizeSerialList(?string $value): array
    {
        $list = array_values(array_unique(array_filter(array_map(
            fn ($s) => strtoupper(trim($s)),
            preg_split('/[,;\r\n]+/', (string) $value)
        ))));
        sort($list);

        return $list;
    }

    /**
     * Đồng bộ S/N của ĐKDA sang các dòng Yêu cầu đặt hàng của đơn bán thuộc dự án:
     * chỉ cập nhật dòng chưa đặt PO (hoặc mới ở PO nháp), chưa có S/N hoặc đang dùng đúng S/N cũ của ĐKDA
     * (không ghi đè S/N Sales nhập riêng cho từng dòng).
     *
     * @return int số dòng được cập nhật
     */
    public function syncSerialNumbersToOrderRequests(string $oldSnNumbers = ''): int
    {
        $old = self::normalizeSerialList($oldSnNumbers);
        $new = self::normalizeSerialList($this->sn_numbers);
        $newValue = implode(', ', $new);

        $saleIds = Sale::where('project_id', $this->id)->pluck('id');
        if ($saleIds->isEmpty()) {
            return 0;
        }

        $count = 0;
        SaleOrderRequestItem::where('is_cancelled', false)
            ->whereHas('saleOrderRequest', fn ($q) => $q->whereIn('sale_id', $saleIds)
                ->where('status', '!=', SaleOrderRequest::STATUS_COMPLETED))
            // Dòng đã đặt PO thật (không phải nháp / đã hủy) giữ nguyên S/N như lúc đặt hàng
            ->whereDoesntHave('purchaseOrderItems.purchaseOrder', fn ($q) => $q->whereNotIn('status', ['draft', 'cancelled']))
            ->get()
            ->each(function (SaleOrderRequestItem $item) use ($old, $newValue, &$count) {
                $current = self::normalizeSerialList($item->serial_number);
                if (!empty($current) && $current !== $old) {
                    return; // S/N riêng của dòng -> giữ nguyên
                }
                if (implode(', ', $current) === $newValue) {
                    return;
                }
                $item->serial_number = $newValue !== '' ? $newValue : null;
                $item->save();
                $count++;
            });

        return $count;
    }

    protected $fillable = [
        'code',
        'name',
        'name_en',
        'customer_id',
        'end_user_id',
        'customer_name',
        'address',
        'description',
        'budget',
        'start_date',
        'end_date',
        'status',
        'manager_id',
        'secondary_manager_id',
        'note',
        'marketing_event_id',
        // Distributor
        'vendor_id',
        'distributor_am',
        'assigned_team',
        // End-User
        'eu_name_vi',
        'eu_name_en',
        'eu_name_abbr',
        'eu_tax_code',
        'eu_province',
        'eu_industry',
        // Collaboration
        'collaborate_type',
        'collaborate_customer_id',
        'collaborate_company',
        'collaborate_tax_code',
        'collaborate_pic_name',
        'collaborate_pic_title',
        'collaborate_pic_phone',
        'collaborate_pic_email',
        // Project enhancements
        'estimated_close_months',
        'bom_file',
        'bom_data',
        'net_to_tech_horizon',
        'stage',
        'deal_type',
        'special_request_type',
        'special_request_note',
        'sn_numbers',
        // SLA Intake
        'initial_sla_due_at',
        'submitted_at',
        'initial_processed_at',
        'initial_processed_by',
        'intake_status',
        'intake_note',
        'duplicate_sales_info',
        'duplicate_vendor_sales_info',
        'duplicate_response_note',
        'duplicate_response_at',
        'duplicate_response_by',
        'registration_status',
        'ftn_status',
        // Vendor Response SLA
        'vendor_submitted_at',
        'vendor_due_at',
        'vendor_reminder_count',
        'last_vendor_reminded_at',
        'vendor_deal_id',
        'vendor_quote_file',
        'vendor_quote_note',
        'vendor_quote_valid_until',
        // Sales Update
        'forecast_stage',
        'support_request_type',
        'support_request_note',
        'next_step',
        'last_sales_updated_at',
        'last_next_step_updated_at',
        'last_sales_reminded_at',
        'sales_reminder_count',
        'missed_update_count',
        // Close Deal
        'close_reason',
        'close_note',
        'po_code',
        'order_value',
        'order_date',
        'return_undo_snapshot',
    ];

    protected $casts = [
        'duplicate_response_at' => 'datetime',
        'return_undo_snapshot' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'budget' => 'decimal:2',
        'net_to_tech_horizon' => 'decimal:2',
        'order_value' => 'decimal:2',
        'bom_file' => 'array',
        'vendor_quote_file' => 'array',
        'initial_sla_due_at' => 'datetime',
        'submitted_at' => 'datetime',
        'initial_processed_at' => 'datetime',
        'vendor_submitted_at' => 'datetime',
        'vendor_due_at' => 'datetime',
        'last_vendor_reminded_at' => 'datetime',
        'last_sales_updated_at' => 'datetime',
        'last_next_step_updated_at' => 'datetime',
        'last_sales_reminded_at' => 'datetime',
        'vendor_quote_valid_until' => 'date',
        'order_date' => 'date',
    ];

    // --- Relationships ---

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    /** End User (EU) của dự án – danh sách EU riêng, không lẫn vào Khách hàng (Partner). */
    public function endUser()
    {
        return $this->belongsTo(EndUser::class);
    }

    /** Lưu/liên kết thông tin EU của dự án vào danh sách End User. */
    public function syncEndUser(): ?EndUser
    {
        $isEu = $this->collaborate_type === 'end_user';

        return EndUser::syncFrom([
            'name' => $this->eu_name_vi ?: $this->eu_name_en,
            'name_en' => $this->eu_name_en,
            'abbr' => $this->eu_name_abbr,
            'tax_code' => $this->eu_tax_code,
            'province' => $this->eu_province,
            'industry' => $this->eu_industry,
            'address' => $this->address,
            // Làm cùng EU: người liên hệ là người của EU
            'contact_name' => $isEu ? $this->collaborate_pic_name : null,
            'contact_position' => $isEu ? $this->collaborate_pic_title : null,
            'contact_phone' => $isEu ? $this->collaborate_pic_phone : null,
            'contact_email' => $isEu ? $this->collaborate_pic_email : null,
            'created_by' => $this->manager_id,
        ]);
    }

    public function vendor()
    {
        return $this->belongsTo(Supplier::class, 'vendor_id');
    }

    public function collaborateCustomer()
    {
        return $this->belongsTo(Customer::class, 'collaborate_customer_id');
    }

    public function duplicateResponder()
    {
        return $this->belongsTo(User::class, 'duplicate_response_by');
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function secondaryManager()
    {
        return $this->belongsTo(User::class, 'secondary_manager_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'project_followers', 'project_id', 'user_id')->withTimestamps();
    }

    public function initialProcessedBy()
    {
        return $this->belongsTo(User::class, 'initial_processed_by');
    }

    public function marketingEvent()
    {
        return $this->belongsTo(MarketingEvent::class, 'marketing_event_id');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class);
    }

    public function opportunities()
    {
        return $this->hasMany(Opportunity::class);
    }

    public function saleItems()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function exports()
    {
        return $this->hasMany(Export::class, 'project_id');
    }

    public function vendorQuoteVersions()
    {
        return $this->hasMany(ProjectVendorQuote::class)->orderBy('version_number', 'desc');
    }

    public function notes()
    {
        return $this->hasMany(ProjectRegistrationNote::class)->orderBy('created_at', 'asc');
    }

    public function statusUpdates()
    {
        return $this->hasMany(ProjectStatusUpdate::class)->orderBy('created_at', 'desc');
    }

    public function technicalTickets()
    {
        return $this->hasMany(TechnicalTicket::class, 'project_id')->orderBy('created_at', 'desc');
    }

    /**
     * Get list of all chronological updates made by Sales and PM on this project.
     * Format: [H:i j.n.Y] Role: Content
     * 
     * @return array
     */
    public function getTimelineUpdates(): array
    {
        $entries = [];

        // 1. Sales monthly / periodic status updates
        $statusUpdates = $this->relationLoaded('statusUpdates') ? $this->statusUpdates : $this->statusUpdates()->get();
        foreach ($statusUpdates as $su) {
            $stageText = match ($su->forecast_stage) {
                'budget_quote' => 'Đã báo giá dự toán',
                'bidding' => 'Đang đấu thầu',
                'waiting_result' => 'Chờ kết quả thầu',
                'close_deal' => 'Chốt hợp đồng',
                default => $su->forecast_stage ?: 'Cập nhật tiến độ',
            };
            
            $details = [];
            if (!empty($stageText)) {
                $details[] = $stageText;
            }
            if (!empty($su->support_request_note)) {
                $details[] = $su->support_request_note;
            } elseif (!empty($su->support_request_type)) {
                $details[] = $su->support_request_type;
            }

            $content = implode(' - ', $details);
            $time = $su->created_at ? $su->created_at->format('H:i j.n.Y') : '';
            $entries[] = [
                'time' => $time,
                'created_at' => $su->created_at,
                'role' => 'Sales',
                'formatted' => "[{$time}] Sales: {$content}",
            ];
        }

        // 2. PM and Sales conversation notes
        $notes = $this->relationLoaded('notes') ? $this->notes : $this->notes()->get();
        foreach ($notes as $note) {
            $role = ($note->user_role === 'pm' || ($note->user && (in_array($note->user->department, ['PM', 'PO', 'PM Team', 'PO Team']) || $note->user->hasRole('pm_staff')))) ? 'PM' : 'Sales';
            $time = $note->created_at ? $note->created_at->format('H:i j.n.Y') : '';
            $content = trim((string)$note->content);
            if (!empty($content)) {
                $entries[] = [
                    'time' => $time,
                    'created_at' => $note->created_at,
                    'role' => $role,
                    'formatted' => "[{$time}] {$role}: {$content}",
                ];
            }
        }

        // 3. PM vendor quote submissions
        $vendorQuotes = $this->relationLoaded('vendorQuoteVersions') ? $this->vendorQuoteVersions : $this->vendorQuoteVersions()->get();
        foreach ($vendorQuotes as $vq) {
            $time = $vq->created_at ? $vq->created_at->format('H:i j.n.Y') : '';
            $vqContent = "Đã nộp báo giá Hãng v" . ($vq->version ?? $vq->version_number ?? '1') . ($vq->note ? ": {$vq->note}" : '');
            $entries[] = [
                'time' => $time,
                'created_at' => $vq->created_at,
                'role' => 'PM',
                'formatted' => "[{$time}] PM: {$vqContent}",
            ];
        }

        // 4. Initial note from registration
        if (!empty($this->note)) {
            $time = $this->created_at ? $this->created_at->format('H:i j.n.Y') : '';
            $entries[] = [
                'time' => $time,
                'created_at' => $this->created_at,
                'role' => 'Sales',
                'formatted' => "[{$time}] Sales: " . trim((string)$this->note),
            ];
        }

        // Sort by created_at desc (newest first)
        usort($entries, function ($a, $b) {
            $tA = $a['created_at'] ? $a['created_at']->timestamp : 0;
            $tB = $b['created_at'] ? $b['created_at']->timestamp : 0;
            return $tB <=> $tA;
        });

        return $entries;
    }

    /**
     * Get formatted updates text for export / table display
     * 
     * @param bool $allUpdates If true, returns all updates separated by newline; if false, returns latest update.
     * @return string
     */
    public function getFormattedUpdatesSummary(bool $allUpdates = true): string
    {
        $updates = $this->getTimelineUpdates();
        if (empty($updates)) {
            $time = $this->created_at ? $this->created_at->format('H:i j.n.Y') : '';
            return "[{$time}] Sales: Đăng ký dự án ban đầu";
        }

        if (!$allUpdates) {
            return $updates[0]['formatted'];
        }

        return implode("\n", array_column($updates, 'formatted'));
    }

    /**
     * Find or auto-create Customer record in customers table from Project details
     */
    public function findOrCreateCustomerFromProject(): ?Customer
    {
        // 1. If collaborate_customer_id exists and points to a valid Customer
        if ($this->collaborate_customer_id) {
            $cust = Customer::find($this->collaborate_customer_id);
            if ($cust) return $cust;
        }

        // 2. If partner info is filled (collaborate_type === 'partner')
        if ($this->collaborate_type === 'partner' && !empty($this->collaborate_company)) {
            $customer = null;
            if (!empty($this->collaborate_tax_code)) {
                $customer = Customer::where('tax_code', trim($this->collaborate_tax_code))->first();
            }
            if (!$customer) {
                $customer = Customer::where('name', trim($this->collaborate_company))->first();
            }

            if (!$customer) {
                $customer = Customer::create([
                    'name' => trim($this->collaborate_company),
                    'tax_code' => $this->collaborate_tax_code ?: null,
                    'phone' => $this->collaborate_pic_phone ?: null,
                    'email' => $this->collaborate_pic_email ?: null,
                    'address' => $this->address ?: null,
                    'type' => 'normal',
                ]);
            }

            // Create Contact if customer has none
            if ($customer && $customer->contacts()->count() === 0) {
                $picName = $this->collaborate_pic_name ?: ($this->manager ? $this->manager->name : $customer->name);
                $customer->contacts()->create([
                    'name' => $picName,
                    'first_name' => $picName,
                    'position' => $this->collaborate_pic_title ?: 'P.I.C',
                    'phone' => $this->collaborate_pic_phone ?: ($customer->phone ?: ''),
                    'email' => $this->collaborate_pic_email ?: ($customer->email ?: ''),
                    'is_primary' => true,
                ]);
            }

            // Update project with customer ID
            $this->update([
                'collaborate_customer_id' => $customer->id,
                'customer_id' => $this->customer_id ?: $customer->id,
            ]);

            return $customer;
        }

        // 3. If customer_id exists and points to a valid Customer
        if ($this->customer_id) {
            $cust = Customer::find($this->customer_id);
            if ($cust) {
                // Làm cùng EU: người liên hệ là của EU, không thêm vào khách hàng
                if ($this->collaborate_type !== 'end_user' && $cust->contacts()->count() === 0) {
                    $picName = $this->collaborate_pic_name ?: ($this->manager ? $this->manager->name : $cust->name);
                    $cust->contacts()->create([
                        'name' => $picName,
                        'first_name' => $picName,
                        'position' => $this->collaborate_pic_title ?: 'P.I.C',
                        'phone' => $this->collaborate_pic_phone ?: ($cust->phone ?: ''),
                        'email' => $this->collaborate_pic_email ?: ($cust->email ?: ''),
                        'is_primary' => true,
                    ]);
                }
                return $cust;
            }
        }

        // 4. Thông tin EU không còn tự tạo thành Khách hàng (EU lưu ở danh sách End User riêng).
        //    Chỉ gợi ý khách hàng đã có sẵn đúng MST của EU (khi làm trực tiếp với EU), không ghi vào dự án.
        if ($this->collaborate_type === 'end_user' && !empty($this->eu_tax_code)) {
            $taxKey = EndUser::normalizeTaxCode($this->eu_tax_code);
            if ($taxKey !== null) {
                return Customer::whereNotNull('tax_code')
                    ->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(tax_code), CHAR(39), ''), CHAR(96), ''), ' ', ''), '.', '')) = ?", [$taxKey])
                    ->first();
            }
        }

        return null;
    }

    // --- Helper Methods ---

    /**
     * Helper to add working days excluding Saturday and Sunday
     */
    public static function addWorkingDays(Carbon $date, int $days): Carbon
    {
        $d = $date->copy();
        while ($days > 0) {
            $d->addDay();
            if (!$d->isWeekend()) {
                $days--;
            }
        }
        return $d;
    }

    /**
     * Helper to add working hours excluding weekends
     */
    public static function addWorkingHours(\Carbon\CarbonInterface $date, int $hours): \Carbon\CarbonInterface
    {
        $d = $date->copy();
        while ($hours > 0) {
            $d->addHour();
            if ($d->isWeekend()) {
                $d = $d->next(\Carbon\Carbon::MONDAY)->setTime(8, 0, 0);
            }
            $hours--;
        }
        return $d;
    }

    /**
     * Is initial 4-hour processing SLA overdue?
     */
    public function getIsInitialOverdueAttribute(): bool
    {
        if ($this->intake_status === 'pending' && $this->initial_sla_due_at) {
            return now()->greaterThan($this->initial_sla_due_at);
        }
        return false;
    }

    /**
     * Initial 4h SLA status badge details
     */
    public function getInitialSlaStatusAttribute(): array
    {
        if ($this->intake_status !== 'pending') {
            return [
                'label' => 'Đã tiếp nhận',
                'color' => 'bg-green-100 text-green-800',
                'is_overdue' => false,
            ];
        }

        if ($this->is_initial_overdue) {
            $overdueMinutes = max(1, (int) abs(now()->diffInMinutes($this->initial_sla_due_at)));
            $overdueText = $this->formatHoursMinutes($overdueMinutes);
            return [
                'label' => "🔴 Quá hạn tiếp nhận ({$overdueText})",
                'color' => 'bg-red-100 text-red-800 font-bold border border-red-300',
                'is_overdue' => true,
            ];
        }

        if (!$this->initial_sla_due_at) {
            return [
                'label' => '⏳ Hạn tiếp nhận: --',
                'color' => 'bg-amber-100 text-amber-800',
                'is_overdue' => false,
            ];
        }

        $remainingSeconds = max(0, now()->diffInSeconds($this->initial_sla_due_at, false));
        $remainingMinutes = (int) ceil($remainingSeconds / 60);
        $remainingText = $this->formatHoursMinutes($remainingMinutes);
        return [
            'label' => "⏳ Hạn tiếp nhận: Còn {$remainingText}",
            'color' => 'bg-amber-100 text-amber-800',
            'is_overdue' => false,
        ];
    }

    /**
     * Format a duration in minutes into hours and minutes (e.g. "3h 15p", "3h", "45p").
     */
    private function formatHoursMinutes(int $totalMinutes): string
    {
        $totalMinutes = max(0, $totalMinutes);
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        if ($hours > 0 && $minutes > 0) {
            return "{$hours}h {$minutes}p";
        }
        if ($hours > 0) {
            return "{$hours}h";
        }

        return "{$minutes}p";
    }

    /**
     * Is Vendor Response SLA overdue?
     */
    public function getIsVendorOverdueAttribute(): bool
    {
        if (in_array($this->registration_status, ['vendor_processing', 'vendor_reminded', 'processing']) && $this->vendor_due_at) {
            return now()->greaterThan($this->vendor_due_at);
        }
        return false;
    }

    /**
     * Vendor SLA status badge details
     */
    public function getVendorSlaStatusAttribute(): array
    {
        if (in_array($this->registration_status, ['vendor_quoted', 'closed_won', 'update_status'])) {
            return [
                'label' => 'Hãng đã báo giá',
                'color' => 'bg-green-100 text-green-800',
                'is_overdue' => false,
            ];
        }

        if ($this->is_vendor_overdue) {
            $daysOverdue = now()->diffInDays($this->vendor_due_at);
            return [
                'label' => "🔴 Quá hạn Hãng phản hồi ({$daysOverdue} ngày)",
                'color' => 'bg-red-100 text-red-800 font-bold border border-red-300',
                'is_overdue' => true,
            ];
        }

        if ($this->vendor_due_at) {
            $daysRemaining = ceil(now()->diffInHours($this->vendor_due_at, false) / 24);
            return [
                'label' => "⏳ Chờ Hãng (Còn {$daysRemaining} ngày)",
                'color' => 'bg-blue-100 text-blue-800',
                'is_overdue' => false,
            ];
        }

        return [
            'label' => 'Chưa gửi Hãng',
            'color' => 'bg-gray-100 text-gray-800',
            'is_overdue' => false,
        ];
    }

    /**
     * Check if this project belongs to Fortinet (FTN) / PO Team flow.
     */
    public function isFtnProject(): bool
    {
        if ($this->assigned_team === 'po_team') {
            return true;
        }
        $vendor = $this->relationLoaded('vendor') ? $this->vendor : $this->vendor()->first();
        if ($vendor && (stripos((string) $vendor->name, 'Fortinet') !== false || stripos((string) $vendor->code, 'FTN') !== false)) {
            return true;
        }
        return false;
    }

    /**
     * First vendor quote timestamp (used as 1-month timer start for non-FTN projects).
     */
    public function getFirstVendorQuoteAtAttribute(): ?\Carbon\Carbon
    {
        $firstQuote = $this->relationLoaded('vendorQuoteVersions')
            ? $this->vendorQuoteVersions->sortBy('created_at')->first()
            : $this->vendorQuoteVersions()->orderBy('created_at', 'asc')->first();

        return $firstQuote?->created_at;
    }

    /**
     * Whether this project requires monthly Sales status updates until converted to an order or cancelled.
     */
    public function isSalesUpdateEligible(): bool
    {
        if (in_array($this->registration_status, ['closed_won', 'closed_lost', 'cancelled', 'expired', 'vendor_rejected', 'duplicate'], true)) {
            return false;
        }
        if (in_array($this->status, ['completed', 'cancelled'], true)) {
            return false;
        }
        $hasActiveSale = $this->relationLoaded('sales')
            ? $this->sales->where('status', '!=', 'cancelled')->isNotEmpty()
            : $this->sales()->where('status', '!=', 'cancelled')->exists();
        if ($hasActiveSale) {
            return false;
        }

        if (in_array($this->registration_status, ['update_status', 'registered'], true)) {
            return true;
        }

        // Non-FTN projects: also require monthly status update 1 month after first vendor quote
        if (!$this->isFtnProject()) {
            $hasQuoted = $this->registration_status === 'vendor_quoted' || $this->first_vendor_quote_at !== null;
            if ($hasQuoted) {
                return true;
            }
        }

        return false;
    }

    /**
     * SAL-PRJ-021..025: Dự án thuộc trạng thái Approved / Active cho luồng Forecast.
     */
    public function isActiveForecastEligible(): bool
    {
        if (in_array($this->registration_status, [
            'submitted', 'pending', 'incomplete', 'processing',
            'vendor_rejected', 'duplicate', 'closed_won', 'closed_lost', 'cancelled', 'expired',
        ], true)) {
            return false;
        }

        return !in_array($this->status, ['completed', 'cancelled'], true);
    }

    /** Dự án hết hạn / bị hãng từ chối: tách ra tab riêng, không hiện chung ở các tab danh sách. */
    public const VENDOR_CLOSED_STATUSES = ['expired', 'vendor_rejected'];

    /** Số ngày trước Expired date bắt đầu cảnh báo sắp hết hạn. */
    public const EXPIRY_WARNING_DAYS = 5;

    public function scopeWithoutVendorClosed(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('projects.registration_status')
            ->orWhereNotIn('projects.registration_status', self::VENDOR_CLOSED_STATUSES));
    }

    /**
     * Ngày hết hạn bảo hộ: dự án FTN ưu tiên Expired date từ file hãng, còn lại theo ngày hết hạn của dự án.
     */
    public function getExpiryDateAttribute(): ?\Carbon\Carbon
    {
        return ($this->isFtnProject() ? $this->vendor_quote_valid_until : null) ?? $this->end_date;
    }

    /**
     * Số ngày còn lại đến Expired date (âm = đã quá hạn), null nếu dự án không cần theo dõi hạn.
     */
    public function getDaysToExpiryAttribute(): ?int
    {
        $expiry = $this->expiry_date;
        if (!$expiry || !$this->isActiveForecastEligible()) {
            return null;
        }
        $hasOrder = $this->relationLoaded('sales')
            ? $this->sales->where('status', '!=', 'cancelled')->isNotEmpty()
            : $this->sales()->where('status', '!=', 'cancelled')->exists();

        return $hasOrder ? null : (int) today()->diffInDays($expiry->copy()->startOfDay(), false);
    }

    /**
     * Dự án đang chạy (chưa có đơn hàng) sắp hết hạn hoặc đã quá Expired date.
     */
    public static function expiryAlertProjects(?callable $scope = null): \Illuminate\Support\Collection
    {
        $limit = today()->addDays(self::EXPIRY_WARNING_DAYS)->toDateString();

        return static::activeForecast()
            ->with(['vendor', 'sales', 'manager'])
            ->where(fn ($q) => $q->whereDate('end_date', '<=', $limit)->orWhereDate('vendor_quote_valid_until', '<=', $limit))
            ->when($scope, fn ($q) => $scope($q))
            ->get()
            ->filter(fn ($p) => $p->days_to_expiry !== null && $p->days_to_expiry <= self::EXPIRY_WARNING_DAYS)
            ->sortBy('days_to_expiry')
            ->values();
    }

    /**
     * ID dự án theo cảnh báo hết hạn: 'expiring_soon' (còn 0-5 ngày) hoặc 'expiry_passed' (đã quá Expired date).
     */
    public static function expiryAlertIds(string $alert): array
    {
        return static::expiryAlertProjects()
            ->filter(fn ($p) => $alert === 'expiry_passed' ? $p->days_to_expiry < 0 : $p->days_to_expiry >= 0)
            ->pluck('id')
            ->all();
    }

    /**
     * Có thể chuyển tay sang Hết hạn / Hãng từ chối: dự án đã được tiếp nhận và chưa kết thúc.
     */
    public function canMarkVendorOutcome(): bool
    {
        return !in_array($this->registration_status, [
            'submitted', 'pending', 'incomplete', 'duplicate',
            'vendor_rejected', 'closed_won', 'closed_lost', 'cancelled', 'expired',
        ], true) && !in_array($this->status, ['completed', 'cancelled'], true);
    }

    /**
     * Còn hoàn tác được kết quả tiếp nhận (Trả về / Dự án trùng / Đã đăng ký) về trạng thái trước đó.
     * Đã đăng ký: chỉ khi dự án chưa đi tiếp bước nào sau tiếp nhận (chưa có báo giá hãng, chưa hoàn tất ĐKDA).
     */
    public function canUndoReturn(): bool
    {
        if (empty($this->return_undo_snapshot) || !is_array($this->return_undo_snapshot)) {
            return false;
        }

        if (in_array($this->intake_status, ['incomplete', 'duplicate'], true)) {
            return true;
        }

        return $this->intake_status === 'registered'
            && in_array($this->registration_status, ['update_status', 'vendor_processing'], true);
    }

    public function scopeActiveForecast(Builder $query): Builder
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('registration_status')
                    ->orWhereNotIn('registration_status', [
                        'submitted', 'pending', 'incomplete', 'processing',
                        'vendor_rejected', 'duplicate', 'closed_won', 'closed_lost', 'cancelled', 'expired',
                    ]);
            })
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['completed', 'cancelled']);
            });
    }

    /** Ngày trong tháng bắt đầu nhắc Sales cập nhật Forecast */
    public const FORECAST_REMINDER_DAY = 25;

    /** Dự án Active chưa được Sales cập nhật kể từ ngày 25 tháng này */
    public function scopeNeedsForecastReview(Builder $query): Builder
    {
        $windowStart = now()->startOfMonth()->addDays(self::FORECAST_REMINDER_DAY - 1);

        return $query->activeForecast()
            ->where(fn ($q) => $q->whereNull('last_sales_updated_at')->orWhere('last_sales_updated_at', '<', $windowStart));
    }

    public function canUserEditForecast(?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (!$user || !$this->isActiveForecastEligible()) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'admin', 'director', 'sales_manager'])) {
            return true;
        }

        return (int) $this->manager_id === (int) $user->id
            || (int) $this->secondary_manager_id === (int) $user->id;
    }

    public function getForecastStageLabelAttribute(): string
    {
        return match ($this->forecast_stage) {
            'commit' => 'Commit',
            'best_case' => 'Best Case',
            'close_deal' => 'Close Deal',
            default => 'Pipeline',
        };
    }

    /**
     * Anchor date for counting the 30-day Sales status update cycle.
     */
    public function getSalesUpdateAnchorDateAttribute(): ?\Carbon\Carbon
    {
        // Mốc gần nhất giữa Sales tự cập nhật và Next step History mới từ file FTN (SAL-PRJ-034)
        $latestUpdate = collect([$this->last_sales_updated_at, $this->last_next_step_updated_at])->filter()->max();
        if ($latestUpdate) {
            return $latestUpdate;
        }

        if (!$this->isFtnProject() && $this->first_vendor_quote_at) {
            return $this->first_vendor_quote_at;
        }

        if (in_array($this->registration_status, ['update_status', 'registered'], true)) {
            return $this->initial_processed_at ?? $this->updated_at ?? $this->created_at;
        }

        return null;
    }

    /**
     * Days elapsed since last status update (or anchor date).
     */
    public function getSalesUpdateDaysSinceAnchorAttribute(): int
    {
        $anchor = $this->sales_update_anchor_date;
        return $anchor ? (int) now()->diffInDays($anchor) : 0;
    }

    /**
     * Projects whose Sales status update is overdue (>= 30 days). Eligibility is computed in PHP,
     * so pre-filter candidates in SQL and evaluate the accessor on each.
     */
    /**
     * Dự án bị PO/PM Team trả về, đang chờ Sales điều chỉnh thông tin và gửi đăng ký lại.
     */
    public function scopeNeedsSalesRevision($query)
    {
        return $query->where(fn ($q) => $q->where('registration_status', 'incomplete')->orWhere('intake_status', 'incomplete'))
            ->where('status', '!=', 'cancelled');
    }

    public function getNeedsSalesRevisionAttribute(): bool
    {
        return ($this->registration_status === 'incomplete' || $this->intake_status === 'incomplete')
            && $this->status !== 'cancelled';
    }

    /**
     * Đã từng được Sales gửi lại sau khi điều chỉnh (mốc gửi gần nhất muộn hơn lúc tạo).
     */
    public function getIsResubmittedAttribute(): bool
    {
        return $this->submitted_at && $this->created_at
            && $this->submitted_at->gt($this->created_at->copy()->addMinute());
    }

    public static function salesUpdateOverdueQuery()
    {
        return static::with(['vendor', 'vendorQuoteVersions', 'sales'])
            ->whereNotIn('registration_status', ['closed_won', 'closed_lost', 'cancelled', 'expired', 'vendor_rejected', 'duplicate'])
            ->whereNotIn('status', ['completed', 'cancelled']);
    }

    public static function salesUpdateOverdueIds(): array
    {
        return static::salesUpdateAlertIds('sales_update_overdue');
    }

    /**
     * IDs of projects matching a Sales-update SLA alert: 'sales_update_overdue' (>= 30 days)
     * or 'sales_update_due_soon' (within SALES_UPDATE_DUE_SOON_DAYS days of the 30-day deadline).
     */
    public static function salesUpdateAlertIds(string $alert): array
    {
        return static::salesUpdateOverdueQuery()
            ->get()
            ->filter(fn ($p) => match ($alert) {
                'sales_update_overdue' => $p->is_sales_update_overdue,
                'sales_update_due_soon' => $p->is_sales_update_due_soon,
                default => false,
            })
            ->pluck('id')
            ->all();
    }

    /** Số ngày trước hạn 30 ngày được coi là "sắp tới hạn" cập nhật Status. */
    public const SALES_UPDATE_DUE_SOON_DAYS = 7;

    /**
     * Sales update due soon? (eligible, not yet overdue, within SALES_UPDATE_DUE_SOON_DAYS of the 30-day deadline)
     */
    public function getIsSalesUpdateDueSoonAttribute(): bool
    {
        if (!$this->isSalesUpdateEligible() || !$this->sales_update_anchor_date) {
            return false;
        }

        $days = $this->sales_update_days_since_anchor;
        return $days >= 30 - self::SALES_UPDATE_DUE_SOON_DAYS && $days < 30;
    }

    /**
     * Is Sales update overdue? (>= 30 days since last update / first non-FTN vendor quote / DKDA completion)
     */
    public function getIsSalesUpdateOverdueAttribute(): bool
    {
        if (!$this->isSalesUpdateEligible()) {
            return false;
        }

        $anchor = $this->sales_update_anchor_date;
        return $anchor ? now()->diffInDays($anchor) >= 30 : false;
    }

    /**
     * Registration workflow status label & color badge
     */
    public function getRegistrationStatusBadgeAttribute(): array
    {
        return match ($this->registration_status) {
            'submitted' => ['label' => 'Mới đăng ký (Chờ tiếp nhận)', 'color' => 'bg-purple-100 text-purple-800'],
            'processing' => ['label' => 'Đang xử lý tiếp nhận', 'color' => 'bg-blue-100 text-blue-800'],
            'vendor_processing' => ['label' => 'Đã gửi Hãng (Chờ phản hồi)', 'color' => 'bg-indigo-100 text-indigo-800'],
            'vendor_reminded' => ['label' => 'Đã nhắc Hãng (Gia hạn SLA)', 'color' => 'bg-amber-100 text-amber-800'],
            'vendor_quoted' => ['label' => 'Hãng đã báo giá/duyệt', 'color' => 'bg-emerald-100 text-emerald-800'],
            'vendor_rejected' => ['label' => 'Hãng từ chối ĐKDA', 'color' => 'bg-red-100 text-red-800'],
            'update_status', 'registered' => ['label' => 'Đã đăng ký - Đang theo đuổi', 'color' => 'bg-teal-100 text-teal-800'],
            'closed_won' => ['label' => 'Closed Won (Thành công)', 'color' => 'bg-green-600 text-white font-bold'],
            'closed_lost' => ['label' => 'Closed Lost (Thất bại)', 'color' => 'bg-gray-600 text-white'],
            'cancelled' => ['label' => 'Đã hủy', 'color' => 'bg-red-600 text-white'],
            'expired' => ['label' => 'Hết hạn (Expired)', 'color' => 'bg-slate-700 text-white'],
            'duplicate' => ['label' => 'Dự án trùng', 'color' => 'bg-orange-100 text-orange-800'],
            'incomplete' => ['label' => 'Thiếu thông tin ĐKDA', 'color' => 'bg-yellow-100 text-yellow-800'],
            'on_hold' => ['label' => 'Tạm dừng (On Hold)', 'color' => 'bg-stone-200 text-stone-800'],
            default => ['label' => 'Mới tạo', 'color' => 'bg-gray-100 text-gray-800'],
        };
    }

    /**
     * Get status label for standard project status
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'planning' => 'Lên kế hoạch',
            'in_progress' => 'Đang thực hiện',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
            'on_hold' => 'Tạm dừng',
            default => 'Không xác định',
        };
    }

    /**
     * Get status color class
     */
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'planning' => 'bg-yellow-100 text-yellow-800',
            'in_progress' => 'bg-blue-100 text-blue-800',
            'completed' => 'bg-green-100 text-green-800',
            'cancelled' => 'bg-red-100 text-red-800',
            'on_hold' => 'bg-gray-100 text-gray-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }

    public function getTotalRevenueAttribute(): float
    {
        return $this->sales()->sum('total');
    }

    public function getTotalCostAttribute(): float
    {
        $revenue = $this->total_revenue;
        $profit = $this->sales()->sum('margin');
        return $revenue - $profit;
    }

    public function getProfitAttribute(): float
    {
        return $this->sales()->sum('margin');
    }

    public function getProfitPercentAttribute(): float
    {
        if ($this->total_revenue <= 0) {
            return 0;
        }
        return ($this->profit / $this->total_revenue) * 100;
    }

    public function getTotalDebtAttribute(): float
    {
        return $this->sales()->sum('debt_amount');
    }

    public function getTotalExportValueAttribute(): float
    {
        return $this->exports()
            ->with('items')
            ->get()
            ->sum(function ($export) {
                return $export->items->sum(function ($item) {
                    return $item->quantity * $item->cost_usd * 25000;
                });
            });
    }

    /**
     * Scope for user permissions (Sales sees own, Sales Manager sees team, PM/PO/Admin sees all)
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        // Admin/BOD and PM manage the full registration portfolio.
        if ($user->hasAnyRole(['super_admin', 'admin', 'director']) || $user->isPmTeam()) {
            return $query;
        }

        // PO only receives Fortinet registrations; other vendors are handled
        // by Sales and PM and must not be exposed to the PO team.
        if ($user->hasAnyRole(['purchase_manager', 'purchase_staff']) ||
            in_array($user->department, ['PO', 'PO Team'], true)) {
            return $query->whereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', '%Fortinet%'));
        }

        // Sales Manager sees team projects
        if ($user->hasRole('sales_manager')) {
            return $query->where(function ($q) use ($user) {
                $q->where('manager_id', $user->id)
                  ->orWhere('secondary_manager_id', $user->id)
                  ->orWhereHas('followers', function ($f) use ($user) {
                      $f->where('users.id', $user->id);
                  })
                  ->orWhereHas('manager', function ($m) use ($user) {
                      $m->where('department', $user->department);
                  })
                  ->orWhereHas('secondaryManager', function ($m) use ($user) {
                      $m->where('department', $user->department);
                  });
            });
        }

        // Standard Sales: view own projects (as primary or secondary PIC or follower)
        return $query->where(function ($q) use ($user) {
            $q->where('manager_id', $user->id)
              ->orWhere('secondary_manager_id', $user->id)
              ->orWhereHas('followers', function ($f) use ($user) {
                  $f->where('users.id', $user->id);
              });
        });
    }

    /**
     * Notify all stakeholders (Primary PIC, Secondary PIC, and Followers) except the actor.
     */
    public function notifyParticipants(string $title, string $message, string $type = 'project_updated', ?string $icon = 'project-diagram', ?string $color = 'blue', ?int $exceptUserId = null): void
    {
        $recipientIds = collect([$this->manager_id, $this->secondary_manager_id])
            ->merge($this->relationLoaded('followers') ? $this->followers->pluck('id') : $this->followers()->pluck('users.id'))
            ->filter()
            ->unique();

        if ($exceptUserId) {
            $recipientIds = $recipientIds->reject(fn($id) => (int)$id === (int)$exceptUserId);
        }

        foreach ($recipientIds as $userId) {
            \App\Models\Notification::create([
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => route('projects.show', $this->id),
                'icon' => $icon,
                'color' => $color,
                'data' => [
                    'project_id' => $this->id,
                    'project_code' => $this->code,
                ],
            ]);
        }
    }

    /**
     * Scope for searching
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (empty($search)) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('name_en', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhere('eu_name_vi', 'like', "%{$search}%")
                ->orWhere('eu_name_en', 'like', "%{$search}%")
                ->orWhere('eu_tax_code', 'like', "%{$search}%")
                ->orWhere('collaborate_company', 'like', "%{$search}%")
                ->orWhere('vendor_deal_id', 'like', "%{$search}%");
        });
    }

    /**
     * Scope for filtering by status
     */
    public function scopeFilterByStatus(Builder $query, ?string $status): Builder
    {
        if (empty($status)) {
            return $query;
        }

        return $query->where(function ($q) use ($status) {
            $q->where('status', $status)
              ->orWhere('registration_status', $status);
        });
    }
}
