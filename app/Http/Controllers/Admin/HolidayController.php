<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\AgentHoliday;
use App\Models\User;
use App\Services\Agents\WorkCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Admin → Assign holiday: weekly off days and holidays for one or many agents. */
class HolidayController extends Controller
{
    private const DAY_NAMES = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function index(): Response
    {
        return Inertia::render('admin/AssignHoliday', [
            'agents' => $this->agents()->map(
                fn (User $agent) => [
                    ...$agent->only('id', 'name', 'agent_code'),
                    'grade' => $agent->agentService?->grade,
                    'price' => $agent->agentService ? (float) $agent->agentService->price : null,
                    'weekly_off' => WorkCalendar::weeklyOff($agent),
                    'holidays' => $agent->holidays->map(
                        fn (AgentHoliday $holiday) => [
                            'id' => $holiday->id,
                            'date' => $holiday->date->toDateString(),
                            'name' => $holiday->name,
                        ],
                    ),
                ],
            ),
            'days' => self::DAY_NAMES,
        ]);
    }

    public function weeklyOff(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'agent_ids' => ['required', 'array'],
            'agent_ids.*' => [Rule::exists('users', 'id')->where('role', User::AGENT)],
            'days' => ['required', 'array', 'max:3'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
        ]);
        $days = collect($data['days'])->map(fn ($day) => (int) $day)->sort()->values()->all();
        User::whereIn('id', $data['agent_ids'])
            ->get()
            ->each->update(['weekly_off' => $days]);

        return back()->with('success', __('Weekly off saved for :count agents.', ['count' => count($data['agent_ids'])]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'agent_ids' => ['required', 'array'],
            'agent_ids.*' => [Rule::exists('users', 'id')->where('role', User::AGENT)],
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:80'],
        ]);
        foreach ($data['agent_ids'] as $agentId) {
            AgentHoliday::updateOrCreate(['user_id' => $agentId, 'date' => $data['date']], ['name' => $data['name']]);
        }

        return back()->with('success', __('Holiday given to :count agents.', ['count' => count($data['agent_ids'])]));
    }

    public function destroy(AgentHoliday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back()->with('success', __('Holiday removed.'));
    }

    public function export(): BinaryFileResponse
    {
        $rows = $this->agents()
            ->map(
                fn (User $agent) => [
                    $agent->name,
                    $agent->agent_code,
                    $agent->agentService?->grade,
                    $agent->agentService?->price,
                    collect(WorkCalendar::weeklyOff($agent))->map(fn (int $day) => self::DAY_NAMES[$day])->implode(', '),
                    $agent->holidays->map(fn (AgentHoliday $h) => $h->date->format('d-m-Y').' '.$h->name)->implode(', '),
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(['Agent name', 'Agent ID', 'Grade', 'Price', 'Weekly off', 'Holidays'], $rows),
            'agent-holidays.xlsx',
        );
    }

    private function agents()
    {
        return User::where('role', User::AGENT)
            ->where('is_active', true)
            ->with(['agentService', 'holidays' => fn ($q) => $q->orderBy('date')])
            ->orderBy('name')
            ->get();
    }
}
