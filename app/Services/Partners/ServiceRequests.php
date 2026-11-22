<?php

namespace App\Services\Partners;

use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VirtualNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Service requests of partners (Ticket): make one, and change its status with a remark.
 * What a request needs depends on its type (Ticket::TYPES → needs): services, agent or number.
 */
class ServiceRequests
{
    /** Validation rules for the chosen type; a partner chooses only from its own services and agents. */
    public function rules(string $type, Partner $partner): array
    {
        $rules = [
            'type' => ['required', Rule::in(array_keys(Ticket::TYPES))],
            'remark' => ['required', 'string', 'max:2000'],
        ];

        return $rules +
            match (Ticket::TYPES[$type]['needs'] ?? null) {
                'services' => [
                    'service_ids' => ['required', 'array', 'min:1'],
                    'service_ids.*' => [Rule::exists('partner_services', 'id')],
                ],
                'agent' => ['agent_id' => ['required', Rule::in($partner->agents()->pluck('users.id'))]],
                'number' => ['number_id' => ['required', Rule::in($this->freeNumbers()->pluck('id'))]],
                default => [],
            };
    }

    public function create(Partner $partner, User $by, array $data): Ticket
    {
        return DB::connection('tenant')->transaction(function () use ($partner, $by, $data) {
            $ticket = Ticket::create([
                'partner_id' => $partner->id,
                'type' => $data['type'],
                'subject' => Ticket::label($data['type']),
                'details' => $this->details($data),
                'status' => 'open',
                'created_by' => $by->id,
            ]);
            $ticket->update(['ticket_no' => 'SR-'.now()->format('y').str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT)]);
            $ticket->replies()->create(['user_id' => $by->id, 'body' => $data['remark'], 'status' => 'open']);

            return $ticket;
        });
    }

    /** Only the call center changes the status, always with a remark; the time is the server's. */
    public function changeStatus(Ticket $ticket, User $by, string $status, string $remark): void
    {
        if ($ticket->status === $status) {
            throw new RuntimeException(__('The request already has this status.'));
        }
        DB::connection('tenant')->transaction(function () use ($ticket, $by, $status, $remark) {
            $ticket->update(['status' => $status]);
            $ticket->replies()->create(['user_id' => $by->id, 'body' => $remark, 'status' => $status]);
        });
    }

    /** Incoming numbers of the Admin that nobody has, for "change incoming number". */
    public function freeNumbers()
    {
        return VirtualNumber::usable()
            ->where('direction', 'in')
            ->whereNull('partner_id')
            ->whereDoesntHave('agents')
            ->orderBy('number')
            ->get(['id', 'number']);
    }

    /** Names as they were when the request was made, so the request stays readable later. */
    private function details(array $data): array
    {
        if (isset($data['service_ids'])) {
            return [
                'services' => PartnerService::with('agentService')
                    ->whereIn('id', $data['service_ids'])
                    ->get()
                    ->map(fn (PartnerService $service) => $service->toOption())
                    ->all(),
            ];
        }
        if (isset($data['agent_id'])) {
            $agent = User::findOrFail($data['agent_id']);

            return ['agent' => ['id' => $agent->id, 'name' => $agent->name, 'code' => $agent->agent_code]];
        }
        if (isset($data['number_id'])) {
            return ['number' => VirtualNumber::findOrFail($data['number_id'])->number];
        }

        return [];
    }
}
