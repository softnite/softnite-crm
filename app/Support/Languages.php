<?php

namespace App\Support;

/**
 * The 12 app languages (config/crm.php → languages) and the state → language guess for leads.
 */
class Languages
{
    /** @return list<string> e.g. ['en', 'hi', 'kn', …] */
    public static function codes(): array
    {
        return array_keys(config('crm.languages'));
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && array_key_exists($code, config('crm.languages'));
    }

    /** For dropdowns: [['code' => 'hi', 'name' => 'हिन्दी', 'english' => 'Hindi'], …] */
    public static function options(): array
    {
        return collect(config('crm.languages'))
            ->map(fn ($l, $code) => ['code' => $code, 'name' => $l['name'], 'english' => $l['english']])
            ->values()
            ->all();
    }

    /** Accepts "hi", "Hindi" or "हिन्दी" (as people type it in Excel) and returns the code, or null. */
    public static function find(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));
        if ($value === '') {
            return null;
        }
        foreach (config('crm.languages') as $code => $l) {
            if ($value === $code || $value === mb_strtolower($l['english']) || $value === mb_strtolower($l['name'])) {
                return $code;
            }
        }

        return null;
    }

    /** Language for a lead from its state; Hindi when the state is unknown. */
    public static function forState(?string $state): string
    {
        return config('crm.state_language')[mb_strtolower(trim((string) $state))] ?? 'hi';
    }
}
