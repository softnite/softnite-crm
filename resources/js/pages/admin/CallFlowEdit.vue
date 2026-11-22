<script setup lang="ts">
/** One call flow: its numbers, the welcome, the menu of keys, working hours — and "Try it" beside it. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Clock, ListTree, PhoneIncoming, Trash2, Volume2 } from '@lucide/vue';
import { computed, reactive } from 'vue';
import Field from '@/components/Field.vue';
import FlowAudio from '@/components/FlowAudio.vue';
import FlowMenuEditor from '@/components/FlowMenuEditor.vue';
import FlowTryIt from '@/components/FlowTryIt.vue';
import PageHeader from '@/components/PageHeader.vue';
import { emptyMenu } from '@/lib/callFlow';
import type { FlowMenu } from '@/lib/callFlow';
import { useT } from '@/lib/i18n';
import type { Language } from '@/types';

type Hours = Record<string, [string, string] | null>;
type Flow = {
    id: number;
    name: string;
    welcome_text: string | null;
    welcome_language: string;
    welcome_audio: string | null;
    menu: FlowMenu | null;
    group_id: number | null;
    hours: Hours | null;
    closed_text: string | null;
    closed_audio: string | null;
    closed_action: string;
    is_active: boolean;
    number_ids: number[];
};
const props = defineProps<{
    flow: Flow;
    numbers: { id: number; number: string; label: string | null; used_by: string | null }[];
    departments: { id: number; name: string; users_count: number }[];
    campaigns: { id: number; name: string }[];
    languages: Language[];
    audioBase: string;
    maxDepth: number;
}>();
const { t } = useT();

const days: [string, string][] = [
    ['mon', 'Monday'],
    ['tue', 'Tuesday'],
    ['wed', 'Wednesday'],
    ['thu', 'Thursday'],
    ['fri', 'Friday'],
    ['sat', 'Saturday'],
    ['sun', 'Sunday'],
];
const usualHours = (): Hours =>
    Object.fromEntries(days.map(([day]) => [day, day === 'sun' ? null : (['10:00', '18:30'] as [string, string])]));
const copy = <T>(value: T): T => JSON.parse(JSON.stringify(value));

// The menu is kept beside the form (a tree is too deep for the form's field types) and sent with it.
const { menu: savedMenu, ...fields } = copy(props.flow);
const form = useForm({ ...fields, welcome_text: fields.welcome_text ?? '', closed_text: fields.closed_text ?? '' });
const menu = reactive<FlowMenu>(savedMenu ?? emptyMenu());
const errors = computed(() => form.errors as Record<string, string>);
const changed = computed(() => form.isDirty || JSON.stringify(menu) !== JSON.stringify(props.flow.menu ?? emptyMenu()));

function setDay(day: string, on: boolean) {
    form.hours = { ...(form.hours as Hours), [day]: on ? ['10:00', '18:30'] : null };
}

function save() {
    form.transform((data) => ({ ...data, menu: copy(menu) as never })).put(`/admin/call-flows/${props.flow.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
            Object.assign(menu, copy(props.flow.menu) ?? emptyMenu());
        },
    });
}

function remove() {
    if (window.confirm(t('Delete call flow ":name"?', { name: props.flow.name }))) {
        router.delete(`/admin/call-flows/${props.flow.id}`);
    }
}
</script>

<template>
    <Head :title="flow.name" />
    <PageHeader :title="flow.name" :subtitle="t('Incoming call flow')">
        <Link href="/admin/call-flows" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Incoming calls') }}</Link>
        <button class="btn-ghost text-brand" @click="remove"><Trash2 class="size-4" /> {{ t('Delete') }}</button>
    </PageHeader>

    <p v-if="!departments.length" class="mb-4 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn">
        {{ t('Make a department with agents first — keys send calls to a department.') }}
        <Link href="/admin/groups" class="font-medium underline">{{ t('Departments') }}</Link>
    </p>

    <div class="grid gap-5 xl:grid-cols-[1fr_20rem]">
        <form class="space-y-5" @submit.prevent="save">
            <section class="space-y-3 card p-5">
                <p class="flex items-center gap-2 font-medium text-ink">
                    <PhoneIncoming class="size-4 text-brand" /> 1. {{ t('Name and incoming numbers') }}
                </p>
                <div class="grid gap-3 sm:grid-cols-[1fr_auto]">
                    <Field :label="t('Name')" :error="form.errors.name"
                        ><input v-model="form.name" class="input" required maxlength="80"
                    /></Field>
                    <label class="flex items-center gap-2 self-end pb-3 text-sm"
                        ><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" />
                        {{ t('Active') }}</label
                    >
                </div>
                <div class="flex flex-wrap gap-2">
                    <label
                        v-for="n in numbers"
                        :key="n.id"
                        class="cursor-pointer rounded-xl border px-3 py-2 text-sm"
                        :class="form.number_ids.includes(n.id) && 'border-brand bg-brand-soft text-brand'"
                    >
                        <input v-model="form.number_ids" type="checkbox" :value="n.id" class="hidden" />
                        <b class="tabular-nums">{{ n.number }}</b> <span class="text-xs">{{ n.label }}</span>
                        <span
                            v-if="n.used_by && !form.number_ids.includes(n.id)"
                            class="block text-[11px] text-muted"
                            >{{ t('now in: :name', { name: n.used_by }) }}</span
                        >
                    </label>
                </div>
                <p v-if="!numbers.length" class="text-sm text-muted">
                    {{ t('Softnite has not given you an incoming number yet.') }}
                </p>
            </section>

            <section class="space-y-3 card p-5">
                <p class="flex items-center gap-2 font-medium text-ink">
                    <Volume2 class="size-4 text-brand" /> 2. {{ t('Welcome message') }}
                </p>
                <textarea
                    v-model="form.welcome_text"
                    rows="2"
                    class="input"
                    maxlength="1000"
                    :placeholder="t('e.g. Welcome to our company.')"
                />
                <p class="text-xs text-muted">
                    {{ t('Type the message, or upload an audio file: the file plays instead of the text.') }}
                </p>
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-xs text-muted"
                        >{{ t('Spoken in') }}
                        <select v-model="form.welcome_language" class="input w-auto py-1.5 text-sm">
                            <option v-for="l in languages" :key="l.code" :value="l.code">{{ l.name }}</option>
                        </select></label
                    >
                    <FlowAudio v-model="form.welcome_audio" />
                </div>
            </section>

            <section class="space-y-3 card p-5">
                <p class="flex items-center gap-2 font-medium text-ink">
                    <ListTree class="size-4 text-brand" /> 3. {{ t('Languages and keys') }}
                </p>
                <p class="text-xs text-muted">
                    {{
                        t(
                            'Example: key 1 English, key 2 Hindi. Each key rings a department (agents who speak that language first), or opens another menu like Sales / Support.',
                        )
                    }}
                </p>
                <FlowMenuEditor
                    :menu="menu"
                    :depth="1"
                    :max-depth="maxDepth"
                    :language="form.welcome_language"
                    :departments="departments"
                    :campaigns="campaigns"
                    :languages="languages"
                />
                <p v-if="errors.menu" class="text-sm text-brand">{{ errors.menu }}</p>
                <Field
                    :label="
                        menu.options.length ? t('If the caller presses no key, ring') : t('No keys: the call rings')
                    "
                >
                    <select v-model="form.group_id" class="input">
                        <option :value="null">—</option>
                        <option v-for="d in departments" :key="d.id" :value="d.id">
                            {{ d.name }} ({{ t(':count agents', { count: d.users_count }) }})
                        </option>
                    </select>
                </Field>
            </section>

            <section class="space-y-3 card p-5">
                <p class="flex items-center gap-2 font-medium text-ink">
                    <Clock class="size-4 text-brand" /> 4. {{ t('Working hours') }}
                </p>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        type="checkbox"
                        class="size-4 accent-brand"
                        :checked="!form.hours"
                        @change="form.hours = form.hours ? null : usualHours()"
                    />
                    {{ t('Always open (24 hours)') }}</label
                >
                <template v-if="form.hours">
                    <div v-for="[day, name] in days" :key="day" class="flex items-center gap-3 text-sm">
                        <label class="flex w-32 items-center gap-2"
                            ><input
                                type="checkbox"
                                class="size-4 accent-brand"
                                :checked="!!form.hours[day]"
                                @change="setDay(day, ($event.target as HTMLInputElement).checked)"
                            />
                            {{ t(name) }}</label
                        >
                        <template v-if="form.hours[day]"
                            ><input v-model="form.hours[day]![0]" type="time" class="input w-auto py-1.5" required /> –
                            <input v-model="form.hours[day]![1]" type="time" class="input w-auto py-1.5" required
                        /></template>
                        <span v-else class="text-muted">{{ t('Closed') }}</span>
                    </div>
                    <Field :label="t('Message when closed')">
                        <textarea
                            v-model="form.closed_text"
                            rows="2"
                            class="input"
                            maxlength="1000"
                            :placeholder="t('e.g. We are closed now. We will call you back.')"
                        />
                    </Field>
                    <FlowAudio v-model="form.closed_audio" />
                    <Field :label="t('Then')"
                        ><select v-model="form.closed_action" class="input">
                            <option value="callback">{{ t('Make a call-back for an agent') }}</option>
                            <option value="voicemail">{{ t('Voicemail') }}</option>
                        </select></Field
                    >
                </template>
                <p
                    v-for="(message, key) in errors"
                    v-show="String(key).startsWith('hours') || String(key).startsWith('number_ids')"
                    :key="key"
                    class="text-sm text-brand"
                >
                    {{ message }}
                </p>
            </section>

            <div
                class="sticky bottom-0 flex items-center justify-end gap-3 rounded-2xl border bg-white/90 p-3 backdrop-blur"
            >
                <span v-if="changed" class="text-xs text-muted">{{ t('Not saved yet') }}</span>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save call flow') }}</button>
            </div>
        </form>

        <div class="xl:sticky xl:top-6 xl:h-fit"><FlowTryIt :flow-id="flow.id" /></div>
    </div>
</template>
