<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** PIN code → district and state (India Post's public lookup, remembered for 30 days). Only the PIN is sent. */
class Pincode
{
    /** @return array{district: string, state: string}|null */
    public static function find(string $pincode): ?array
    {
        return Cache::remember("pincode:$pincode", now()->addDays(30), function () use ($pincode) {
            try {
                // India Post drops requests without a browser-like User-Agent.
                $office = Http::timeout(8)
                    ->acceptJson()
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible)'])
                    ->get("https://api.postalpincode.in/pincode/$pincode")
                    ->json('0.PostOffice.0');
            } catch (Throwable) {
                return null;
            }

            return $office ? ['district' => $office['District'], 'state' => self::stateName($office['State'])] : null;
        });
    }

    /** India Post writes "Jammu & Kashmir"; our list (config crm.gst_states) writes "and". */
    private static function stateName(string $name): string
    {
        $plain = fn (string $s) => strtolower(str_replace([' & ', ' '], [' and ', ''], $s));
        foreach (config('crm.gst_states') as $state) {
            if ($plain($state) === $plain($name)) {
                return $state;
            }
        }

        return $name;
    }
}
