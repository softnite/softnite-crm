<?php

namespace Tests\Feature\Master;

use App\Models\Central\PlatformSetting;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\WalletRecharge;
use Tests\AdminTestCase;

/**
 * The numbers on Softnite's GST bill: the GST parts always add up to the total, and the bill (the PDF's page) shows
 * exactly the saved amounts (gap list fault 3, 11 Dec 2026). Softnite is in Rajasthan in these tests.
 */
class BillNumbersTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PlatformSetting::put('seller_state', 'Rajasthan');
        PlatformSetting::put('seller_gstin', '08ABCDE1234F1Z5');
        PlatformSetting::put('gst_rate', '18');
        PlatformSetting::put('sac_code', '998314');
    }

    private function billFor(?string $state, float $amount): WalletInvoice
    {
        $this->tenant->update(['billing_state' => $state, 'billing_gstin' => '29ABCDE1234F1Z5']);

        return app(WalletRecharge::class)->create($this->tenant->fresh(), $amount);
    }

    /** The bill as the PDF draws it. */
    private function page(WalletInvoice $bill): string
    {
        return view('pdf.wallet-invoice', ['inv' => $bill->fresh(), 'seller' => WalletRecharge::settings()])->render();
    }

    public function test_the_gst_parts_always_add_up_to_the_total(): void
    {
        foreach ([1, 100, 100.05, 333.33, 999.99, 12345.67] as $amount) {
            foreach (['Rajasthan', 'rajasthan', 'Karnataka', null] as $state) {
                $bill = WalletRecharge::calculate($amount, $state);
                $tax = $bill['cgst'] + $bill['sgst'] + $bill['igst'];
                $sameState = $state !== null && strcasecmp($state, 'Rajasthan') === 0;

                $this->assertSame(round($amount, 2), $bill['taxable']);
                $this->assertSame(round($amount * 0.18, 2), round($tax, 2), "GST of $amount");
                $this->assertSame(round($bill['taxable'] + $tax, 2), $bill['total'], "total of $amount");
                $this->assertLessThanOrEqual(0.01, abs($bill['cgst'] - $bill['sgst']), "halves of $amount");
                $this->assertSame($sameState, $bill['igst'] == 0, "IGST only outside Rajasthan ($amount, $state)");
            }
        }
    }

    public function test_a_bill_inside_the_state_shows_cgst_and_sgst(): void
    {
        $bill = $this->billFor('Rajasthan', 333.33); // GST 59.9994 → 60.00

        $this->assertSame(['333.33', '30.00', '30.00', '0.00', '393.33'], [
            $bill->taxable,
            $bill->cgst,
            $bill->sgst,
            $bill->igst,
            $bill->total,
        ]);
        $page = $this->page($bill);
        foreach (
            [
                'TAX INVOICE',
                $bill->invoice_no,
                'GSTIN 08ABCDE1234F1Z5',
                'GSTIN 29ABCDE1234F1Z5',
                'Place of supply: Rajasthan',
                '998314',
                'Taxable value</td><td class="r">₹333.33',
                'CGST 9%</td><td class="r">₹30.00',
                'SGST 9%</td><td class="r">₹30.00',
                'Total</td><td class="r">₹393.33',
            ] as $shown
        ) {
            $this->assertStringContainsString($shown, $page);
        }
        $this->assertStringNotContainsString('IGST', $page);
        $this->assertStringStartsWith('%PDF', app(WalletRecharge::class)->pdf($bill));
    }

    public function test_a_bill_to_another_state_shows_igst(): void
    {
        $page = $this->page($this->billFor('Karnataka', 1000));

        $this->assertStringContainsString('IGST 18%</td><td class="r">₹180.00', $page);
        $this->assertStringContainsString('Total</td><td class="r">₹1,180.00', $page);
        $this->assertStringNotContainsString('CGST', $page);
    }

    public function test_a_lower_rate_prints_half_rates_without_trailing_zeros(): void
    {
        PlatformSetting::put('gst_rate', '5');
        $page = $this->page($this->billFor('Rajasthan', 1000));

        $this->assertStringContainsString('CGST 2.5%</td><td class="r">₹25.00', $page);
        $this->assertStringContainsString('SGST 2.5%</td><td class="r">₹25.00', $page);
        $this->assertStringContainsString('Total</td><td class="r">₹1,050.00', $page);
    }
}
