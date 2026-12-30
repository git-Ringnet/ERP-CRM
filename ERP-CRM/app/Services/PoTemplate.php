<?php

namespace App\Services;

use App\Http\Controllers\ProjectController;
use App\Models\PoCompanyConfig;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SaleOrderRequestItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPoConfig;
use Illuminate\Support\HtmlString;

/**
 * Nội dung mẫu PO của một nhà cung cấp: mẫu gốc + phần đã chỉnh trên giao diện.
 * Bản xem trước, file Excel và trang chỉnh mẫu đều lấy chữ từ đây nên luôn khớp nhau.
 */
class PoTemplate
{
    public const TYPES = [
        'sale_contract' => 'SALE CONTRACT (chung)',
        'fortinet' => 'PURCHASE ORDER (Fortinet)',
    ];

    public const SELLER_FIELDS = [
        'seller_name', 'seller_address_line1', 'seller_address_line2', 'seller_tel', 'seller_fax', 'seller_contact',
        'seller_beneficiary', 'seller_beneficiary_address', 'seller_bank_name', 'seller_bank_account',
        'seller_bank_address_line1', 'seller_bank_address_line2', 'seller_bank_aba', 'seller_swift_code',
        'port_loading', 'port_discharge',
    ];

    /** Kiểu dòng ghi chú / điều khoản của từng mẫu */
    public const NOTE_TYPES = [
        'fortinet' => [
            'heading' => 'Mục lớn (có số thứ tự)',
            'pair' => 'Tên + nội dung (2 cột)',
            'term' => 'Cả dòng, tên in đậm',
            'block' => 'Đoạn nhiều dòng',
        ],
        'sale_contract' => [
            'term' => 'Điều khoản (có số thứ tự)',
            'text' => 'Dòng chữ thường',
        ],
    ];

    /** Dữ liệu tự lấy theo từng đơn, chèn được vào ghi chú */
    public const TOKENS = [
        'cpq_number' => 'Số CPQ',
        'eu_name' => 'Tên End-User',
        'eu_address' => 'Địa chỉ End-User',
        'eu_industry' => 'Ngành nghề End-User',
        'reseller_name' => 'Tên Reseller',
        'reseller_pos_id' => 'POS ID Reseller',
        'quote_id' => 'Quote ID',
        'po_code' => 'Mã PO',
    ];

    /**
     * Form Fortinet dùng địa chỉ mới và người nhận hóa đơn khác cấu hình công ty chung.
     * [trường => [giá trị cũ trong cấu hình chung, giá trị trên form Fortinet]]. Chỉ thay khi cấu hình chung còn giá trị cũ.
     */
    private const FORTINET_COMPANY = [
        'buyer_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'buyer_bank_address_line2' => ['Binh Hung commune, Hochiminh city, Vietnam', 'Binh Hung commune, Hochiminh city 700000, Vietnam'],
        'ship_to_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'invoice_to_address_line2' => ['Binh Hung Commune, Binh Chanh Dist, Ho Chi Minh City, VietNam', 'Binh Hung Commune, Ho Chi Minh City 700000, VietNam'],
        'invoice_to_attn' => ['Tax code: 0303746883', 'Mr. TRAN QUOC TRUNG - Mail: trung.tran@techhorizonvn.com'],
    ];

    private array $texts;
    private array $notes;
    private array $tokenValues = [];

    private function __construct(
        public readonly string $type,
        public readonly SupplierPoConfig $config,
        public readonly PoCompanyConfig $company,
        array $custom,
        public readonly bool $editing,
    ) {
        $this->texts = $custom['texts'] ?? [];
        $this->notes = $custom['notes'] ?? self::defaultNotes($type);
    }

    /**
     * @param array|null $draft Nội dung đang chỉnh, chưa lưu: ['seller' => [], 'texts' => [], 'notes' => []]
     */
    public static function for(Supplier $supplier, ?string $type = null, ?array $draft = null, bool $editing = false): self
    {
        $type = $type ?: self::typeFor($supplier);
        $config = self::configFor($supplier, $type);
        $custom = $config->template_texts[$type] ?? [];

        if ($draft !== null) {
            $config->fill(array_intersect_key($draft['seller'] ?? [], array_flip(self::SELLER_FIELDS)));
            $custom = $draft;
        }

        return new self($type, $config, PoCompanyConfig::getConfig(), $custom, $editing);
    }

    /** Hãng Fortinet có form riêng, không dùng mẫu chung dù cấu hình đã lưu là gì */
    public static function isFortinet(Supplier $supplier): bool
    {
        return stripos((string) $supplier->name, 'fortinet') !== false;
    }

    public static function typeFor(Supplier $supplier): string
    {
        if (self::isFortinet($supplier)) {
            return 'fortinet';
        }

        $type = $supplier->poConfig?->template_type;

        return isset(self::TYPES[$type]) ? $type : 'sale_contract';
    }

    private static function configFor(Supplier $supplier, string $type): SupplierPoConfig
    {
        $config = $supplier->poConfig ? clone $supplier->poConfig : new SupplierPoConfig(self::defaultSeller($supplier, $type));

        // Fortinet từng bị lưu nhầm sang mẫu chung: thông tin người bán đang trống, lấy lại theo form hãng
        if (self::isFortinet($supplier) && $config->template_type !== 'fortinet') {
            $config->fill(self::defaultSeller($supplier, 'fortinet'));
        }

        return $config;
    }

    public static function defaultSeller(Supplier $supplier, string $type): array
    {
        if ($type === 'fortinet') {
            return [
                'template_type' => 'fortinet',
                'seller_name' => 'FORTINET INC',
                'seller_address_line1' => 'US Headquarters, 909 Kifer Road, Sunnyvale, CA 94086 US',
                'seller_address_line2' => '',
                'seller_tel' => '(408) 486-4816',
                'seller_fax' => '(408) 235-7737',
                'seller_contact' => 'ANSON HA - Order Coordinator',
                'seller_beneficiary' => 'Fortinet Inc., 909 Kifer Road',
                'seller_beneficiary_address' => 'Sunnyvale, CA 94086 United States',
                'seller_bank_name' => 'WELLS FARGO BANK, N.A',
                'seller_bank_account' => '4040006199',
                'seller_bank_address_line1' => 'Santa Clara Valley RCBO, 420 Montgomery St,',
                'seller_bank_address_line2' => 'San Francisco, CA 94104',
                'seller_bank_aba' => '121000248',
                'seller_swift_code' => 'WFBIUS6SSFO',
                'port_loading' => 'TAIWAN/ USA',
                'port_discharge' => 'HOCHIMINH CITY, VIETNAM',
            ];
        }

        return [
            'template_type' => 'sale_contract',
            'seller_name' => $supplier->name,
            'port_loading' => 'TAIWAN/ USA',
            'port_discharge' => 'HOCHIMINH CITY, VIETNAM',
        ];
    }

    public static function defaultNotes(string $type): array
    {
        $rows = $type === 'fortinet' ? [
            ['heading', 'CPQ:', '{cpq_number}'],
            ['heading', 'End-User', ''],
            ['pair', 'End-User Name:', '{eu_name}'],
            ['pair', 'Website:', ''],
            ['pair', 'Address:', '{eu_address}'],
            ['pair', 'Line of Business:', '{eu_industry}'],
            ['heading', 'Reseller', ''],
            ['pair', 'Reseller Name:', '{reseller_name}'],
            ['pair', 'Reseller POS ID:', '{reseller_pos_id}'],
            ['pair', 'Reseller country:', 'VIETNAM'],
            ['heading', 'Order Detail:', ''],
            ['pair', 'Stocking Order:', 'NO - For Internal Use'],
            ['pair', 'Partial Shipment Allowed:', 'NO'],
            ['pair', '', 'Shipment Complete & Invoice Complete required (both Hardware & License).'],
            ['heading', 'Commercial Terms', ''],
            ['term', 'Delivery Term:', 'Ex-Works, ASAP. All above-prices are based on the Ex-Works delivery term in accordance with INCOTERMS 2020.'],
            ['term', 'Payment term:', 'by T/T, NET 45 DAYS FROM THE INVOICE DATE.'],
            ['term', 'Currency:', 'All prices are in USD'],
            ['term', 'Warranty time:', "in accordance with manufacturer's standard"],
            ['term', 'Documents required:', 'Invoice, Packing list, Cert of Origin (C/O), Cert of Quantity (CQ)'],
            ['heading', 'Other request:', ''],
            ['pair', 'COO request:', 'COO Taiwan, only for main equipment.'],
            ['pair', 'Year of manufacturing:', 'FY2026/FY2027'],
            ['pair', 'Show information in C.Q:', 'EU name, Year of manufacturing, Place of manufacturing. Original copy required'],
            ['heading', 'Forwarder:', ''],
            ['block', '', implode("\n", [
                'Hardware Shipments:',
                'Freight Carrier Name and Contact Information in Taipei, Taiwan',
                'Forwarder name: AOF CARGO LOGISTICS CO.,LTD.',
                'Forwarder Address: Rm. A2, 17F., No. 497, Zhongming S. Rd., West Dist., Taichung City 40347 Taiwan (R.O.C.)',
                'Phone number: 886-04-2375-1189#685',
                'Fax number: +886-4-2375-1369',
                'Contact name: DORA CHANG (TXG CS)',
                'Contact email: tpecs226@aif.com.tw',
            ])],
        ] : [
            ['text', '', '-All above-prices are in accordance with INCOTERMS 2000.'],
            ['term', 'Prices', 'in US Dollars, FOB, USA.'],
            ['term', 'Delivery time', 'ASAP', true],
            ['term', 'Payment term', 'by T/T, NET 30 DAYS.', true],
            ['term', 'Warranty time', "in accordance with manufacturer's standard.", true],
            ['term', 'Partial Shipment', 'Allowed', true],
            ['term', 'Documents required', "Invoice, Packing list, CO ( third-party's documents is acceptable )."],
            ['term', 'Forwarder', 'AOF CARGO LOGISTICS CO.,LTD.'],
            ['term', 'Force Majeure', 'Seller is not liable for any penalty of delay delivery of all or any of this contract caused by any contingency beyond its control or beyond the control of, or covered by its contract to furnish this commodity. Such contingencies shall include, but not limited to governmental or other restraints affecting shipment or credit, strikes, lockouts, floods, droughts, short or reduced supply of fuel or raw materials declared or undeclared wars revolutions, fires cyclones or hurricanes, epidemics or any other acts of good or force majeure.'],
            ['term', 'Arbitration', 'In case of disputes and it contracting parties can not reach an amicable settlement of the claim within 30 days from its occurrence the case will be transferred to the arbitration chamber of Hochiminh City Chamber of Commerce for final settlement. A panel of 3 Arbitration will be formed, each party appointing one arbitrator and both shall appointing a third one as president of panel. The decision taken by the arbitration panel shall be final and binding.'],
            ['term', 'Other terms', 'Any amendment of the terms and conditions of this contract must be agreed by both sides in writing. This contract is made into 04 originals in English language. Each party keeps 02 originals.'],
        ];

        return array_map(fn ($r) => ['type' => $r[0], 'label' => $r[1], 'value' => $r[2], 'half' => $r[3] ?? false], $rows);
    }

    /** Lưu nội dung đã chỉnh. $content = null: chỉ đổi loại mẫu. */
    public static function save(Supplier $supplier, string $type, ?array $content): SupplierPoConfig
    {
        $config = self::configFor($supplier, $type);
        $config->supplier_id = $supplier->id;
        $config->template_type = $type;

        if ($content !== null) {
            $config->fill(array_intersect_key($content['seller'] ?? [], array_flip(self::SELLER_FIELDS)));

            $all = $config->template_texts ?? [];
            $custom = array_filter([
                'texts' => $content['texts'] ?? [],
                'notes' => ($content['notes'] ?? null) == self::defaultNotes($type) ? null : ($content['notes'] ?? null),
            ], fn ($v, $k) => $k === 'notes' ? $v !== null : $v !== [], ARRAY_FILTER_USE_BOTH);

            if ($custom) {
                $all[$type] = $custom;
            } else {
                unset($all[$type]);
            }
            $config->template_texts = $all ?: null;
        }

        $config->save();
        $supplier->setRelation('poConfig', $config);

        return $config;
    }

    // ---------------------------------------------------------------- Nội dung

    public function notes(): array
    {
        return $this->notes;
    }

    /** Các dòng ghi chú kèm số thứ tự ('no') và vị trí ('index'), đã thay dữ liệu của đơn */
    public function noteRows(): array
    {
        $no = 0;
        $numbered = $this->type === 'fortinet' ? 'heading' : 'term';
        $rows = [];
        foreach ($this->notes as $index => $row) {
            $rows[] = [
                'index' => $index,
                'no' => $row['type'] === $numbered ? ++$no : null,
                'type' => $row['type'],
                'half' => !empty($row['half']),
                'label' => $this->fillTokens((string) $row['label']),
                'value' => $this->fillTokens((string) $row['value']),
            ];
        }

        return $rows;
    }

    /** Mẫu Sale Contract: hai điều khoản "nửa dòng" liền nhau nằm chung một dòng */
    public function noteLines(): array
    {
        $rows = $this->noteRows();
        $lines = [];
        for ($i = 0; $i < count($rows); $i++) {
            if ($rows[$i]['half'] && !empty($rows[$i + 1]['half'])) {
                $lines[] = [$rows[$i], $rows[++$i]];
            } else {
                $lines[] = [$rows[$i]];
            }
        }

        return $lines;
    }

    /** Ảnh đầu trang của mẫu Sale Contract: ảnh đã tải lên, chưa có thì dùng banner của công ty */
    public function bannerPath(): ?string
    {
        foreach ([$this->company->header_banner_path, 'images/po-banner-tech-horizon.png'] as $path) {
            if ($path && is_file(public_path($path))) {
                return $path;
            }
        }

        return null;
    }

    public function text(string $key, string $default): HtmlString
    {
        return $this->field('text', $key, $this->texts[$key] ?? $default, $default);
    }

    public function company(string $field): HtmlString
    {
        return $this->field('text', 'company.' . $field, $this->companyValue($field), $this->companyDefault($field));
    }

    public function companyValue(string $field): string
    {
        return (string) ($this->texts['company.' . $field] ?? $this->companyDefault($field));
    }

    public function seller(string $field): HtmlString
    {
        return $this->field('seller', $field, $this->sellerValue($field), null);
    }

    public function sellerValue(string $field): string
    {
        // Cấu hình cũ có thể xuống dòng bằng <br>
        return preg_replace('/<br\s*\/?>/i', "\n", (string) $this->config->{$field});
    }

    /** Tên hoặc nội dung của một dòng ghi chú */
    public function note(array $row, string $part): HtmlString
    {
        if (!$this->editing) {
            return new HtmlString($this->lines($row[$part]));
        }

        $html = $this->lines((string) $this->notes[$row['index']][$part]);
        foreach (self::TOKENS as $token => $label) {
            $value = trim((string) ($this->tokenValues[$token] ?? ''));
            $html = str_replace('{' . $token . '}', sprintf(
                '<span class="po-token" contenteditable="false" data-token="%s" title="Tự lấy theo từng đơn: %s">%s</span>',
                $token, e($label), e($value !== '' ? $value : '[' . $label . ']')
            ), $html);
        }

        return new HtmlString(sprintf(
            '<span class="po-edit" data-note="%d" data-part="%s" data-hint="%s">%s</span>',
            $row['index'], $part, $part === 'label' ? 'tên' : 'nội dung', $html
        ));
    }

    private function field(string $kind, string $key, string $value, ?string $default): HtmlString
    {
        if (!$this->editing) {
            return new HtmlString($this->lines($value));
        }

        return new HtmlString(sprintf(
            '<span class="po-edit" data-kind="%s" data-key="%s"%s data-hint="để trống">%s</span>',
            $kind, e($key), $default === null ? '' : ' data-default="' . e($default) . '"', $this->lines($value)
        ));
    }

    private function lines(string $value): string
    {
        return str_replace("\n", '<br>', e(str_replace("\r\n", "\n", $value)));
    }

    private function companyDefault(string $field): string
    {
        $value = (string) $this->company->{$field};
        if ($this->type === 'fortinet' && isset(self::FORTINET_COMPANY[$field]) && trim($value) === self::FORTINET_COMPANY[$field][0]) {
            return self::FORTINET_COMPANY[$field][1];
        }

        return $value;
    }

    private function fillTokens(string $text): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => isset(self::TOKENS[$m[1]])
            ? trim((string) ($this->tokenValues[$m[1]] ?? '')) : $m[0], $text);
    }

    // ---------------------------------------------------------------- Dữ liệu đơn

    /** Lấy dữ liệu của đơn để điền vào ghi chú */
    public function withOrder(PurchaseOrder $po): self
    {
        $requestItem = $po->items->first(fn ($item) => $item->saleOrderRequestItem !== null)?->saleOrderRequestItem;

        // Đơn bán / ĐKDA liên quan: bổ sung địa chỉ và ngành nghề của EU
        $sale = $po->sale ?: $requestItem?->saleOrderRequest?->sale;
        $project = $sale?->project;
        $address = (string) $requestItem?->address;
        if (trim($address) === '') {
            $address = $sale?->eu_address ?: ($project?->address ?: '');
        }

        // Ngành nghề EU: hiện tên tiếng Anh, bỏ phần dịch tiếng Việt trong ngoặc
        $industry = trim((string) ($project?->eu_industry ?: $sale?->endUserRecord?->industry));

        $this->tokenValues = [
            'cpq_number' => $po->cpq_number,
            // Chuỗi dạng "Tên EU - MST": chỉ bỏ phần MST ở cuối, tên EU có thể chứa " - "
            'eu_name' => preg_replace('/\s+-\s+[\d\s.\-]+$/', '', (string) $requestItem?->eu_name_mst),
            'eu_address' => $address,
            'eu_industry' => preg_replace('/\s*\([^()]*\)$/u', '', ProjectController::INDUSTRIES[$industry] ?? $industry),
            'reseller_name' => $requestItem?->si_name,
            'reseller_pos_id' => $requestItem?->pos_id,
            'quote_id' => $po->quote_id,
            'po_code' => $po->code,
        ];

        return $this;
    }

    /** Đơn mẫu (không lưu) để xem trước khi nhà cung cấp chưa có PO nào */
    public static function sampleOrder(Supplier $supplier): PurchaseOrder
    {
        $request = (new SaleOrderRequestItem())->forceFill([
            'si_name' => 'CÔNG TY RESELLER MẪU', 'eu_name_mst' => 'CÔNG TY END-USER MẪU', 'address' => 'Địa chỉ End-User mẫu', 'pos_id' => 'POS-000',
        ])->setRelation('saleItem', null)->setRelation('saleOrderRequest', null);

        $items = collect([['SKU-MAU-01', 2, 1000], ['SKU-MAU-02', 1, 500]])->map(fn ($r) => (new PurchaseOrderItem())->forceFill([
            'product_name' => $r[0], 'quantity' => $r[1], 'unit_price' => $r[2], 'discount_percent' => 0,
        ])->setRelation('product', (new Product())->forceFill(['code' => $r[0], 'name' => $r[0]]))
            ->setRelation('saleOrderRequestItem', $request));

        return (new PurchaseOrder())->forceFill([
            'code' => 'PO-MAU', 'order_date' => now(), 'price_currency' => 'USD', 'total' => 2500, 'total_foreign' => 2500, 'cpq_number' => 'CPQ-MAU',
        ])->setRelation('supplier', $supplier)
            ->setRelation('items', new \Illuminate\Database\Eloquent\Collection($items->all()))
            ->setRelation('sale', null)->setRelation('currency', null);
    }

    // ---------------------------------------------------------------- Excel

    /** Chiều cao dòng đủ cho nội dung tự xuống hàng (ô gộp thì Excel không tự giãn). $width: tổng độ rộng các cột. */
    public static function rowHeight(string $text, float $width, float $min = 17.5): float
    {
        $lines = 0;
        foreach (explode("\n", $text) as $line) {
            $upper = preg_match_all('/\p{Lu}/u', $line);
            $lines += max(1, (int) ceil(($upper * 1.15 + (mb_strlen($line) - $upper) * 0.78) / $width));
        }

        return $lines > 1 ? max($min, $lines * 12.5 + 6) : $min;
    }
}
