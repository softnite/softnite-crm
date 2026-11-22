<?php

namespace App\Services\Numbers;

use App\Models\Partner;
use App\Models\User;
use App\Models\VirtualNumber;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who has which of the Admin's numbers: a number is with one agent or one partner, never two.
 * (Several agents answer one incoming number through its call flow and departments.)
 */
class NumberShare
{
    /** @param int[] $numberIds */
    public function giveToAgent(User $agent, array $numberIds): void
    {
        $this->assertFree($numberIds, agent: $agent);
        $agent->numbers()->sync($numberIds);
    }

    /** @param int[] $numberIds */
    public function giveToPartner(Partner $partner, array $numberIds): void
    {
        $this->assertFree($numberIds, partner: $partner);
        VirtualNumber::where('partner_id', $partner->id)
            ->whereNotIn('id', $numberIds)
            ->update(['partner_id' => null]);
        VirtualNumber::whereIn('id', $numberIds)->update(['partner_id' => $partner->id]);
    }

    /** All usable numbers with the name of who has them, for the dropdowns. */
    public function options(): Collection
    {
        return VirtualNumber::usable()->with('agents:id,name', 'partner:id,name')->orderBy('number')->get()->map(
            fn (VirtualNumber $n) => [
                'id' => $n->id,
                'number' => $n->number,
                'direction' => $n->direction,
                'label' => $n->label,
                'agent_id' => $n->agents->first()?->id,
                'partner_id' => $n->partner_id,
                'holder' => $n->agents->first()?->name ?? $n->partner?->name,
            ],
        );
    }

    /** @param int[] $numberIds */
    private function assertFree(array $numberIds, ?User $agent = null, ?Partner $partner = null): void
    {
        foreach (
            VirtualNumber::usable()->whereIn('id', $numberIds)->with('agents:id,name', 'partner:id,name')->get() as $number
        ) {
            $otherAgent = $number->agents->first(fn (User $holder) => $holder->id !== $agent?->id);
            $otherPartner = $number->partner_id !== null && $number->partner_id !== $partner?->id ? $number->partner : null;
            if ($otherAgent || $otherPartner) {
                throw ValidationException::withMessages([
                    'number_ids' => __('Number :number is already with :name.', [
                        'number' => $number->number,
                        'name' => ($otherAgent ?? $otherPartner)->name,
                    ]),
                ]);
            }
        }
    }
}
