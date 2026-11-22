<?php

namespace App\Services\Numbers;

use App\Models\Central\MasterAuditLog;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use App\Models\VirtualNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives Softnite's numbers to an Admin and takes them back.
 *   sync()     the Admin has exactly these numbers of one direction (Master Admin → Admins → add / edit)
 *   release()  one number is taken back and is free for another Admin
 * A number held by another Admin, or switched off, cannot be given.
 * The Admin's own database keeps a copy (virtual_numbers); a released number is switched off there, never deleted,
 * because old calls point to it.
 */
class NumberAssigner
{
    /** Before a new Admin is created: can all these numbers be given? (throws with the reason) @param int[] $numberIds */
    public function assertFree(string $direction, array $numberIds): void
    {
        $this->checkAvailable(null, $direction, PhoneNumber::whereIn('id', $numberIds)->get());
    }

    /** @param int[] $numberIds */
    public function sync(Tenant $tenant, string $direction, array $numberIds): void
    {
        DB::connection((new PhoneNumber)->getConnectionName())->transaction(function () use ($tenant, $direction, $numberIds) {
            $wanted = PhoneNumber::whereIn('id', $numberIds)->lockForUpdate()->get();
            $this->checkAvailable($tenant, $direction, $wanted);

            $released = PhoneNumber::where('tenant_id', $tenant->id)
                ->where('direction', $direction)
                ->whereNotIn('id', $wanted->pluck('id'))
                ->lockForUpdate()
                ->get();
            $released->each->update(['tenant_id' => null, 'assigned_at' => null]);

            $added = $wanted->whereNull('tenant_id');
            $added->each->update(['tenant_id' => $tenant->id, 'assigned_at' => now()]);

            $this->copyToAdmin($tenant, $added, $released);
            $this->log($tenant, $added, $released);
        });
    }

    public function release(PhoneNumber $number): void
    {
        $tenant = $number->tenant;
        if (! $tenant) {
            return;
        }
        $number->update(['tenant_id' => null, 'assigned_at' => null]);
        $this->copyToAdmin($tenant, collect(), collect([$number]));
        $this->log($tenant, collect(), collect([$number]));
    }

    /** Switching a number off / on in the Master list does the same in the Admin's copy. */
    public function copyActive(PhoneNumber $number): void
    {
        $number->tenant?->run(
            fn () => VirtualNumber::where('number', $number->number)
                ->whereNull('released_at')
                ->update(['is_active' => $number->is_active]),
        );
    }

    private function checkAvailable(?Tenant $tenant, string $direction, Collection $numbers): void
    {
        $field = $direction === PhoneNumber::IN ? 'incoming_ids' : 'outgoing_ids';
        foreach ($numbers as $number) {
            $problem = match (true) {
                $number->tenant_id !== null && $number->tenant_id !== $tenant?->id => __(
                    'Number :number is already given to another Admin.',
                    ['number' => $number->number],
                ),
                $number->direction !== $direction => __('Number :number is not for this kind of call.', [
                    'number' => $number->number,
                ]),
                ! $number->is_active && $number->tenant_id === null => __('Number :number is switched off.', [
                    'number' => $number->number,
                ]),
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages([$field => $problem]);
            }
        }
    }

    private function copyToAdmin(Tenant $tenant, Collection $added, Collection $released): void
    {
        if ($added->isEmpty() && $released->isEmpty()) {
            return;
        }
        $tenant->run(function () use ($added, $released) {
            foreach ($added as $number) {
                VirtualNumber::updateOrCreate(
                    ['number' => $number->number],
                    [
                        'direction' => $number->direction,
                        'is_active' => true,
                        'released_at' => null,
                    ],
                );
            }
            foreach ($released as $number) {
                $copy = VirtualNumber::where('number', $number->number)->first();
                $copy?->agents()->detach();
                $copy?->update([
                    'is_active' => false,
                    'released_at' => now(),
                    'call_flow_id' => null,
                    'group_id' => null,
                    'partner_id' => null,
                ]);
            }
        });
    }

    private function log(Tenant $tenant, Collection $added, Collection $released): void
    {
        if ($added->isNotEmpty()) {
            MasterAuditLog::record('numbers_assigned', $tenant->id, $added->pluck('number')->implode(', '));
        }
        if ($released->isNotEmpty()) {
            MasterAuditLog::record('numbers_released', $tenant->id, $released->pluck('number')->implode(', '));
        }
    }
}
