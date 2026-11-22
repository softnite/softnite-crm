<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bill to a partner. items = [{description, qty, rate}]; totals are worked out when saving. */
class Invoice extends Model
{
    protected $fillable = [
        'partner_id',
        'number',
        'date',
        'period',
        'items',
        'subtotal',
        'gst_percent',
        'gst_amount',
        'total',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'items' => 'array', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Fill subtotal / GST / total from the items. */
    public function calculate(): self
    {
        $subtotal = collect($this->items)->sum(fn ($i) => (float) $i['qty'] * (float) $i['rate']);
        $this->subtotal = round($subtotal, 2);
        $this->gst_amount = round(($subtotal * (float) $this->gst_percent) / 100, 2);
        $this->total = round($subtotal + $this->gst_amount, 2);

        return $this;
    }
}
