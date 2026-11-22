<?php

namespace Tests\Feature\Master;

use App\Mail\SoftniteBill;
use App\Models\Central\Package;
use App\Models\Central\PhoneNumber;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Models\Central\WalletTransaction;
use App\Services\Billing\NumberFees;
use App\Services\Billing\Wallet;
use App\Services\Billing\WalletRecharge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\AdminTestCase;

/** Master Admin → Billing: bill an Admin, payment link, paid → renewed; extra numbers are charged on top. */
class BillingTest extends AdminTestCase
{
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->package = Package::findOrFail($this->tenant->package_id); // ₹1000 per agent, 1 + 1 numbers, extra ₹300 in / ₹200 out
        $this->tenant->update([
            'expiry_date' => today()->addDays(10),
            'billing_state' => 'Karnataka',
            'billing_mode' => 'invoice',
        ]);
        PlatformSetting::put('seller_state', 'Rajasthan');
    }

    private function giveNumbers(int $in, int $out): void
    {
        foreach (range(1, $in) as $i) {
            PhoneNumber::create([
                'number' => '98765000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'direction' => 'in',
                'is_active' => true,
                'tenant_id' => self::ADMIN,
            ]);
        }
        foreach (range(1, $out) as $i) {
            PhoneNumber::create([
                'number' => '98766000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'direction' => 'out',
                'is_active' => true,
                'tenant_id' => self::ADMIN,
            ]);
        }
    }

    private function razorpayOn(): void
    {
        PlatformSetting::put('razorpay_key_id', 'rzp_test_qa');
        PlatformSetting::put('razorpay_key_secret', 'qa-secret', secret: true);
        Http::fake([
            'api.razorpay.com/*' => Http::response([
                'id' => 'plink_1',
                'short_url' => 'https://rzp.io/i/qa',
                'status' => 'created',
            ]),
        ]);
    }

    private function bill(array $changes = []): array
    {
        return $changes + [
            'kind' => 'renewal',
            'tenant_id' => self::ADMIN,
            'package_id' => $this->package->id,
            'months' => 3,
            'seats' => 2,
            'ai_seats' => 0,
            'due_date' => today()->addDays(7)->toDateString(),
            'with_link' => false,
            'send_email' => false,
        ];
    }

    private function makeBill(array $changes = []): WalletInvoice
    {
        $this->post('/master/billing', $this->bill($changes))->assertSessionHasNoErrors();

        return WalletInvoice::latest('id')->firstOrFail();
    }

    public function test_the_form_gets_all_details_of_the_chosen_admin(): void
    {
        $this->giveNumbers(2, 1);

        $this->signInMaster()
            ->getJson('/master/billing/admin/'.self::ADMIN)
            ->assertOk()
            ->assertJson([
                'company_name' => 'QA Calls',
                'package' => 'Test plan',
                'state' => 'Karnataka',
                'incoming_numbers' => 2,
                'outgoing_numbers' => 1,
            ]);
        $this->getJson(
            '/master/billing/quote/'.self::ADMIN.'?kind=renewal&months=3&seats=2&ai_seats=0&package_id='.$this->package->id,
        )
            ->assertOk()
            ->assertJson(['amount' => 6900, 'taxable' => 6900, 'igst' => 1242, 'total' => 8142]); // 2×1000×3 + 1×300×3, 18% IGST
    }

    public function test_a_renewal_bill_with_extra_numbers(): void
    {
        $this->giveNumbers(3, 2);
        $this->signInMaster();
        $bill = $this->makeBill();

        $this->assertSame([6000, 1800, 600], array_column($bill->lines, 'amount')); // agents; 2 extra in × 300 × 3; 1 extra out × 200 × 3
        $this->assertSame('8400.00', $bill->taxable);
        $this->assertSame('9912.00', $bill->total);
        $this->get("/master/billing/{$bill->id}")->assertOk();
        $this->get("/master/billing/bills/{$bill->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_typed_plan_price_keeps_the_numbers_on_top(): void
    {
        $this->giveNumbers(2, 1);
        $this->signInMaster();

        $this->assertSame('5900.00', $this->makeBill(['amount' => 5000])->taxable); // 5000 + 1 × 300 × 3
    }

    public function test_no_extra_line_when_the_numbers_are_in_the_plan(): void
    {
        $this->giveNumbers(1, 1);
        $this->signInMaster();

        $this->assertCount(1, $this->makeBill()->lines);
    }

    public function test_the_payment_link_goes_to_the_admin_by_email(): void
    {
        Mail::fake();
        $this->razorpayOn();
        $this->signInMaster();
        $bill = $this->makeBill(['with_link' => true, 'send_email' => true]);

        $this->assertSame('https://rzp.io/i/qa', $bill->razorpay_link_url);
        $this->assertNotNull($bill->emailed_at);
        Mail::assertSent(
            SoftniteBill::class,
            fn (SoftniteBill $mail) => $mail->hasTo(self::ADMIN_EMAIL) && str_contains($mail->render(), 'https://rzp.io/i/qa'),
        );
    }

    public function test_paying_the_link_renews_the_admin_once(): void
    {
        $this->razorpayOn();
        PlatformSetting::put('razorpay_webhook_secret', 'hook-secret', secret: true);
        $this->signInMaster();
        $bill = $this->makeBill(['with_link' => true]);
        $till = $this->tenant->expiry_date->copy()->addDay()->addMonthsNoOverflow(3)->subDay()->toDateString();

        $body = json_encode([
            'event' => 'payment_link.paid',
            'payload' => [
                'payment_link' => ['entity' => ['id' => 'plink_1']],
                'payment' => ['entity' => ['id' => 'pay_1', 'created_at' => time()]],
            ],
        ]);
        $headers = [
            'HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $body, 'hook-secret'),
            'CONTENT_TYPE' => 'application/json',
        ];
        $this->call('POST', '/hooks/razorpay', [], [], [], $headers, $body)->assertOk();
        $this->call('POST', '/hooks/razorpay', [], [], [], $headers, $body)->assertOk();

        $this->assertSame(['paid', 'pay_1'], [$bill->fresh()->status, $bill->fresh()->razorpay_payment_id]);
        $this->assertSame($till, Tenant::find(self::ADMIN)->expiry_date->toDateString());
    }

    public function test_a_webhook_with_a_wrong_signature_changes_nothing(): void
    {
        $this->razorpayOn();
        PlatformSetting::put('razorpay_webhook_secret', 'hook-secret', secret: true);
        $this->signInMaster();
        $bill = $this->makeBill(['with_link' => true]);

        $this->call(
            'POST',
            '/hooks/razorpay',
            [],
            [],
            [],
            ['HTTP_X-Razorpay-Signature' => 'wrong'],
            '{"event":"payment_link.paid"}',
        )->assertUnauthorized();
        $this->assertSame('unpaid', $bill->fresh()->status);
    }

    public function test_a_recorded_payment_renews_and_moves_the_admin_to_renewal_billing(): void
    {
        $this->tenant->update(['billing_mode' => 'wallet']);
        $this->signInMaster();
        $bill = $this->makeBill();
        $this->assertSame('wallet', Tenant::find(self::ADMIN)->billing_mode, 'nothing changes before the payment');

        $this->post("/master/billing/{$bill->id}/paid", [
            'method' => 'bank',
            'reference' => 'UTR1',
            'paid_on' => today()->toDateString(),
        ])->assertSessionHas('success');

        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertSame('invoice', Tenant::find(self::ADMIN)->billing_mode);
        $this->post("/master/billing/{$bill->id}/cancel")->assertSessionHas('error');
    }

    public function test_a_recharge_bill_puts_the_amount_before_gst_into_the_wallet(): void
    {
        $this->signInMaster();
        $bill = $this->makeBill(['kind' => 'wallet', 'amount' => 1000]);
        $this->assertSame('1180.00', $bill->total);

        $paid = ['method' => 'upi', 'reference' => 'R1', 'paid_on' => today()->toDateString()];
        $this->post("/master/billing/{$bill->id}/paid", $paid);
        $this->post("/master/billing/{$bill->id}/paid", $paid);

        $this->assertSame('1000.00', Tenant::find(self::ADMIN)->wallet_balance);
        $this->post('/master/billing', $this->bill(['kind' => 'wallet']))->assertSessionHasErrors('amount');
    }

    public function test_same_state_is_cgst_and_sgst(): void
    {
        $this->assertSame(
            [90.0, 90.0, 0],
            array_values(array_intersect_key(WalletRecharge::calculate(1000, 'Rajasthan'), array_flip(['cgst', 'sgst', 'igst']))),
        );
    }

    public function test_the_list_filters_and_exports(): void
    {
        $this->signInMaster();
        $late = $this->makeBill();
        $late->update(['due_date' => today()->subDay()]);
        $this->makeBill(['kind' => 'wallet', 'amount' => 500]);

        $this->get('/master/billing?status=overdue')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('master/billing/Index')
                    ->has('bills.data', 1)
                    ->where('bills.data.0.no', $late->invoice_no)
                    ->where('summary.overdue', 1),
            );
        $this->get('/master/billing?search=QA')->assertInertia(fn ($page) => $page->has('bills.data', 2));
        $this->get('/master/billing/export')->assertOk()->assertDownload();
        foreach (['/master/billing/create', '/master/billing/settings', '/master/packages'] as $screen) {
            $this->get($screen)->assertOk();
        }
    }

    public function test_wallet_billing_takes_extra_numbers_once_a_month(): void
    {
        $this->tenant->update(['billing_mode' => 'wallet', 'numbers_billed_until' => null]);
        $this->giveNumbers(3, 1);
        $fees = app(NumberFees::class);

        $this->assertSame(600.0, $fees->chargeMonth($this->tenant)); // 2 extra incoming × 300
        $this->assertSame(0.0, $fees->chargeMonth($this->tenant));
        $this->assertSame(600.0, $fees->chargeMonth($this->tenant, today()->addMonthNoOverflow()));
        $this->assertSame(2, WalletTransaction::where('reason', 'number_month')->count());
    }

    public function test_the_same_charge_is_taken_only_once(): void
    {
        $wallet = app(Wallet::class);
        $wallet->credit($this->tenant, 100, 'test');
        $wallet->debit($this->tenant, 30, 'call', 'call:1', 'Call');
        $wallet->debit($this->tenant, 30, 'call', 'call:1', 'Call');

        $this->assertSame(70.0, $wallet->balance($this->tenant));
    }

    public function test_an_admin_cannot_open_master_billing(): void
    {
        $this->signIn()->get('/master/billing')->assertRedirect('/admin');
        $this->signIn()->post('/master/billing', $this->bill())->assertRedirect('/admin');
        $this->assertSame(0, WalletInvoice::count());
    }
}
