<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One agent's salary slip for one month. Made by App\Services\Accounts\PayrollCalculator. */
class Payslip extends Model
{
    protected $fillable = [
        'user_id',
        'month',
        'days_in_month',
        'absent_days',
        'payable_days',
        'monthly_salary',
        'gross',
        'pf',
        'esi',
        'pt',
        'tds',
        'advance',
        'net',
        'status',
        'is_manual',
        'paid_at',
        'payment_ref',
    ];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'is_manual' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deductions(): float
    {
        return round((float) $this->pf + (float) $this->esi + (float) $this->pt + (float) $this->tds + (float) $this->advance, 2);
    }
}
