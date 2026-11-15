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
    ];

    protected $fillable = ['owner_type', 'owner_id', 'type', 'title', 'period', 'path', 'uploaded_by'];
}
