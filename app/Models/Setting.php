<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Simple key → value settings of one Admin.
 *   Setting::get('work_start', '10:00');   Setting::put('work_start', '09:30');
 * Secrets (e.g. the Facebook page token) are stored encrypted with putSecret() / secret().
 */
class Setting extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function putSecret(string $key, ?string $value): void
    {
        static::put($key, $value ? encrypt($value) : null);
    }

    public static function secret(string $key): ?string
    {
        $stored = static::get($key);

        return $stored ? decrypt($stored) : null;
    }
}
