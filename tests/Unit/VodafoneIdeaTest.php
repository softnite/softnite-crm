<?php

namespace Tests\Unit;

use App\Telephony\CallEvent;
use App\Telephony\Operators\VodafoneIdea;
use App\Telephony\UrlDialer;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

/** VI sends the same fields as query string, form, JSON or XML — all must read the same. */
class VodafoneIdeaTest extends TestCase
{
    private const FIELDS = [
        'callid' => 'C1',
        'dni' => '8045001234',
        'cli' => '919876543210',
        'agentnumber' => '9811111111',
        'dialstatus' => 'Success',
        'starttime' => '15112026101500',
        'totaldur' => '180',
        'ogdur' => '170',
        'voice' => 'https://cts.vodafoneidea.com/rec/C1.wav',
    ];

    public function test_query_string(): void
    {
        $this->assertCall((new VodafoneIdea)->parse(Request::create('/hook?'.http_build_query(self::FIELDS)), 'post'));
    }

    public function test_json_body(): void
    {
        $request = Request::create(
            '/hook',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(self::FIELDS),
        );
        $this->assertCall((new VodafoneIdea)->parse($request, 'post'));
    }

    public function test_xml_body(): void
    {
        $xml = '<call>'.collect(self::FIELDS)->map(fn ($v, $k) => "<$k>$v</$k>")->implode('').'</call>';
        $request = Request::create('/hook', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/xml'], $xml);
        $this->assertCall((new VodafoneIdea)->parse($request, 'post'));
    }

    /** Call Now only accepts public https addresses (never our own server or the office network). */
    public function test_call_now_address_must_be_public_https(): void
    {
        foreach (
            ['http://203.0.113.10/c2c', 'https://127.0.0.1/c2c', 'https://10.0.0.5/c2c', 'https://192.168.1.5/c2c'] as $url
        ) {
            try {
                UrlDialer::assertPublicHttps($url);
                $this->fail("$url should be refused");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        UrlDialer::assertPublicHttps('https://8.8.8.8/c2c');
        $this->addToAssertionCount(1);
    }

    private function assertCall(CallEvent $e): void
    {
        $this->assertSame('C1', $e->callId);
        $this->assertSame('9876543210', $e->cli); // +91 removed
        $this->assertSame('9811111111', $e->agentNumber);
        $this->assertTrue($e->wasAnswered());
        $this->assertSame(170, $e->talkSeconds);
        $this->assertSame('2026-11-15 10:15:00', $e->startedAt?->format('Y-m-d H:i:s'));
        $this->assertNotNull($e->recordingUrl);
    }
}
