<?php

namespace App\Services\Calls;

use App\Models\CallFlow;
use App\Models\CallLog;
use App\Models\Group;
use App\Models\User;
use App\Models\VirtualNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Decides the next step of an incoming call. The operator's IVR asks again after every key
 * (IvrWebhookController), and the Admin can try the flow on the screen.
 *
 *   step "closed"   outside working hours: play a message, then call-back or voicemail
 *   step "menu"     play these messages and wait for a key
 *   step "connect"  ring these agents of a department
 *   step "none"     nothing is set up for this number
 *
 * $keys = all keys pressed so far, e.g. "21" = key 2 in the first menu, then key 1 in the next.
 */
class CallFlowRunner
{
    private const KEY_WAIT_SECONDS = 6;

    /** The next step for a call to one of this Admin's numbers. */
    public function next(string $number, string $keys = '', ?string $caller = null, ?Carbon $now = null): array
    {
        $virtual = VirtualNumber::usable()
            ->where('direction', 'in')
            ->where('number', $number)
            ->with('flow', 'group', 'agents')
            ->first();
        if (! $virtual) {
            return ['step' => 'none'];
        }
        if ($virtual->flow?->is_active) {
            return $this->run($virtual->flow, $keys, $caller, $now);
        }

        // No flow: the number's department, or the agents of the number.
        return $virtual->group ? $this->connect($virtual->group, null, $caller) : $this->connectAgents($virtual->agents, null);
    }

    public function run(CallFlow $flow, string $keys = '', ?string $caller = null, ?Carbon $now = null): array
    {
        $welcome = $this->message($flow->welcome_text, $flow->welcome_audio, $flow->welcome_language);
        if (! $flow->isOpenAt($now ?? now('Asia/Kolkata'))) {
            $closed = $this->message($flow->closed_text, $flow->closed_audio, $flow->welcome_language);

            return ['step' => 'closed', 'say' => array_values(array_filter([$closed])), 'then' => $flow->closed_action];
        }

        $choice = $this->walk($flow, $keys);
        if ($choice['menu']) {
            return $this->menuStep($choice, $keys === '' ? $welcome : null);
        }
        $group = Group::find($choice['group_id'] ?? $flow->group_id);
        if (! $group) {
            return ['step' => 'none'];
        }

        return $this->connect($group, $choice['language'], $caller) + [
            'campaign_id' => $choice['campaign_id'],
            'say' => $flow->hasMenu() ? [] : array_values(array_filter([$welcome])),
        ];
    }

    /**
     * Follows the keys through the menus.
     *
     * @return array{menu: ?array, wrong_key: bool, language: ?string, group_id: ?int, campaign_id: ?int}
     */
    public function walk(CallFlow $flow, string $keys): array
    {
        $at = [
            'menu' => $flow->hasMenu() ? $flow->menu : null,
            'wrong_key' => false,
            'language' => null,
            'group_id' => null,
            'campaign_id' => null,
        ];
        $digits = preg_replace('/[^0-9]/', '', $keys);

        for ($i = 0; $i < strlen($digits) && $at['menu']; $i++) {
            $option = collect($at['menu']['options'])->firstWhere('key', $digits[$i]);
            $at['wrong_key'] = $option === null;
            if (! $option) {
                continue; // the same menu again
            }
            $at['language'] = $option['language'] ?? $at['language'];
            $at['campaign_id'] = $option['campaign_id'] ?? $at['campaign_id'];
            $goesDeeper = $option['action'] === 'menu' && ! empty($option['menu']['options']);
            $at['menu'] = $goesDeeper ? $option['menu'] : null;
            $at['group_id'] = $goesDeeper ? null : $option['group_id'] ?? null;
        }

        return $at;
    }

    private function menuStep(array $choice, ?array $welcome): array
    {
        $menu = $choice['menu'];
        $say = [$welcome, $this->message($menu['say'] ?? null, $menu['audio'] ?? null, $choice['language'] ?? 'en')];
        foreach ($menu['options'] as $option) {
            $say[] = $this->message(
                $option['say'] ?? null,
                $option['audio'] ?? null,
                $option['language'] ?? ($choice['language'] ?? 'en'),
            );
        }

        return [
            'step' => 'menu',
            'wrong_key' => $choice['wrong_key'],
            'say' => array_values(array_filter($say)),
            'keys' => array_map(fn (array $option) => ['key' => $option['key'], 'label' => $option['label']], $menu['options']),
            'wait_seconds' => self::KEY_WAIT_SECONDS,
            'language' => $choice['language'],
        ];
    }

    private function connect(Group $group, ?string $language, ?string $caller): array
    {
        return array_merge($this->connectAgents($this->agentsFor($group, $language, $caller), $language), [
            'department' => $group->name,
            'department_id' => $group->id,
            'ring' => $group->ring_strategy,
            'ring_seconds' => $group->ring_seconds,
            'no_answer' => $group->no_answer,
            'fallback' => $group->no_answer === 'department' && $group->fallback
                    ? ['id' => $group->fallback->id, 'name' => $group->fallback->name]
                    : null,
        ]);
    }

    private function connectAgents(Collection $agents, ?string $language): array
    {
        return [
            'step' => 'connect',
            'language' => $language,
            'department' => null,
            'department_id' => null,
            'ring' => 'in_order',
            'ring_seconds' => 20,
            'no_answer' => 'callback',
            'fallback' => null,
            'agents' => $agents
                ->filter(fn (User $agent) => $this->canRing($agent))
                ->values()
                ->map(
                    fn (User $agent) => [
                        'id' => $agent->id,
                        'name' => $agent->name,
                        'phones' => array_values(array_filter([$agent->phone_1, $agent->phone_2])),
                    ],
                )
                ->all(),
        ];
    }

    /** The department's agents in ringing order: those who speak the caller's language; the agent the caller had before comes first. */
    private function agentsFor(Group $group, ?string $language, ?string $caller): Collection
    {
        $agents = $group->users->filter(fn (User $agent) => $this->canRing($agent))->values();
        if ($language) {
            $speakers = $agents->filter(fn (User $agent) => $agent->speaks($language))->values();
            $agents = $speakers->isNotEmpty() ? $speakers : $agents;
        }
        if ($group->ring_strategy === 'rotate') {
            $lastCall = CallLog::whereIn('agent_id', $agents->pluck('id'))
                ->groupBy('agent_id')
                ->selectRaw('agent_id, MAX(started_at) AS last_call')
                ->pluck('last_call', 'agent_id');
            $agents = $agents->sortBy(fn (User $agent) => (string) ($lastCall[$agent->id] ?? ''))->values();
        }
        if ($group->sticky_agent && $caller) {
            $before = CallLog::where('cli', $caller)
                ->whereNotNull('agent_id')
                ->where('is_missed', false)
                ->latest('id')
                ->value('agent_id');
            $agents = $agents->sortBy(fn (User $agent) => $agent->id === $before ? 0 : 1)->values();
        }

        return $agents;
    }

    /** Active, allowed to log in, takes incoming calls, and not on a break. */
    private function canRing(User $agent): bool
    {
        return $agent->role === User::AGENT &&
            $agent->mayUseApp() &&
            $agent->takes_incoming &&
            $agent->status !== 'break' &&
            filled($agent->phone_1);
    }

    /** @return array{text: ?string, audio: ?string, language: string}|null */
    private function message(?string $text, ?string $audio, string $language): ?array
    {
        if (blank($text) && blank($audio)) {
            return null;
        }

        return ['text' => $text, 'audio' => $audio ? Storage::disk('public')->url($audio) : null, 'language' => $language];
    }
}
