<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A file kept for an agent (owner_type user) or a partner (owner_type partner):
 * TDS certificate, KYC, agreement … Files live in storage/app/private/documents/{tenant}/ and are
 * downloaded only through the app (never a public link).
 */
class Document extends Model
{
    public const TYPES = [
        'tds_certificate' => 'TDS certificate',
        'kyc' => 'KYC',
        'agreement' => 'Agreement',
        'other' => 'Other',
        'payment_slip' => 'Payment slip',
        'account_statement' => 'Account statement',
        'invoice' => 'Invoice',
        'credit_note' => 'Credit note',
        'money_receipt' => 'Money receipt',
    ];

    /** Papers kept by month and year (Admin -> Agent and partner documents). */
    public const ACCOUNT_TYPES = [
        'user' => ['payment_slip' => 'Payment slip', 'account_statement' => 'Account statement'],
        'partner' => [
            'invoice' => 'Invoice',
            'account_statement' => 'Account statement',
            'credit_note' => 'Credit note',
            'money_receipt' => 'Money receipt',
        ],
    ];

    protected $fillable = ['owner_type', 'owner_id', 'type', 'title', 'period', 'month', 'year', 'path', 'uploaded_by'];
}
