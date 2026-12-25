<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PoCompanyConfig extends Model
{
    use HasFactory;

    protected $table = 'po_company_config';

    protected $fillable = [
        'buyer_name',
        'buyer_address_line1',
        'buyer_address_line2',
        'buyer_tel',
        'buyer_fax',
        'buyer_contact',
        'buyer_bank_account',
        'buyer_bank_name',
        'buyer_bank_address_line1',
        'buyer_bank_address_line2',
        'buyer_swift_code',
        'ship_to_name',
        'ship_to_address_line1',
        'ship_to_address_line2',
        'ship_to_attn',
        'invoice_to_name',
        'invoice_to_address_line1',
        'invoice_to_address_line2',
        'invoice_to_attn',
        'company_full_name',
        'hcmc_address',
        'hanoi_address',
        'website',
        'email',
        'phone',
        'header_logo_path',
        'header_banner_path',
        'signer_name',
        'signer_title',
    ];

    public static function getConfig(): self
    {
        return static::firstOrCreate([], [
            'buyer_name' => 'ABC CORP',
            'buyer_address_line1' => 'No. 1, ABC Street,',
            'buyer_address_line2' => 'Ho Chi Minh City, VietNam',
            'buyer_tel' => '(+84) 28 0000 0000',
            'buyer_fax' => '(+84) 28 0000 0001',
            'buyer_contact' => 'Mr. NGUYEN VAN A - Product Director',
            'buyer_bank_account' => '0000000000000',
            'buyer_bank_name' => 'ABC Bank, Ho Chi Minh Branch',
            'buyer_bank_address_line1' => 'No. 3, ABC Street,',
            'buyer_bank_address_line2' => 'Ho Chi Minh City, Vietnam',
            'buyer_swift_code' => 'ABCBVNVX',
            'ship_to_name' => 'ABC CORP',
            'ship_to_address_line1' => 'No. 1, ABC Street,',
            'ship_to_address_line2' => 'Ho Chi Minh City, VietNam',
            'ship_to_attn' => 'Mr. NGUYEN VAN A - Mail: contact@abc.example',
            'invoice_to_name' => 'ABC CORP',
            'invoice_to_address_line1' => 'No. 1, ABC Street,',
            'invoice_to_address_line2' => 'Ho Chi Minh City, VietNam',
            'invoice_to_attn' => 'Tax code: 0000000000',
            'company_full_name' => 'ABC CORP',
            'hcmc_address' => 'No. 1, ABC Street, Ho Chi Minh City, Vietnam',
            'hanoi_address' => 'No. 2, ABC Street, Hanoi, Vietnam',
            'website' => 'www.abc.example',
            'email' => 'info@abc.example',
            'phone' => '(+84) 28 0000 0000',
            'signer_name' => 'NGUYEN VAN A',
            'signer_title' => 'Product Director',
        ]);
    }
}
