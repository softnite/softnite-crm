<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Central\Tenant;
use App\Models\Central\WalletTransaction;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Billing\AgentBilling;
use App\Services\Billing\BillingMode;
use App\Services\Billing\Wallet;
use Illuminate\Support\Carbon;
use Tests\AdminTestCase;

/**
 * Agents' monthly fee from the wallet: one month in advance, absent working days back, unused days back when an agent
 * is switched off, the next month when one is over, hold when the wallet is short (gap list fault 3, 11 Dec 2026).
 * The month in these tests is 1–31 Dec 2026 (1 Dec is a Tuesday), so one day is ₹1000 ÷ 31 = ₹32.26.
 */
class AgentFeeTest extends AdminTestCase
{
    private AgentBilling $billing;

    private int $agents = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant->package->update(['price_per_agent' => 1000, 'price_per_ai_agent' => 300]);
        $this->tenant->update(['billing_mode' => BillingMode::WALLET, 'wallet_balance' => 5000]);
        $this->billing = app(AgentBilling::class);
    }

    private function agent(string $kind = 'human'): User
    {
        $this->agents++;

        return User::create([
            'name' => "Fee agent {$this->agents}",
            'role' => User::AGENT,
            'agent_code' => "QA-FEE-{$this->agents}",
            'password' => 'agent-pass',
            'agent_kind' => $kind,
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function balance(): float
    {
        return (float) Tenant::whereKey(self::ADMIN)->value('wallet_balance');
    }

    private function startDecember(User $agent): void
    {
        $this->assertTrue($this->billing->startMonth($agent, Carbon::parse('2026-12-01')));
    }

    /** The nightly run on the morning of $date: it looks at the day before. */
    private function nightBefore(string $date): void
    {
        $this->billing->daily(Carbon::parse($date));
    }

    /** @return list<float> */
    private function refunds(): array
    {
        $amounts = WalletTransaction::where(['tenant_id' => self::ADMIN, 'reason' => 'agent_refund'])
            ->orderBy('id')
            ->pluck('amount')
            ->all();

        return array_values(array_map(fn ($amount) => (float) $amount, $amounts));
    }

    public function test_a_new_agent_pays_one_month_in_advance_once(): void
    {
        $human = $this->agent();
        $this->startDecember($human);
        $this->startDecember($human); // asked twice for the same month: taken once

        $human->refresh();
        $this->assertSame(4000.0, $this->balance());
        $this->assertSame(['2026-12-01', '2026-12-31', 1000.0, false], [
            $human->cycle_start->toDateString(),
            $human->billed_until->toDateString(),
            (float) $human->monthly_fee,
            $human->billing_hold,
        ]);

        $this->startDecember($this->agent('ai'));
        $this->assertSame(3700.0, $this->balance(), 'an AI agent costs the AI price');
    }

    public function test_a_short_wallet_holds_the_agent_until_a_recharge(): void
    {
        $this->tenant->update(['wallet_balance' => 500]);
        $agent = $this->agent();

        $this->assertFalse($this->billing->startMonth($agent));
        $this->assertTrue($agent->fresh()->billing_hold);
        $this->assertSame(500.0, $this->balance(), 'nothing is taken');

        app(Wallet::class)->credit(Tenant::findOrFail(self::ADMIN), 1000, 'Recharge');
        $this->assertSame(1, $this->billing->releaseHolds());

        $agent->refresh();
        $this->assertFalse($agent->billing_hold);
        $this->assertSame(500.0, $this->balance());
        $this->assertSame(today()->addMonthNoOverflow()->subDay()->toDateString(), $agent->billed_until->toDateString());
    }

    public function test_only_absent_working_days_of_human_agents_come_back(): void
    {
        $human = $this->agent();
        $this->startDecember($human);
        $this->startDecember($this->agent('ai')); // AI agents never get days back

        $this->nightBefore('2026-12-03'); // Wed 2 Dec: absent → back
        $this->nightBefore('2026-12-03'); // the same night again: not twice
        Attendance::create(['user_id' => $human->id, 'date' => '2026-12-03']);
        $this->nightBefore('2026-12-04'); // Thu 3 Dec: present
        $this->nightBefore('2026-12-07'); // Sun 6 Dec: weekly off, paid anyway
        Attendance::create(['user_id' => $human->id, 'date' => '2026-12-08']);
        LeaveRequest::create([
            'user_id' => $human->id,
            'from_date' => '2026-12-08',
            'to_date' => '2026-12-08',
            'reason' => 'Family function',
            'status' => 'approved',
        ]);
        $this->nightBefore('2026-12-09'); // Tue 8 Dec: approved leave → back, even with an attendance
        Holiday::create(['date' => '2026-12-09', 'name' => 'Office holiday']);
        $this->nightBefore('2026-12-10'); // Wed 9 Dec: office holiday, paid anyway

        $this->assertSame([32.26, 32.26], $this->refunds());
        $this->assertSame(3700.0 + 64.52, $this->balance());
    }

    public function test_switching_an_agent_off_gives_back_the_unused_days_once(): void
    {
        $agent = $this->agent();
        $this->startDecember($agent);
        $agent->update(['is_active' => false]);

        $this->nightBefore('2026-12-22'); // 22–31 Dec unused: 10 days
        $this->nightBefore('2026-12-23');

        $this->assertSame([322.58], $this->refunds()); // 1000 × 10 ÷ 31
        $this->assertSame('2026-12-21', $agent->fresh()->billed_until->toDateString());
    }

    public function test_a_finished_month_takes_the_next_month_or_holds(): void
    {
        $paid = $this->agent();
        $short = $this->agent();
        $this->startDecember($paid);
        $this->startDecember($short);
        foreach ([$paid, $short] as $agent) {
            Attendance::create(['user_id' => $agent->id, 'date' => '2026-12-31']);
        }
        $this->tenant->update(['wallet_balance' => 1500]); // enough for one of them

        $this->nightBefore('2027-01-01');

        $this->assertSame('2027-01-31', $paid->fresh()->billed_until->toDateString());
        $this->assertTrue($short->fresh()->billing_hold);
        $this->assertSame(500.0, $this->balance());
    }

    public function test_an_admin_billed_by_invoice_pays_nothing_from_the_wallet(): void
    {
        $this->tenant->update(['billing_mode' => BillingMode::INVOICE]);
        $agent = $this->agent();

        $this->assertTrue($this->billing->startMonth($agent));
        $this->assertSame(['refunds' => 0, 'renewed' => 0, 'held' => 0], $this->billing->daily());
        $this->assertNull($agent->fresh()->billed_until);
        $this->assertSame(5000.0, $this->balance());
    }
}
