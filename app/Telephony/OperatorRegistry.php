<?php

namespace App\Telephony;

use App\Models\Setting;
use App\Telephony\Contracts\Operator;
use InvalidArgumentException;

/**
 * Finds the operator class for a key ("vi" → VodafoneIdea), from config/crm.php → operators.
 * current() is the operator this Admin uses (Settings → operator), VI by default.
 */
class OperatorRegistry
{
    public function get(string $key): Operator
    {
        $class = config("crm.operators.$key");
        if (! $class) {
            throw new InvalidArgumentException("Unknown operator [$key].");
        }

        return app($class);
    }

    public function current(): Operator
    {
        return $this->get((string) Setting::get('operator', 'vi'));
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(config('crm.operators'));
    }
}
