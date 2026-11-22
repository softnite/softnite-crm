<?php

namespace App\Telephony\Contracts;

use App\Telephony\CallEvent;
use Illuminate\Http\Request;

/**
 * What every telephone operator (Vodafone Idea, Exotel, Tata …) must do for us.
 * To add an operator: write a class in app/Telephony/Operators that implements this,
 * and add it to config/crm.php → operators. Nothing else in the app changes.
 */
interface Operator
{
    /** Short key used in webhook URLs, e.g. "vi". */
    public function key(): string;

    /**
     * Turn the operator's webhook request into our CallEvent.
     *
     * @param  string  $event  dial | attended | post | missed (from the URL)
     */
    public function parse(Request $request, string $event): CallEvent;

    /** The raw fields the operator sent (whatever the format), for logging. */
    public function payload(Request $request): array;

    /** Can we start a masked outgoing call (agent ↔ customer) through this operator? */
    public function canDialOut(): bool;

    /**
     * Ring the agent first, then connect the customer. Both see only our virtual number.
     * Returns the operator's call id. Throws when the operator does not support it yet.
     */
    public function dialOut(string $agentNumber, string $customerNumber, string $virtualNumber): string;

    /** Can we hold / transfer a live call through this operator? */
    public function canControlCalls(): bool;

    /**
     * hold, resume or transfer a live call; the operator plays $audioUrl to the waiting customer.
     * Throws when the operator refuses.
     */
    public function controlCall(string $action, string $callId, ?string $agentNumber = null, ?string $audioUrl = null): void;
}
