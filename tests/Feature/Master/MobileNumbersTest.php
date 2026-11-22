<?php

namespace Tests\Feature\Master;

use App\Models\Central\MasterAuditLog;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Models\VirtualNumber;
use App\Services\Numbers\NumberAssigner;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\AdminTestCase;

/** Master Admin → Mobile numbers: the list, giving numbers to one Admin at a time, and taking them back. */
class MobileNumbersTest extends AdminTestCase
{
    private function number(string $number, string $direction = 'in', ?string $tenant = null): PhoneNumber
    {
        return PhoneNumber::create(['number' => $number, 'direction' => $direction, 'is_active' => true, 'tenant_id' => $tenant]);
    }

    /** Another Admin, only as a row (no database of its own). */
    private function otherAdmin(): Tenant
    {
        return Tenant::withoutEvents(
            fn () => Tenant::create([
                'id' => 'other',
                'company_name' => 'Other Calls',
                'contact_person' => 'X',
                'mobile' => '9000000002',
                'email' => 'other@qa.test',
                'status' => 'active',
                'webhook_token' => str_repeat('o', 32),
            ]),
        );
    }

    private function adminForm(array $changes): array
    {
        return $changes + [
            'company_name' => 'QA Calls',
            'contact_person' => 'QA Admin',
            'mobile' => '9000000001',
            'package_id' => $this->tenant->package_id,
            'expiry_date' => null,
            'status' => 'active',
            'address' => '1 MI Road',
            'pincode' => '302001',
            'state' => 'Rajasthan',
            'incoming_ids' => [],
            'outgoing_ids' => [],
        ];
    }

    public function test_the_master_adds_edits_and_deletes_a_free_number(): void
    {
        $this->signInMaster()
            ->post('/master/numbers', ['number' => '+91 98765 43210', 'direction' => 'in', 'operator' => 'VI'])
            ->assertSessionHasNoErrors();
        $number = PhoneNumber::where('number', '9876543210')->firstOrFail();

        $this->put("/master/numbers/{$number->id}", [
            'number' => '9876543211',
            'direction' => 'out',
            'operator' => 'Airtel',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['9876543211', 'out'], [$number->fresh()->number, $number->fresh()->direction]);

        $this->delete("/master/numbers/{$number->id}");
        $this->assertModelMissing($number);
    }

    public function test_the_same_number_is_not_added_twice(): void
    {
        $this->number('9876543210');

        $this->signInMaster()
            ->post('/master/numbers', ['number' => '09876543210', 'direction' => 'out'])
            ->assertSessionHasErrors('number');
    }

    public function test_a_given_number_cannot_be_deleted_or_changed(): void
    {
        $number = $this->number('9876543210', 'in', self::ADMIN);

        $this->signInMaster()
            ->delete("/master/numbers/{$number->id}")
            ->assertSessionHas('error');
        $this->put("/master/numbers/{$number->id}", ['number' => '9876543299', 'direction' => 'in'])->assertSessionHasErrors(
            'number',
        );

        $this->assertSame('9876543210', $number->fresh()->number);
    }

    public function test_excel_upload_adds_good_rows_and_reports_wrong_ones(): void
    {
        $this->number('9876543210');
        $file = UploadedFile::fake()->createWithContent(
            'numbers.csv',
            implode("\n", [
                'number,type,operator,remark',
                '9876543220,incoming,VI,',
                '9876543221,Outgoing,VI,main',
                '9876543210,incoming,VI,',
                '12,incoming,VI,',
                '9876543222,both,VI,',
            ]),
        );

        $this->signInMaster()
            ->post('/master/numbers/import', ['file' => $file])
            ->assertSessionHasNoErrors();

        $this->assertSame('in', PhoneNumber::where('number', '9876543220')->value('direction'));
        $this->assertSame('out', PhoneNumber::where('number', '9876543221')->value('direction'));
        $this->assertCount(3, session('uploadProblems'));
    }

    public function test_an_admin_gets_several_numbers_and_sees_only_its_own(): void
    {
        $in = [$this->number('9876543210'), $this->number('9876543211')];
        $out = $this->number('9876543212', 'out');
        $this->number('9876543213');

        $this->signInMaster()
            ->put(
                '/master/admins/'.self::ADMIN,
                $this->adminForm([
                    'incoming_ids' => [$in[0]->id, $in[1]->id],
                    'outgoing_ids' => [$out->id],
                ]),
            )
            ->assertSessionHasNoErrors();

        $this->assertSame(3, PhoneNumber::where('tenant_id', self::ADMIN)->count());
        tenancy()->initialize($this->tenant);
        $this->assertEqualsCanonicalizing(
            ['9876543210', '9876543211', '9876543212'],
            VirtualNumber::usable()->pluck('number')->all(),
        );
        $this->assertSame('out', VirtualNumber::where('number', '9876543212')->value('direction'));
    }

    public function test_a_number_of_another_admin_cannot_be_given_until_released(): void
    {
        $this->otherAdmin();
        $number = $this->number('9876543210', 'in', 'other');

        $this->signInMaster()
            ->put('/master/admins/'.self::ADMIN, $this->adminForm(['incoming_ids' => [$number->id]]))
            ->assertSessionHasErrors('incoming_ids');
        $this->assertSame('other', $number->fresh()->tenant_id);

        $number->update(['tenant_id' => null]);
        $this->put(
            '/master/admins/'.self::ADMIN,
            $this->adminForm(['incoming_ids' => [$number->id]]),
        )->assertSessionHasNoErrors();
        $this->assertSame(self::ADMIN, $number->fresh()->tenant_id);
    }

    public function test_an_outgoing_number_cannot_be_given_as_incoming(): void
    {
        $number = $this->number('9876543210', 'out');

        $this->expectException(ValidationException::class);
        app(NumberAssigner::class)->sync($this->tenant, 'in', [$number->id]);
    }

    public function test_release_frees_the_number_and_takes_it_from_the_agents(): void
    {
        $number = $this->number('9876543210');
        app(NumberAssigner::class)->sync($this->tenant, 'in', [$number->id]);
        tenancy()->initialize($this->tenant);
        $copy = VirtualNumber::where('number', '9876543210')->firstOrFail();
        $copy->agents()->attach($this->admin);

        $this->signInMaster()
            ->post("/master/numbers/{$number->id}/release")
            ->assertSessionHas('success');

        $this->assertNull($number->fresh()->tenant_id);
        $this->assertTrue(MasterAuditLog::where('action', 'numbers_released')->exists());
        tenancy()->initialize($this->tenant);
        $this->assertNotNull($copy->fresh()->released_at);
        $this->assertSame(0, $copy->agents()->count());
    }

    public function test_switching_a_number_off_stops_it_for_the_admin(): void
    {
        $number = $this->number('9876543210');
        app(NumberAssigner::class)->sync($this->tenant, 'in', [$number->id]);

        $this->signInMaster()->post("/master/numbers/{$number->id}/toggle");

        tenancy()->initialize($this->tenant);
        $this->assertFalse(VirtualNumber::usable()->where('number', '9876543210')->exists());
    }

    public function test_an_agent_gets_only_numbers_of_this_admin(): void
    {
        $mine = VirtualNumber::create(['number' => '9876543210', 'direction' => 'out']);
        $released = VirtualNumber::create([
            'number' => '9876543211',
            'direction' => 'out',
            'is_active' => false,
            'released_at' => now(),
        ]);
        $form = [
            'name' => 'Ravi',
            'role' => User::AGENT,
            'agent_code' => 'QA-01',
            'password' => 'agent-pass',
            'agent_kind' => 'ai',
            'languages' => ['hi'],
            'locale' => 'en',
            'is_active' => true,
        ];

        $this->signIn()
            ->post('/admin/agents', $form + ['number_ids' => [$released->id]])
            ->assertSessionHasErrors('number_ids.0');
        $this->signIn()
            ->post('/admin/agents', $form + ['number_ids' => [$mine->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame(['9876543210'], User::where('agent_code', 'QA-01')->firstOrFail()->numbers->pluck('number')->all());
    }

    public function test_the_admin_cannot_add_numbers_by_itself(): void
    {
        $this->signIn()
            ->post('/admin/numbers', ['number' => '9876543210'])
            ->assertStatus(405);
    }

    public function test_the_list_filters_and_the_screens_open(): void
    {
        $this->number('9876543210', 'in', self::ADMIN);
        $this->number('9876543211', 'out');

        $this->signInMaster()
            ->get('/master/numbers?state=free')
            ->assertOk()
            ->assertInertia(
                fn ($page) => $page
                    ->component('master/Numbers')
                    ->has('numbers.data', 1)
                    ->where('numbers.data.0.number', '9876543211')
                    ->where('totals.assigned', 1),
            );
        $this->get('/master')->assertOk()->assertInertia(fn ($page) => $page->where('numbers.list.0.admin', 'QA Calls'));
        $this->get('/master/numbers/export')->assertOk()->assertDownload();
        $this->get('/master/numbers/template')->assertOk()->assertDownload();
    }
}
