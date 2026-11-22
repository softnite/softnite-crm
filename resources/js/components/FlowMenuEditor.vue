<script setup lang="ts">
/**
 * One menu of a call flow: what is said, and what each key does. A key opens another menu (this same component
 * again) or sends the call to a department.
 */
import { CornerDownRight, Plus, Trash2 } from '@lucide/vue';
import FlowAudio from '@/components/FlowAudio.vue';
import { allKeys, emptyMenu, newOption, suggestWords } from '@/lib/callFlow';
import type { FlowMenu, FlowOption } from '@/lib/callFlow';
import { useT } from '@/lib/i18n';
import type { Language } from '@/types';

const props = defineProps<{
    menu: FlowMenu;
    depth: number;
    maxDepth: number;
    language: string; // the language the caller chose before this menu
    departments: { id: number; name: string; users_count: number }[];
    campaigns: { id: number; name: string }[];
    languages: Language[];
}>();
const { t } = useT();

function addKey(code = '') {
    const language = props.languages.find((l) => l.code === code) ?? null;
    props.menu.options.push(newOption(props.menu, language));
}

function addLanguage(e: Event) {
    const select = e.target as HTMLSelectElement;
    if (select.value) {
        addKey(select.value);
        select.value = '';
    }
}

function setAction(option: FlowOption, action: FlowOption['action']) {
    option.action = action;
    option.menu = action === 'menu' ? (option.menu ?? emptyMenu()) : null;
    if (action === 'menu') {
        option.group_id = null;
    }
}

const unusedLanguages = () => props.languages.filter((l) => !props.menu.options.some((o) => o.language === l.code));
</script>

<template>
    <div class="space-y-3">
        <div v-if="depth > 1">
            <input
                v-model="menu.say"
                class="input py-2"
                :placeholder="t('What the caller hears first in this menu (optional)')"
                maxlength="1000"
            />
            <FlowAudio v-model="menu.audio" class="mt-1" />
        </div>

        <div
            v-for="(option, i) in menu.options"
            :key="i"
            class="rounded-2xl border p-3"
            :class="depth > 1 ? 'bg-white' : 'bg-gray-50/60'"
        >
            <div class="flex items-start gap-2">
                <label class="shrink-0 text-[11px] text-muted"
                    >{{ t('Key')
                    }}<select v-model="option.key" class="block input w-16 px-2 py-2 text-center text-lg text-ink">
                        <option v-for="key in allKeys" :key="key" :value="key">{{ key }}</option>
                    </select></label
                >
                <div class="grid flex-1 gap-2 sm:grid-cols-2">
                    <label class="text-[11px] text-muted"
                        >{{ t('Name')
                        }}<input
                            v-model="option.label"
                            class="input py-2 text-sm text-ink"
                            maxlength="40"
                            required
                            @change="suggestWords(option, language)"
                            :placeholder="t('e.g. Hindi, Sales')"
                    /></label>
                    <label class="text-[11px] text-muted"
                        >{{ t('Language after this key')
                        }}<select v-model="option.language" class="input py-2 text-sm text-ink">
                            <option :value="null">{{ t('No change') }}</option>
                            <option v-for="l in languages" :key="l.code" :value="l.code">
                                {{ l.name }} · {{ l.english }}
                            </option>
                        </select></label
                    >
                    <div class="sm:col-span-2">
                        <label class="text-[11px] text-muted"
                            >{{ t('What the caller hears for this key')
                            }}<input v-model="option.say" class="input py-2 text-sm text-ink" maxlength="1000"
                        /></label>
                        <FlowAudio v-model="option.audio" class="mt-1" />
                    </div>
                    <label class="text-[11px] text-muted"
                        >{{ t('This key') }}
                        <select
                            :value="option.action"
                            class="input py-2 text-sm text-ink"
                            @change="
                                setAction(option, ($event.target as HTMLSelectElement).value as FlowOption['action'])
                            "
                        >
                            <option value="department">{{ t('sends the call to a department') }}</option>
                            <option v-if="depth < maxDepth" value="menu">{{ t('opens another menu') }}</option>
                        </select>
                    </label>
                    <label v-if="option.action === 'department'" class="text-[11px] text-muted"
                        >{{ t('Department') }}
                        <select v-model="option.group_id" class="input py-2 text-sm text-ink" required>
                            <option :value="null" disabled>{{ t('Choose…') }}</option>
                            <option v-for="d in departments" :key="d.id" :value="d.id">
                                {{ d.name }} ({{ t(':count agents', { count: d.users_count }) }})
                            </option>
                        </select>
                    </label>
                    <label v-if="option.action === 'department' && campaigns.length" class="text-[11px] text-muted"
                        >{{ t('Put new callers into campaign') }}
                        <select v-model="option.campaign_id" class="input py-2 text-sm text-ink">
                            <option :value="null">{{ t('No campaign') }}</option>
                            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </label>
                </div>
                <button
                    type="button"
                    class="btn-ghost p-2"
                    :aria-label="t('Remove')"
                    @click="menu.options.splice(i, 1)"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>

            <div v-if="option.action === 'menu' && option.menu" class="mt-3 border-l-2 border-brand/30 pl-3">
                <p class="mb-2 flex items-center gap-1 text-xs font-medium text-brand">
                    <CornerDownRight class="size-4" /> {{ t('Menu after key :key', { key: option.key }) }}
                    {{ option.label }}
                </p>
                <FlowMenuEditor
                    :menu="option.menu"
                    :depth="depth + 1"
                    :max-depth="maxDepth"
                    :language="option.language ?? language"
                    :departments="departments"
                    :campaigns="campaigns"
                    :languages="languages"
                />
            </div>
        </div>

        <div v-if="menu.options.length < 10" class="flex flex-wrap gap-2">
            <select class="input w-auto py-2 text-sm" :aria-label="t('Add a language key')" @change="addLanguage">
                <option value="">+ {{ t('Add a language key') }}</option>
                <option v-for="l in unusedLanguages()" :key="l.code" :value="l.code">
                    {{ l.name }} · {{ l.english }}
                </option>
            </select>
            <button type="button" class="btn-light btn-sm" @click="addKey()">
                <Plus class="size-4" /> {{ t('Add key') }}
            </button>
        </div>
    </div>
</template>
