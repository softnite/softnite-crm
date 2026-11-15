<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * One online (Razorpay) payment to fill an Admin's wallet. Written by App\Services\Billing\RazorpayTopUp.
 *
 * @property string $status created | paid | failed
 * @property ?Carbon $paid_at
 */
class WalletPayment extends Model
{
    use CentralConnection;

    protected $fillable = ['tenant_id', 'amount', 'razorpay_order_id', 'razorpay_payment_id', 'status', 'paid_by', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
