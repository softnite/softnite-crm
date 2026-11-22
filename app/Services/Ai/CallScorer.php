<?php

namespace App\Services\Ai;

use Anthropic\Client;
use App\Models\Setting;
use RuntimeException;

/**
 * Asks Claude to score a call transcript on the same 5 points a supervisor uses (config crm.quality_points),
 * each out of 20, and to write a 2-line summary. The answer is forced into a fixed JSON shape
 * (structured output), so it can be saved without guessing.
 *
 * Key: Settings → AI → Claude API key (stored encrypted). Model: config crm.ai.model.
 */
class CallScorer
{
    /** @return array{marks: array<string, int>, total: int, summary: string} */
    public function score(string $transcript, ?string $campaignScript = null): array
    {
        $key = Setting::secret('anthropic_api_key');
        if (! $key) {
            throw new RuntimeException('Claude API key is not saved in Settings.');
        }

        $points = config('crm.quality_points');
        $pointList = collect($points)->map(fn ($label, $key) => "- $key: $label")->implode("\n");

        $prompt =
            "You review telecalling calls for an Indian call center. The transcript may be in Hindi, English or another Indian language, often mixed.\n\n".
            "Score the agent on each point from 0 to 20 (20 = excellent):\n$pointList\n\n".
            "Then write a summary of at most 2 short sentences in simple English: what the customer wanted and how the call ended.\n".
            ($campaignScript ? "\nThe agent was asked to follow this script:\n<script>\n$campaignScript\n</script>\n" : '').
            "\n<transcript>\n$transcript\n</transcript>";

        $properties = collect($points)
            ->mapWithKeys(fn ($label, $key) => [$key => ['type' => 'integer', 'description' => "$label, 0 to 20"]])
            ->all();

        $client = new Client(apiKey: $key);
        $message = $client->messages->create(
            model: config('crm.ai.model'),
            maxTokens: 2000,
            messages: [['role' => 'user', 'content' => $prompt]],
            outputConfig: [
                'effort' => 'low', // a short, simple judgement: low effort keeps it fast and cheap
                'format' => [
                    'type' => 'json_schema',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'marks' => [
                                'type' => 'object',
                                'properties' => $properties,
                                'required' => array_keys($points),
                                'additionalProperties' => false,
                            ],
                            'summary' => ['type' => 'string'],
                        ],
                        'required' => ['marks', 'summary'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('The AI declined to review this call.');
        }

        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }
        if (! is_array($json) || ! isset($json['marks'])) {
            throw new RuntimeException('The AI answer could not be read.');
        }

        $marks = collect(array_keys($points))
            ->mapWithKeys(fn ($k) => [$k => max(0, min(20, (int) ($json['marks'][$k] ?? 0)))])
            ->all();

        return ['marks' => $marks, 'total' => array_sum($marks), 'summary' => (string) $json['summary']];
    }
}
