<?php

namespace App\Models;

use App\Services\Alerts\Alerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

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

    /** Paid → the agent is told. */
    protected static function booted(): void
    {
        static::updated(function (Payslip $slip) {
            if ($slip->wasChanged('status') && $slip->status === 'paid' && $slip->user) {
                $text = 'Your salary slip for :month is ready.';
                $month = Carbon::parse($slip->month.'-01')->format('M Y');
                app(Alerts::class)->send([$slip->user], 'payslip', $text, ['month' => $month], '/agent/salary');
            }
        });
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
