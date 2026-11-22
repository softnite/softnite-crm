<?php

namespace App\Services\Agents;

use App\Models\SalaryProfile;
use App\Models\User;

/**
 * An agent's papers: address, Aadhaar, PAN and bank account. Aadhaar and account number are stored encrypted and never
 * sent back to the browser in full; an empty box on the form keeps the saved one.
 */
class AgentDetails
{
    public const RULES = [
        'mobile' => ['nullable', 'digits:10'],
        'address' => ['nullable', 'string', 'max:500'],
        'pincode' => ['nullable', 'digits:6'],
        'state' => ['nullable', 'string', 'max:60'],
        'aadhaar' => ['nullable', 'digits:12'],
        'agent_service_id' => ['nullable', 'exists:agent_services,id'],
        'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/i'],
        'bank_name' => ['nullable', 'string', 'max:80'],
        'account_number' => ['nullable', 'digits_between:6,20'],
        'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/i'],
    ];

    /** @param array $data validated with RULES */
    public function save(User $agent, array $data): void
    {
        $person = array_intersect_key($data, array_flip(['mobile', 'address', 'pincode', 'state', 'agent_service_id']));
        if (! empty($data['aadhaar'])) {
            $person['aadhaar'] = $data['aadhaar'];
        }
        $agent->update($person);

        $bank = [
            'pan' => $this->upper($data['pan'] ?? null),
            'bank_name' => $data['bank_name'] ?? null,
            'ifsc' => $this->upper($data['ifsc'] ?? null),
        ];
        if (! empty($data['account_number'])) {
            $bank['account_number'] = $data['account_number'];
        }
        $profile = SalaryProfile::firstOrNew(['user_id' => $agent->id]);
        // The price of the agent's service is the monthly salary.
        if ($agent->agentService && (! $profile->exists || $agent->wasChanged('agent_service_id'))) {
            $bank['monthly_salary'] = $agent->agentService->price;
        }
        $profile->fill($bank)->save();
    }

    /** For the agent list and form. */
    public function forForm(User $agent): array
    {
        return [
            ...$agent->only('mobile', 'address', 'pincode', 'state', 'agent_service_id'),
            'grade' => $agent->agentService?->grade,
            'price' => $agent->agentService ? (float) $agent->agentService->price : null,
            'service' => $agent->agentService?->name,
            'aadhaar_end' => $agent->aadhaar ? 'XXXX XXXX '.substr($agent->aadhaar, -4) : null,
            'pan' => $agent->salaryProfile?->pan,
            'bank_name' => $agent->salaryProfile?->bank_name,
            'ifsc' => $agent->salaryProfile?->ifsc,
            'account_end' => $agent->salaryProfile?->maskedAccount(),
        ];
    }

    private function upper(?string $text): ?string
    {
        return $text ? strtoupper($text) : null;
    }
}
