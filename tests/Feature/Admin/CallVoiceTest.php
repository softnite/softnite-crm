<?php

namespace Tests\Feature\Admin;

use App\Models\CallLog;
use App\Models\CallTranscript;
use App\Models\CallVoice;
use App\Models\Campaign;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/** A call recording in another language, with pretend answers of Sarvam (no real key is used). */
class CallVoiceTest extends AdminTestCase
{
    private CallLog $call;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $company = Partner::create(['code' => 'P1', 'name' => 'Acme']);
        $this->partner = $this->person('p@acme.test', User::PARTNER, $company);
        $campaign = Campaign::create(['name' => 'Loans', 'status' => 'active', 'partner_id' => $company->id]);
        $lead = Lead::create(['campaign_id' => $campaign->id, 'name' => 'Ravi', 'phone' => '9876500001', 'status' => 'new']);
        $this->call = CallLog::create([
            'call_id' => 'c1',
            'direction' => 'out',
            'last_event' => 'post',
            'lead_id' => $lead->id,
            'is_missed' => false,
            'started_at' => now(),
            'talk_seconds' => 130, // 3 started minutes
            'recording_url' => 'https://operator.test/c1.wav',
        ]);
        PlatformSetting::put('sarvam_api_key', 'test-key', secret: true);
        $this->tenant->update(['price_recording' => 3, 'wallet_balance' => 100]);
    }

    private function person(string $email, string $role, ?Partner $partner = null): User
    {
        return User::create([
            'name' => 'Person',
            'role' => $role,
            'email' => $email,
            'password' => 'portal-pass',
            'partner_id' => $partner?->id,
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    /** @param array $more answers that replace the usual ones */
    private function pretendSarvam(array $more = []): void
    {
        $upload = 'https://blob.test/up?sas=1';
        Http::fake($more + [
            'operator.test/*' => Http::response('RIFF-audio'),
            'api.sarvam.ai/speech-to-text/job/v1' => Http::response(['job_id' => 'j1'], 202),
            'api.sarvam.ai/speech-to-text/job/v1/upload-files' => Http::response(['upload_urls' => ['call.wav' => ['file_url' => $upload]]]),
            'blob.test/up*' => Http::response('', 201),
            'api.sarvam.ai/speech-to-text/job/v1/j1/start' => Http::response(['job_state' => 'Running']),
            'api.sarvam.ai/speech-to-text/job/v1/j1/status' => Http::response([
                'job_state' => 'Completed',
                'job_details' => [['outputs' => [['file_name' => '0.json']]]],
            ]),
            'api.sarvam.ai/speech-to-text/job/v1/download-files' => Http::response([
                'download_urls' => ['0.json' => ['file_url' => 'https://blob.test/down?sas=1']],
            ]),
            'blob.test/down*' => Http::response([
                'language_code' => 'hi-IN',
                'diarized_transcript' => [
                    'entries' => [
                        ['speaker_id' => '0', 'transcript' => 'नमस्ते'],
                        ['speaker_id' => '0', 'transcript' => 'मैं आशा'],
                        ['speaker_id' => '1', 'transcript' => 'हाँ बोलिए'],
                    ],
                ],
            ]),
            'api.sarvam.ai/translate' => Http::response(['translated_text' => "ನಮಸ್ತೆ ನಾನು ಆಶಾ\nಹೌದು ಹೇಳಿ"]),
            'api.sarvam.ai/text-to-speech' => Http::response(['audios' => [base64_encode('MP3-a'), base64_encode('MP3-b')]]),
        ]);
    }

    private function askAs(User $user, string $language)
    {
        return $this->signIn($user)->postJson("/call-voices/{$this->call->id}", ['language' => $language]);
    }

    private function steps(string $language, int $times = 4): CallVoice
    {
        foreach (range(1, $times) as $i) {
            $this->signIn($this->admin)->getJson("/call-voices/{$this->call->id}/$language")->assertOk();
        }

        return CallVoice::where('language', $language)->firstOrFail();
    }

    public function test_the_recording_becomes_text_and_audio_in_the_chosen_language(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'kn')->assertOk()->assertJsonPath('status', 'working');
        $voice = $this->steps('kn');

        $this->assertSame('done', $voice->status, (string) $voice->error);
        $this->assertSame([['who' => '0', 'text' => 'ನಮಸ್ತೆ ನಾನು ಆಶಾ'], ['who' => '1', 'text' => 'ಹೌದು ಹೇಳಿ']], $voice->lines);
        $this->assertSame('MP3-aMP3-b', Storage::disk('local')->get($voice->audio_path));
        $this->signIn($this->admin)->get("/call-voices/{$this->call->id}/kn/audio")->assertOk()->assertHeader('content-type', 'audio/mpeg');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'blob.test/up') && $r->body() === 'RIFF-audio');
        Http::assertSent(
            fn (Request $r) => $r->url() === 'https://api.sarvam.ai/translate' &&
                $r['source_language_code'] === 'hi-IN' &&
                $r['target_language_code'] === 'kn-IN' &&
                $r->hasHeader('api-subscription-key', 'test-key'),
        );
    }

    public function test_it_is_paid_for_only_once(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'kn');
        $this->steps('kn');
        $this->askAs($this->partner, 'kn')->assertJsonPath('status', 'done');
        $this->steps('kn', 2);
        // Another language uses the same transcript
        $this->askAs($this->partner, 'ta');
        $this->steps('ta');

        $sent = fn (string $path) => Http::recorded(fn (Request $r) => str_ends_with($r->url(), $path))->count();
        $this->assertSame([1, 2, 2], [$sent('/job/v1'), $sent('/translate'), $sent('/text-to-speech')]);
    }

    public function test_the_calls_own_language_gives_only_the_text(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'hi');
        $voice = $this->steps('hi');

        $this->assertSame(['done', null], [$voice->status, $voice->audio_path]);
        $this->assertSame('नमस्ते मैं आशा', $voice->lines[0]['text']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'text-to-speech'));
    }

    public function test_assamese_has_text_but_no_voice(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'as');
        $this->assertSame(['done', null], [$this->steps('as')->status, CallVoice::firstOrFail()->audio_path]);
    }

    public function test_odia_uses_the_code_of_sarvam(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'or');
        $this->steps('or');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sarvam.ai/translate' && $r['target_language_code'] === 'od-IN');
    }

    public function test_empty_credits_are_told_in_plain_words_and_it_can_start_again(): void
    {
        $this->pretendSarvam(['api.sarvam.ai/translate' => Http::sequence()->push([], 402)->push(['translated_text' => 'Hello'])]);
        $this->askAs($this->admin, 'en');
        $voice = $this->steps('en');
        $this->assertSame('failed', $voice->status);
        $this->assertStringContainsString('credits', $voice->error);

        $this->askAs($this->admin, 'en')->assertJsonPath('status', 'working');
        $this->assertSame('done', $this->steps('en')->status);
    }

    public function test_it_waits_while_sarvam_works(): void
    {
        $this->pretendSarvam(['api.sarvam.ai/speech-to-text/job/v1/j1/status' => Http::response(['job_state' => 'Running'])]);
        $this->askAs($this->admin, 'kn');
        $this->assertSame('working', $this->steps('kn')->status);

        CallTranscript::query()->update(['created_at' => now()->subMinutes(31)]);
        $this->assertSame('failed', $this->steps('kn', 2)->status);
    }

    public function test_the_command_goes_on_without_an_open_screen(): void
    {
        $this->pretendSarvam();
        $this->askAs($this->admin, 'kn');
        $tenant = tenant();
        foreach (range(1, 4) as $i) {
            $this->artisan('voices:continue')->assertSuccessful();
        }
        tenancy()->initialize($tenant);
        $this->assertSame('done', CallVoice::firstOrFail()->status);
    }

    public function test_who_may_ask(): void
    {
        $this->pretendSarvam();
        $other = $this->person('o@beta.test', User::PARTNER, Partner::create(['code' => 'P2', 'name' => 'Beta']));
        $this->askAs($other, 'kn')->assertForbidden();
        $this->askAs($this->person('agent@qa.test', User::AGENT), 'kn')->assertForbidden();
        $this->askAs($this->admin, 'xx')->assertUnprocessable();

        PlatformSetting::put('sarvam_api_key', null, secret: true);
        $this->askAs($this->admin, 'kn')->assertUnprocessable()->assertJsonPath('message', 'This service is not set up yet. Please contact Softnite.');
    }

    private function balance(): float
    {
        return (float) Tenant::findOrFail(self::ADMIN)->wallet_balance;
    }

    public function test_each_language_is_paid_from_the_wallet_once_when_it_is_ready(): void
    {
        $this->pretendSarvam();
        $this->signIn($this->admin)->getJson("/call-voices/{$this->call->id}")->assertJsonPath('price', 9)->assertJsonPath('ready', []);
        $this->signIn($this->partner)->getJson("/call-voices/{$this->call->id}")->assertJsonPath('price', null);
        $this->askAs($this->admin, 'kn');
        $this->assertSame(100.0, $this->balance(), 'not ready yet');
        $this->steps('kn');
        $this->assertSame(91.0, $this->balance(), '3 minutes × ₹3');

        $this->askAs($this->partner, 'kn')->assertJsonPath('status', 'done');
        $this->steps('kn', 2);
        $this->assertSame(91.0, $this->balance(), 'hearing it again is free');
        $this->askAs($this->admin, 'hi');
        $this->steps('hi');
        $this->assertSame(82.0, $this->balance());
    }

    public function test_a_failed_one_costs_nothing_and_an_empty_wallet_starts_nothing(): void
    {
        $this->pretendSarvam(['api.sarvam.ai/translate' => Http::response([], 500)]);
        $this->askAs($this->admin, 'kn');
        $this->assertSame('failed', $this->steps('kn')->status);
        $this->assertSame(100.0, $this->balance());

        $this->tenant->update(['wallet_balance' => 8]);
        $this->askAs($this->admin, 'ta')->assertStatus(402);
        $this->assertSame(0, CallVoice::where('language', 'ta')->count());
    }

    public function test_master_sets_key_and_price(): void
    {
        $this->signInMaster()
            ->put('/master/paid-services/recording', ['sarvam_api_key' => '', 'price_recording' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame('test-key', PlatformSetting::get('sarvam_api_key'), 'an empty box keeps the key');
        $this->assertSame('5', (string) PlatformSetting::get('price_recording'));
        $this->signInMaster()->get('/master/paid-services')->assertOk()->assertDontSee('test-key');
    }
}
