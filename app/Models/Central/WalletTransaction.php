<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** One line of an Admin's wallet: money added (credit) or used (debit). Written only by App\Services\Billing\Wallet. */
class WalletTransaction extends Model
{
    use CentralConnection;

    public const REASONS = [
        'top_up' => 'Money added',
        'recharge' => 'Recharge (GST bill)',
        'adjustment' => 'Adjustment',
        'video_call' => 'Video call',
        'group_video' => 'Group video call',
        'recording_voice' => 'Recording in another language',
        'plan_renewal' => 'Plan renewal',
        'call' => 'Call',
        'agent_month' => 'Agent month',
        'agent_refund' => 'Agent day(s) back',
    ];

    protected $fillable = ['tenant_id', 'type', 'amount', 'balance_after', 'reason', 'ref', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'balance_after' => (float) $this->balance_after,
            'reason' => $this->reason,
            'note' => $this->note,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
