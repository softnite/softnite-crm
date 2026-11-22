<?php

namespace App\Http\Requests;

use App\Models\CallFlow;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\VirtualNumber;
use App\Support\Languages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Checks a call flow before it is saved; the menu tree is checked level by level and only known fields are kept. */
class CallFlowRequest extends FormRequest
{
    public static function audioFolder(): string
    {
        return 'call-flows/'.tenant('id');
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
            'welcome_text' => ['nullable', 'string', 'max:1000'],
            'welcome_language' => ['required', Rule::in(Languages::codes())],
            'welcome_audio' => ['nullable', 'string', 'max:150'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'hours' => ['nullable', 'array:'.implode(',', CallFlow::DAYS)],
            'closed_text' => ['nullable', 'string', 'max:1000'],
            'closed_audio' => ['nullable', 'string', 'max:150'],
            'closed_action' => ['required', Rule::in(['callback', 'voicemail'])],
            'menu' => ['nullable', 'array'],
            'number_ids' => ['present', 'array'],
            'number_ids.*' => [Rule::in(VirtualNumber::held()->where('direction', 'in')->pluck('id'))],
        ];
        foreach (CallFlow::DAYS as $day) {
            $rules["hours.$day"] = ['nullable', 'array', 'size:2'];
            $rules["hours.$day.*"] = ['required', 'date_format:H:i'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['number_ids.*.in' => __('Choose only numbers Softnite gave you.')];
    }

    /** The checked fields, ready to save. */
    public function flowData(): array
    {
        $data = $this->safe()->except('number_ids');
        $data['menu'] = $this->menu($this->input('menu'));
        $data['welcome_audio'] = self::ownAudio($data['welcome_audio'] ?? null);
        $data['closed_audio'] = self::ownAudio($data['closed_audio'] ?? null);

        return $data;
    }

    private function menu(?array $menu, int $depth = 1): ?array
    {
        if (empty($menu['options'])) {
            return null;
        }
        if ($depth > CallFlow::MAX_DEPTH) {
            $this->refuse(__('A menu can be :count levels deep.', ['count' => CallFlow::MAX_DEPTH]));
        }
        $options = [];
        foreach ($menu['options'] as $option) {
            $clean = $this->option($option, $depth);
            if (isset($options[$clean['key']])) {
                $this->refuse(__('Each key of a menu must be a different digit.'));
            }
            $options[$clean['key']] = $clean;
        }

        return [
            'say' => $this->text($menu['say'] ?? null),
            'audio' => self::ownAudio($menu['audio'] ?? null),
            'options' => array_values($options),
        ];
    }

    /** One key: it opens another menu, or sends the call to a department. */
    private function option(array $option, int $depth): array
    {
        $key = (string) ($option['key'] ?? '');
        $label = mb_substr(trim((string) ($option['label'] ?? '')), 0, 40);
        if (! preg_match('/^[0-9]$/', $key)) {
            $this->refuse(__('Each key of a menu must be a different digit.'));
        }
        if ($label === '') {
            $this->refuse(__('Give key :key a name.', ['key' => $key]));
        }
        $inner = ($option['action'] ?? '') === 'menu' ? $this->menu($option['menu'] ?? null, $depth + 1) : null;
        $groupId = $inner ? null : Group::whereKey((int) ($option['group_id'] ?? 0))->value('id');
        if (! $inner && ! $groupId) {
            $this->refuse(__('Choose where key :key ":label" sends the call.', ['key' => $key, 'label' => $label]));
        }
        $language = $option['language'] ?? null;

        return [
            'key' => $key,
            'label' => $label,
            'language' => in_array($language, Languages::codes(), true) ? $language : null,
            'say' => $this->text($option['say'] ?? null),
            'audio' => self::ownAudio($option['audio'] ?? null),
            'action' => $inner ? 'menu' : 'department',
            'group_id' => $groupId,
            'campaign_id' => Campaign::whereKey((int) ($option['campaign_id'] ?? 0))->value('id'),
            'menu' => $inner,
        ];
    }

    private function text(mixed $text): string
    {
        return is_string($text) ? mb_substr(trim($text), 0, 1000) : '';
    }

    /** Only a file this Admin uploaded. */
    public static function ownAudio(mixed $path): ?string
    {
        return is_string($path) &&
            preg_match('#^'.preg_quote(self::audioFolder(), '#').'/[A-Za-z0-9]+\.[a-z0-9]{2,4}$#', $path)
            ? $path
            : null;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['menu' => $message]);
    }
}
