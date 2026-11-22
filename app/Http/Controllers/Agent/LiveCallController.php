<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\User;
use App\Services\Calls\CallControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The agent's buttons during a live call: hold, resume, transfer to another agent. */
class LiveCallController extends Controller
{
    public function __construct(private CallControl $control) {}

    /** Agents this call can go to. */
    public function agents(Request $request): JsonResponse
    {
        return response()->json(
            $this->control->agentsFor($request->user())->map(
                fn (User $agent) => [
                    'id' => $agent->id,
                    'name' => $agent->name,
                    'languages' => $agent->languages ?? [],
                    'departments' => $agent->groups->pluck('name'),
                    'on_call' => $agent->getAttribute('on_call'),
                ],
            ),
        );
    }

    public function hold(Request $request, CallLog $call): JsonResponse
    {
        return $this->attempt(fn () => $this->control->hold($call, $request->user()));
    }

    public function resume(Request $request, CallLog $call): JsonResponse
    {
        return $this->attempt(fn () => $this->control->resume($call, $request->user()));
    }

    public function transfer(Request $request, CallLog $call): JsonResponse
    {
        $data = $request->validate(['agent_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(
            fn () => $this->control->transfer($call, $request->user(), User::findOrFail($data['agent_id']), $data['note'] ?? null),
        );
    }

    private function attempt(callable $action): JsonResponse
    {
        try {
            $action();

            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => Str::limit($e->getMessage(), 200)], 422);
        }
    }
}
