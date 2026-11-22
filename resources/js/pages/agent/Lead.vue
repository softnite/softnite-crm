<script setup lang="ts">
/**
 * One lead on the agent's phone:
 *   masked number + Call Now (off until the operator gives click-to-call)
 *   the campaign script and Q&A in the agent's language
 *   what happened: Qualified / Reschedule (date & time) / Not interested / Feedback / Not connected / Not answered
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ChevronDown, MessageCircleQuestion, Phone, ScrollText } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import { useT } from '@/lib/i18n';
import { dateTime, statusLabel, statusPill } from '@/lib/format';
import type { AgentLead } from '@/types';

const props = defineProps<{
    lead: AgentLead;
    script: { language: string; text: string; qa: { q: string; a: string }[] } | null;
    history: { type: string; outcome: string | null; note: string | null; user: string | null; at: string }[];
    outcomes: Record<string, string>;
    states: string[];
    canCall: boolean;
}>();

const { t } = useT();
const openQa = ref<number | null>(null);
const form = useForm({
    outcome: '',
    note: '',
    reschedule_at: '',
    name: props.lead.name,
    phone_2: '',
    state: props.states.includes(props.lead.state ?? '') ? props.lead.state : '',
    address: props.lead.address ?? '',
    product: props.lead.product ?? '',
});
/** Results that need a remark. */
const needsNote = computed(() => ['reschedule', 'not_interested', 'feedback'].includes(form.outcome));

const quick = [
    { label: '+1 h', minutes: 60 },
    { label: t('Evening'), at: 18 },
    { label: t('Tomorrow 11'), tomorrow: 11 },
];

function setTime(q: { minutes?: number; at?: number; tomorrow?: number }) {
    const d = new Date();
    if (q.minutes) d.setMinutes(d.getMinutes() + q.minutes);
    if (q.at) d.setHours(q.at, 0, 0, 0);
    if (q.tomorrow) {
        d.setDate(d.getDate() + 1);
        d.setHours(q.tomorrow, 0, 0, 0);
    }
    const pad = (n: number) => String(n).padStart(2, '0');
    form.reschedule_at = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

const scriptText = () => (props.script?.text ?? '').replaceAll('[name]', props.lead.name);

function callNow() {
    router.post(`/agent/leads/${props.lead.id}/call`, {}, { preserveScroll: true });
}

function save() {
    form.post(`/agent/leads/${props.lead.id}/outcome`);
}

const outcomeStyle: Record<string, string> = {
    qualified: 'peer-checked:border-ok peer-checked:bg-ok-soft peer-checked:text-ok',
    reschedule: 'peer-checked:border-warn peer-checked:bg-warn-soft peer-checked:text-warn',
    not_interested: 'peer-checked:border-brand peer-checked:bg-brand-soft peer-checked:text-brand',
};
</script>

<template>
    <Head :title="lead.name" />
    <Link href="/agent" class="mb-3 inline-flex items-center gap-1 text-sm text-muted"
        ><ArrowLeft class="size-4" /> {{ t('My leads') }}</Link
    >

    <!-- Who -->
    <div class="card p-5">
        <div class="flex items-start gap-4">
            <span
                class="grid size-14 shrink-0 place-items-center rounded-full bg-brand text-xl font-medium text-white"
                >{{ lead.name.charAt(0) }}</span
            >
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-xl">{{ lead.name }}</h1>
                <p class="text-lg text-ink tabular-nums">{{ lead.phone }}</p>
                <p class="text-sm text-muted">{{ [lead.city, lead.state].filter(Boolean).join(', ') }}</p>
                <div class="mt-2 flex flex-wrap gap-1">
                    <span :class="statusPill(lead.status)">{{ t(statusLabel(lead.status)) }}</span>
                    <span v-if="lead.campaign" class="pill-blue">{{ lead.campaign }}</span>
                    <span class="pill-grey">{{ t('Attempt') }} {{ lead.attempts + 1 }}</span>
                </div>
            </div>
        </div>
        <button class="mt-5 btn-primary w-full py-3.5 text-base" :disabled="!canCall" @click="callNow">
            <Phone class="size-5" /> {{ t('Call now') }}
        </button>
        <p v-if="!canCall" class="mt-2 text-center text-xs text-muted">
            {{
                t(
                    'Calling from the app starts when the operator switches it on. Until then, incoming calls ring on your phone.',
                )
            }}
        </p>
        <dl
            v-if="lead.extra && Object.keys(lead.extra).length"
            class="mt-4 grid grid-cols-2 gap-2 border-t pt-4 text-xs"
        >
            <template v-for="(v, k) in lead.extra" :key="k"
                ><dt class="text-muted">{{ statusLabel(String(k)) }}</dt>
                <dd class="text-right text-ink">{{ v }}</dd></template
            >
        </dl>
    </div>

    <!-- Script -->
    <div v-if="script" class="mt-4 card p-5">
        <h2 class="mb-2 flex items-center gap-2 text-base">
            <ScrollText class="size-4 text-brand" /> {{ t('What to say') }}
            <span class="pill-grey uppercase">{{ script.language }}</span>
        </h2>
        <p class="leading-relaxed whitespace-pre-line text-ink">{{ scriptText() }}</p>
        <div v-if="script.qa.length" class="mt-4 space-y-2 border-t pt-4">
            <p class="flex items-center gap-2 text-sm font-medium text-ink">
                <MessageCircleQuestion class="size-4 text-brand" /> {{ t('If the customer asks') }}
            </p>
            <div v-for="(item, i) in script.qa" :key="i" class="rounded-xl border">
                <button
                    class="flex w-full items-center justify-between gap-2 px-3 py-2.5 text-left text-sm text-ink"
                    @click="openQa = openQa === i ? null : i"
                >
                    {{ item.q }}
                    <ChevronDown class="size-4 shrink-0 transition" :class="openQa === i && 'rotate-180'" />
                </button>
                <p v-if="openQa === i" class="border-t px-3 py-2.5 text-sm">{{ item.a }}</p>
            </div>
        </div>
    </div>

    <!-- Outcome -->
    <form class="mt-4 card p-5" @submit.prevent="save">
        <h2 class="mb-3 text-base">{{ t('What happened?') }}</h2>
        <div class="grid grid-cols-2 gap-2">
            <label v-for="(label, key) in outcomes" :key="key" class="cursor-pointer">
                <input v-model="form.outcome" type="radio" :value="key" class="peer hidden" />
                <span
                    class="block rounded-xl border px-3 py-3 text-center text-sm transition peer-checked:font-medium"
                    :class="
                        outcomeStyle[key] ?? 'peer-checked:border-ink peer-checked:bg-gray-50 peer-checked:text-ink'
                    "
                >
                    {{ t(label) }}
                </span>
            </label>
        </div>
        <p v-if="form.errors.outcome" class="mt-1 text-xs text-brand">{{ form.errors.outcome }}</p>

        <div v-if="form.outcome === 'reschedule'" class="mt-4">
            <label class="label">{{ t('Call back at') }}</label>
            <div class="mb-2 flex gap-2">
                <button v-for="q in quick" :key="q.label" type="button" class="btn-light btn-sm" @click="setTime(q)">
                    {{ q.label }}
                </button>
            </div>
            <input v-model="form.reschedule_at" type="datetime-local" class="input" required />
            <p v-if="form.errors.reschedule_at" class="mt-1 text-xs text-brand">{{ form.errors.reschedule_at }}</p>
        </div>

        <div v-if="form.outcome === 'qualified'" class="mt-4 space-y-3">
            <Field :label="t('Customer name')" :error="form.errors.name">
                <input v-model="form.name" class="input" required maxlength="120" />
            </Field>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <p>
                    <span class="block text-muted">{{ t('Phone 1') }}</span> {{ lead.phone }}
                </p>
                <p class="truncate">
                    <span class="block text-muted">{{ t('Email') }}</span> {{ lead.email ?? '—' }}
                </p>
            </div>
            <Field :label="t('Phone 2')" :error="form.errors.phone_2">
                <input
                    v-model="form.phone_2"
                    class="input"
                    inputmode="numeric"
                    maxlength="10"
                    :placeholder="lead.phone_2 ?? ''"
                />
            </Field>
            <Field :label="t('State')" :error="form.errors.state">
                <select v-model="form.state" class="input" required>
                    <option value="" disabled>{{ t('Choose…') }}</option>
                    <option v-for="state in states" :key="state" :value="state">{{ state }}</option>
                </select>
            </Field>
            <Field :label="t('Address')" :error="form.errors.address">
                <textarea v-model="form.address" class="input" rows="2" maxlength="500" />
            </Field>
            <Field :label="t('Product details')" :error="form.errors.product">
                <textarea v-model="form.product" class="input" rows="2" maxlength="500" required />
            </Field>
        </div>

        <textarea
            v-model="form.note"
            class="mt-4 input"
            rows="3"
            :required="needsNote"
            :placeholder="t('Note (what the customer said)')"
        />
        <p v-if="form.errors.note" class="mt-1 text-xs text-brand">{{ form.errors.note }}</p>
        <button class="mt-4 btn-primary w-full py-3" :disabled="!form.outcome || form.processing">
            {{ t('Save') }}
        </button>
    </form>

    <!-- History -->
    <div v-if="history.length" class="mt-4 mb-4">
        <h2 class="mb-2 px-1 text-sm text-muted">{{ t('History') }}</h2>
        <div class="divide-y card">
            <div v-for="(h, i) in history" :key="i" class="px-4 py-3 text-sm">
                <p class="text-ink">
                    {{ t(statusLabel(h.outcome ?? h.type)) }}
                    <span class="text-xs text-muted">· {{ dateTime(h.at) }}</span>
                </p>
                <p v-if="h.note" class="text-muted">{{ h.note }}</p>
            </div>
        </div>
    </div>
</template>
