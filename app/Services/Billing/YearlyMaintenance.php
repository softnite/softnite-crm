<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Yearly maintenance of an Admin: one GST bill a year (price in the package). Everything else is paid from the wallet.
 *   First bill: the day the Admin is made (or its package gets a price), 15 days to pay. The first year is not free.
 *   Later: 15 days before "paid till" the bill is made and emailed with its payment link.
 *   Paid → "paid till" moves one year. Not paid by then → services stop, the Admin sees only the Renew screen.
 */
class YearlyMaintenance
{
    public const DAYS_BEFORE = 15;

    public function __construct(private WalletRecharge $billing) {}

    /** The nightly run for one Admin. @return ?WalletInvoice the bill made today */
    public function daily(Tenant $tenant): ?WalletInvoice
    {
        if ($this->fee($tenant) <= 0) {
            return null;
        }
        $this->giveTimeForFirstBill($tenant);

        return self::isNear($tenant) ? $this->bill($tenant) : null;
    }

    /** Nothing paid yet, or the paid year ends within 15 days. */
    public static function isNear(Tenant $tenant): bool
    {
        return ! $tenant->maintenance_until || $tenant->maintenance_until->lte(today()->addDays(self::DAYS_BEFORE));
    }

    /** The unpaid bill of this Admin; made, with its payment link and email, when there is none. */
    public function bill(Tenant $tenant, ?string $askedBy = null): ?WalletInvoice
    {
        $fee = $this->fee($tenant);
        if ($fee <= 0 || $this->openBill($tenant)) {
            return null;
        }
        // Made completely or not at all
        $bill = DB::connection((new WalletInvoice)->getConnectionName())->transaction(
            fn () => $this->makeBill($tenant, $fee, $askedBy),
        );
        try {
            if (SoftniteRazorpay::configured()) {
                $this->billing->paymentLink($bill);
            }
            $this->billing->email($bill);
        } catch (Throwable $e) {
            report($e); // the bill stays; the Admin finds it on the Renew screen
        }

        return $bill->fresh();
    }

    private function makeBill(Tenant $tenant, float $fee, ?string $askedBy): WalletInvoice
    {
        [$from, $to] = self::nextYear($tenant);
        $bill = $this->billing->create($tenant, $fee, $askedBy);
        $bill->update([
            'kind' => WalletInvoice::KIND_MAINTENANCE,
            'package_id' => $tenant->package_id,
            'package_name' => $tenant->package->name,
            'months' => 12,
            'period_from' => $from,
            'period_to' => $to,
            'due_date' => self::dueOn($tenant),
            'lines' => [
                [
                    'label' => 'Softnite CRM — yearly maintenance',
                    'detail' => "{$from->format('d M Y')} to {$to->format('d M Y')}",
                    'amount' => $fee,
                ],
            ],
            'notes' => null,
        ]);

        return $bill;
    }

    public function openBill(Tenant $tenant): ?WalletInvoice
    {
        return WalletInvoice::where('tenant_id', $tenant->id)
            ->where('kind', WalletInvoice::KIND_MAINTENANCE)
            ->where('status', WalletInvoice::UNPAID)
            ->latest('id')
            ->first();
    }

    /** The year a payment covers: after "paid till", or from the day of payment (first bill, or that day is over). @return array{0: Carbon, 1: Carbon} */
    public static function nextYear(Tenant $tenant): array
    {
        $until = $tenant->maintenance_until;
        $from = $until && $until->gte(today()) ? $until->copy()->addDay() : today();

        return [$from, $from->copy()->addYearNoOverflow()->subDay()];
    }

    /** Nothing paid yet: 15 days to pay the first bill. */
    private function giveTimeForFirstBill(Tenant $tenant): void
    {
        if (! $tenant->maintenance_until && ! $tenant->maintenance_grace_until) {
            $tenant->update(['maintenance_grace_until' => today()->addDays(self::DAYS_BEFORE)]);
        }
    }

    /** The bill is due on the last day of the paid year, or at the end of the time for the first bill. */
    private static function dueOn(Tenant $tenant): Carbon
    {
        $end = $tenant->maintenance_until ?? $tenant->maintenance_grace_until;

        return $end?->gte(today()) ? $end : today();
    }

    private function fee(Tenant $tenant): float
    {
        return (float) ($tenant->package->maintenance_fee ?? 0);
    }
}
