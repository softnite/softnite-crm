<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An agent's salary and deductions setup, and bank account (account number stored encrypted). */
class SalaryProfile extends Model
{
    protected $fillable = [
        'user_id',
        'monthly_salary',
        'pf',
        'esi',
        'pt',
        'tds_percent',
        'pan',
        'bank_name',
        'account_number',
        'ifsc',
    ];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return [
            'monthly_salary' => 'decimal:2',
            'tds_percent' => 'decimal:2',
            'pf' => 'boolean',
            'esi' => 'boolean',
            'pt' => 'boolean',
            'account_number' => 'encrypted',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "XXXXXX4521" for screens. */
    public function maskedAccount(): ?string
    {
        $n = (string) $this->account_number;

        return $n === '' ? null : str_repeat('X', max(0, strlen($n) - 4)).substr($n, -4);
    }
}
