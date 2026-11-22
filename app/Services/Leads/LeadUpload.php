<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\Alerts\Alerts;
use Illuminate\Http\UploadedFile;

/** An Excel of leads from start to end: read it, give the leads to agents, and tell the agents. */
class LeadUpload
{
    /** Leads the last upload gave to agents. */
    public int $given = 0;

    public function __construct(private LeadImporter $importer, private LeadAssigner $assigner, private Alerts $alerts) {}

    /** @param array<string, int> $agentsByCode agent ID in the file => user id */
    public function run(UploadedFile $file, ?int $campaignId, bool $assign = true, array $agentsByCode = []): LeadImport
    {
        $lastId = (int) Lead::max('id');
        $result = $this->importer->import($file, $campaignId, agentsByCode: $agentsByCode);
        $new = fn () => Lead::where('id', '>', $lastId)
            ->where('source_ref', $result->file_name)
            ->where('created_by', auth()->id());
        if ($assign) {
            $this->assigner->assign($new()->whereNull('assigned_to')->with('campaign')->get());
        }

        $counts = $new()
            ->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, count(*) as n')
            ->groupBy('assigned_to')
            ->pluck('n', 'assigned_to');
        $this->given = (int) $counts->sum();
        foreach (User::whereKey($counts->keys())->get() as $agent) {
            $this->alerts->send(
                [$agent],
                'leads',
                ':count new leads were given to you.',
                ['count' => (int) $counts[$agent->id]],
                '/agent',
            );
        }

        return $result;
    }
}
