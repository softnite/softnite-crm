<?php

namespace App\Models;

use App\Services\Alerts\Alerts;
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

    /** A payment slip for an agent → the agent is told. */
    protected static function booted(): void
    {
        static::created(function (Document $paper) {
            if ($paper->owner_type === 'user' && $paper->type === 'payment_slip') {
                app(Alerts::class)->send(
                    User::whereKey($paper->owner_id)->get(),
                    'payslip',
                    'Your salary slip for :month is ready.',
                    ['month' => (string) $paper->period],
                    '/agent/salary',
                );
            }
        });
    }

    protected $fillable = ['owner_type', 'owner_id', 'type', 'title', 'period', 'month', 'year', 'path', 'uploaded_by'];
}
