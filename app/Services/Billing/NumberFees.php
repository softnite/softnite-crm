<?php

namespace App\Services\Billing;

use App\Models\Central\Package;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use Illuminate\Support\Carbon;

/**
 * Add-on price for numbers above the plan: (numbers the Admin has − numbers in the plan) × ₹ per number per month.
 *   lines()        on a renewal bill: the numbers the Admin has that day, for all months of the bill
 *   chargeMonth()  Admin on wallet billing (no renewal bill): one month in advance from the wallet, every month
 * A number added in between is charged from the next renewal / next month.
 */
class NumberFees
{
    public function __construct(private Wallet $wallet) {}

    /** @return list<array{label: string, detail: string, amount: float}> */
    public function lines(Tenant $tenant, Package $package, int $months): array
    {
        return array_map(
            fn (array $extra) => [
                'label' => "Extra {$extra['name']} numbers",
                'detail' => "{$extra['count']} number(s) × ₹".self::money($extra['price'])." × $months month(s)",
                'amount' => round($extra['count'] * $extra['price'] * $months, 2),
            ],
            $this->extras($tenant, $package),
        );
    }

    /** Wallet billing: takes the month that starts today, when the last paid month is over. Returns ₹ taken. */
    public function chargeMonth(Tenant $tenant, ?Carbon $today = null): float
    {
        $today ??= today();
        $tenant = Tenant::with('package')->findOrFail($tenant->id);
        if (
            ! $tenant->paysFromWallet() ||
            ! $tenant->package ||
            ($tenant->numbers_billed_until && $tenant->numbers_billed_until->gte($today))
        ) {
            return 0;
        }
        $extras = $this->extras($tenant, $tenant->package);
        if (! $extras) {
            return 0;
        }
        $until = $today->copy()->addMonthNoOverflow()->subDay();
        $amount = array_sum(array_map(fn (array $extra) => $extra['count'] * $extra['price'], $extras));
        $what = implode(', ', array_map(fn (array $extra) => "{$extra['count']} {$extra['name']}", $extras));
        $this->wallet->debit(
            $tenant,
            $amount,
            'number_month',
            'numbers:'.$today->toDateString(),
            "Extra numbers ($what) · {$today->format('d M')} – {$until->format('d M Y')}",
        );
        Tenant::whereKey($tenant->id)->update(['numbers_billed_until' => $until]);

        return round($amount, 2);
    }

    /** Kinds of numbers with a price and more than the plan has. @return list<array{name: string, count: int, price: float}> */
    private function extras(Tenant $tenant, Package $package): array
    {
        $has = PhoneNumber::where('tenant_id', $tenant->id)
            ->groupBy('direction')
            ->selectRaw('direction, COUNT(*) AS total')
            ->pluck('total', 'direction');

        return array_values(
            array_filter(
                [
                    [
                        'name' => 'incoming',
                        'count' => max(0, ($has[PhoneNumber::IN] ?? 0) - $package->included_incoming),
                        'price' => (float) $package->price_extra_incoming,
                    ],
                    [
                        'name' => 'outgoing',
                        'count' => max(0, ($has[PhoneNumber::OUT] ?? 0) - $package->included_outgoing),
                        'price' => (float) $package->price_extra_outgoing,
                    ],
                ],
                fn (array $extra) => $extra['count'] > 0 && $extra['price'] > 0,
            ),
        );
    }

    private static function money(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2), '0'), '.');
    }
}
