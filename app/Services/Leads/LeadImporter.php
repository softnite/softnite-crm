<?php

namespace App\Services\Leads;

use App\Imports\PlainRows;
use App\Models\DndNumber;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Support\Languages;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Reads an Excel / CSV file of leads.
 *
 * Columns (first row = headings, any order, case does not matter):
 *   name, mobile (or phone), email, state, city, language, agent_id
 * Any other column is kept in the lead's "extra" details.
 *
 * Each row is checked:
 *   invalid   not a 10-digit Indian mobile  → saved but flagged, never called
 *   dnd       on the Do-Not-Disturb list     → saved but flagged, never called
 *   duplicate already a lead in this campaign → skipped
 * Language: the column if given, else guessed from the state.
 */
class LeadImporter
{
    private const AGENT_COLUMNS = ['agent_id', 'agent_code', 'agent'];

    public const PHONE_COLUMNS = ['mobile', 'phone', 'mobile_no', 'phone_number', 'mobile_number', 'contact', 'number'];

    /** $agentsByCode = agent ID => user id: a row with one of these agent IDs goes to that agent. @param array<string, int> $agentsByCode */
    public function import(UploadedFile $file, ?int $campaignId, string $source = 'excel', array $agentsByCode = []): LeadImport
    {
        $rows = Excel::toArray(new PlainRows, $file)[0] ?? [];
        $headings = array_map(fn ($h) => Str::snake(trim((string) $h)), array_shift($rows) ?? []);

        $summary = LeadImport::create([
            'file_name' => $file->getClientOriginalName(),
            'campaign_id' => $campaignId,
            'created_by' => auth()->id(),
        ]);

        $dnd = DndNumber::pluck('phone')->flip();
        $existing = Lead::where('campaign_id', $campaignId)->pluck('phone')->flip();
        $counts = ['total' => 0, 'added' => 0, 'duplicates' => 0, 'dnd' => 0, 'invalid' => 0];

        foreach ($rows as $row) {
            $data = array_combine($headings, array_pad(array_slice($row, 0, count($headings)), count($headings), null));
            if (! array_filter($data, fn ($v) => trim((string) $v) !== '')) {
                continue; // empty line
            }
            $counts['total']++;

            $phone = Phone::clean($this->first($data, self::PHONE_COLUMNS));
            if ($phone !== '' && isset($existing[$phone])) {
                $counts['duplicates']++;

                continue;
            }

            $isInvalid = ! Phone::isValid($phone);
            $isDnd = ! $isInvalid && isset($dnd[$phone]);
            $counts['invalid'] += $isInvalid ? 1 : 0;
            $counts['dnd'] += $isDnd ? 1 : 0;

            $state = $this->first($data, ['state']);
            Lead::create([
                'campaign_id' => $campaignId,
                'name' => $this->first($data, ['name', 'customer_name', 'full_name']) ?: null,
                'phone' => $phone,
                'email' => $this->first($data, ['email', 'email_id', 'mail']) ?: null,
                'state' => $state ?: null,
                'city' => $this->first($data, ['city', 'district']) ?: null,
                'language' => Languages::find($this->first($data, ['language', 'lang'])) ?? Languages::forState($state),
                'source' => $source,
                'source_ref' => $file->getClientOriginalName(),
                'assigned_to' => $isInvalid || $isDnd ? null : $agentsByCode[strtoupper($this->first($data, self::AGENT_COLUMNS))] ?? null,
                'is_invalid' => $isInvalid,
                'is_dnd' => $isDnd,
                'extra' => $this->extraColumns($data) ?: null,
                'created_by' => auth()->id(),
            ]);
            $existing[$phone] = true;
            $counts['added']++;
        }

        $summary->update($counts);

        return $summary;
    }

    private function first(array $data, array $names): string
    {
        foreach ($names as $name) {
            if (isset($data[$name]) && trim((string) $data[$name]) !== '') {
                return trim((string) $data[$name]);
            }
        }

        return '';
    }

    private function extraColumns(array $data): array
    {
        $known = array_merge(self::PHONE_COLUMNS, self::AGENT_COLUMNS, [
            'name',
            'customer_name',
            'full_name',
            'email',
            'email_id',
            'mail',
            'state',
            'city',
            'district',
            'language',
            'lang',
        ]);

        return array_filter(
            array_diff_key($data, array_flip($known)),
            fn ($v, $k) => $k !== '' && trim((string) $v) !== '',
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
