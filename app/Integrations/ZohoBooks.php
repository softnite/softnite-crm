<?php

namespace App\Integrations;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Zoho Books API (v3) with a Zoho "Self Client": client id/secret + refresh token (or a one-time grant code that is
 * exchanged for the refresh token on first use). Copied from the Softnite ERP; here the keys come as a plain array
 * (data_center, organization_id, client_id, client_secret, refresh_token, grant_code).
 */
class ZohoBooks
{
    /** Zoho data centre → domain suffix. India accounts are on .in */
    public const DC = [
        'in' => 'in',
        'com' => 'com',
        'eu' => 'eu',
        'au' => 'com.au',
        'jp' => 'jp',
        'ca' => 'zohocloud.ca',
        'sa' => 'sa',
    ];

    /**
     * @param  string|null  $cacheKey  token cache key (default: per business) — Softnite's own Zoho uses its own key
     * @param  \Closure|null  $onRefresh  saves a refresh token got from a grant code (default: into the Integration row)
     */
    public function __construct(private array $creds, private string $cacheKey, private ?\Closure $onRefresh = null) {}

    private function cred(string $key): ?string
    {
        return $this->creds[$key] ?? null;
    }

    private function dc(): string
    {
        return self::DC[$this->cred('data_center') ?: 'in'] ?? 'in';
    }

    private function accounts(): string
    {
        return 'https://accounts.zoho.'.$this->dc().'/oauth/v2/token';
    }

    private function api(): string
    {
        return 'https://www.zohoapis.'.$this->dc().'/books/v3/';
    }

    /** Access token (cached ~55 min). Exchanges a pasted grant code for a refresh token the first time. */
    public function token(): string
    {
        $key = $this->cacheKey;
        if (is_string($t = Cache::get($key))) {
            return $t;
        }
        $refresh = (string) $this->cred('refresh_token');
        if ($refresh === '' && filled($this->cred('grant_code'))) {
            // A grant code works ONCE: one exchange at a time (the 10-minute sync and a Save could both try it), and a
            // refused code is forgotten — before (12 Nov) the dead code stayed saved and every Save / sync retried it,
            // so Zoho said "invalid_code" for ever.
            $exchanged = Cache::lock($key.':grant', 30)->block(25, function () use ($key) {
                if (is_string($t = Cache::get($key))) {
                    return [null, $t]; // the other run already exchanged it
                }
                $r = Http::asForm()
                    ->timeout(20)
                    ->post($this->accounts(), [
                        'grant_type' => 'authorization_code',
                        'code' => trim((string) $this->cred('grant_code')),
                        'client_id' => trim((string) $this->cred('client_id')),
                        'client_secret' => trim((string) $this->cred('client_secret')),
                    ]);
                $refresh = (string) $r->json('refresh_token');
                $this->saveTokens($refresh !== '' ? $refresh : null);
                if ($refresh === '') {
                    $err = (string) ($r->json('error') ?? $r->status());
                    throw new RuntimeException(
                        'Zoho did not accept the grant code ('.
                            $err.
                            ')'.
                            match ($err) {
                                'invalid_code' => ' — it was already used or has expired (codes last only the minutes you chose). Make a NEW code in api-console.zoho.'.
                                    $this->dc().
                                    ' with the same Zoho login as the organisation, paste it and press Save at once.',
                                'invalid_client' => ' — the Client ID / Client secret do not match the Self Client.',
                                default => '.',
                            },
                    );
                }
                if ($t = (string) $r->json('access_token')) {
                    Cache::put($key, $t, 55 * 60);
                }

                return [$refresh, $t ?: null];
            });
            if ($exchanged[1]) {
                return $exchanged[1];
            }
            $refresh = (string) ($exchanged[0] ?? $this->cred('refresh_token'));
        }
        if ($refresh === '') {
            throw new RuntimeException('Add the Zoho refresh token (or a fresh grant code).');
        }
        $r = Http::asForm()
            ->timeout(20)
            ->post($this->accounts(), [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => (string) $this->cred('client_id'),
                'client_secret' => (string) $this->cred('client_secret'),
            ]);
        $t = (string) $r->json('access_token');
        if ($t === '') {
            throw new RuntimeException(
                'Zoho refused the client id / secret / refresh token ('.($r->json('error') ?? $r->status()).').',
            );
        }
        Cache::put($key, $t, 55 * 60);

        return $t;
    }

    /** After a grant-code exchange: keep the refresh token (if any) and always forget the used code. */
    private function saveTokens(?string $refresh): void
    {
        $this->creds['refresh_token'] = $refresh ?: $this->creds['refresh_token'] ?? null;
        $this->creds['grant_code'] = null;
        if ($this->onRefresh) {
            ($this->onRefresh)($refresh);
        }
    }

    /**
     * Zoho Books allows about 1000 API calls a day per organisation (and 100 a minute). We stop a little before
     * the daily limit so the business can still open / fix things in Zoho by hand the same day.
     */
    public const DAILY_BUDGET = 900;

    private const PER_MINUTE = 90;

    /** Books API calls made today (India date) for this Zoho login. */
    public function callsToday(): int
    {
        return (int) Cache::get($this->counterKey('day'), 0);
    }

    private function counterKey(string $span): string
    {
        $base = $this->cacheKey.':calls:';

        return $span === 'day' ? $base.now('Asia/Kolkata')->toDateString() : $base.now()->format('YmdHi');
    }

    /** Counts the call; refuses once today's budget is used, and (in the nightly job) waits when a minute is full. */
    private function countCall(): void
    {
        if ($this->callsToday() >= self::DAILY_BUDGET) {
            throw new ZohoBudgetUsed(
                'Zoho Books daily API limit nearly used ('.
                    self::DAILY_BUDGET.
                    ' calls today) — the rest will go tomorrow night.',
            );
        }
        if (app()->runningInConsole() && (int) Cache::get($this->counterKey('minute'), 0) >= self::PER_MINUTE) {
            sleep(61 - (int) now()->format('s'));
        }
        Cache::add($this->counterKey('day'), 0, now()->addDays(2));
        Cache::increment($this->counterKey('day'));
        Cache::add($this->counterKey('minute'), 0, 120);
        Cache::increment($this->counterKey('minute'));
    }

    public function get(string $path, array $query = []): array
    {
        $this->countCall();

        return $this->handle(
            Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->token()])
                ->acceptJson()
                ->timeout(30)
                ->get($this->api().$path, [...$query, 'organization_id' => $this->cred('organization_id')]),
        );
    }

    public function post(string $path, array $body, array $query = []): array
    {
        $this->countCall();

        return $this->handle(
            Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->token()])
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post(
                    $this->api().
                        $path.
                        '?'.
                        http_build_query([...$query, 'organization_id' => $this->cred('organization_id')]),
                    $body,
                ),
        );
    }

    private function handle(Response $r): array
    {
        $j = $r->json() ?? [];
        if ($r->status() === 429) {
            throw new ZohoBudgetUsed('Zoho Books says too many API calls today — the rest will go tomorrow night.');
        }
        if (! $r->successful() || (int) ($j['code'] ?? 0) !== 0) {
            throw new RuntimeException('Zoho Books: '.($j['message'] ?? 'error '.$r->status()));
        }

        return $j;
    }
}
