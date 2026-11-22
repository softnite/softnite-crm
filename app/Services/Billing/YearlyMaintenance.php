<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Yearly maintenance of an Admin: one GST bill a year (price in the package). Everything else is paid from the wallet.
 *   15 days before "paid till" the bill is made and emailed with its payment link.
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
        $this->startCounting($tenant);

        return $tenant->maintenance_until->lte(today()->addDays(self::DAYS_BEFORE)) ? $this->bill($tenant) : null;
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
            'due_date' => $tenant->maintenance_until?->gte(today()) ? $tenant->maintenance_until : today(),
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

    /** The year a payment covers: after "paid till", or from today when that day is over. @return array{0: Carbon, 1: Carbon} */
    public static function nextYear(Tenant $tenant): array
    {
        $until = $tenant->maintenance_until;
        $from = $until && $until->gte(today()) ? $until->copy()->addDay() : today();

        return [$from, $from->copy()->addYearNoOverflow()->subDay()];
    }

    /** The first year is in the price: it counts from the day the Admin was made, and never ends without 15 days' notice. */
    private function startCounting(Tenant $tenant): void
    {
        if (! $tenant->maintenance_until) {
            $firstYear = ($tenant->created_at ?? now())->copy()->startOfDay()->addYearNoOverflow()->subDay();
            $earliest = today()->addDays(self::DAYS_BEFORE);
            $tenant->update(['maintenance_until' => $firstYear->gt($earliest) ? $firstYear : $earliest]);
            $tenant->refresh();
        }
    }

    private function fee(Tenant $tenant): float
    {
        return (float) ($tenant->package->maintenance_fee ?? 0);
    }
}
