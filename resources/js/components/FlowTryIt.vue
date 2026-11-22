<script setup lang="ts">
/** "Try it": a phone on the screen that plays the saved call flow. Press keys like a caller; it shows who would ring. */
import { Phone, PhoneOff, Volume2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { speak, stopSpeaking } from '@/lib/callFlow';
import type { FlowMessage } from '@/lib/callFlow';
import { useT } from '@/lib/i18n';

type Step = {
    step: 'menu' | 'connect' | 'closed' | 'none';
    say?: FlowMessage[];
    keys?: { key: string; label: string }[];
    wrong_key?: boolean;
    then?: string;
    department?: string | null;
    ring?: string;
    ring_seconds?: number;
    no_answer?: string;
    fallback?: { name: string } | null;
    language?: string | null;
    agents?: { id: number; name: string; phones: string[] }[];
};
const props = defineProps<{ flowId: number }>();
const { t } = useT();

const keys = ref('');
const step = ref<Step | null>(null);
const problem = ref('');
const call = ref(0); // counts calls, so an old call's speech stops when a new one starts
const ringText = computed(
    () =>
        ({ in_order: t('One by one'), rotate: t('Take turns'), all: t('All phones together') })[
            step.value?.ring ?? ''
        ] ?? '',
);
const noAnswerText = computed(() => {
    const other = step.value?.fallback?.name;

    return step.value?.no_answer === 'voicemail'
        ? t('Voicemail')
        : other
          ? t('Department :name', { name: other })
          : t('Make a call-back for an agent');
});

async function ask() {
    const mine = ++call.value;
    stopSpeaking();
    problem.value = '';
    try {
        const res = await fetch(`/admin/call-flows/${props.flowId}/try?keys=${keys.value}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            throw new Error();
        }
        step.value = await res.json();
        await speak(step.value?.say ?? [], () => mine === call.value);
    } catch {
        problem.value = t('Could not start. Save the flow and try again.');
    }
}

function start() {
    keys.value = '';
    void ask();
}

function press(key: string) {
    if (step.value?.step === 'menu') {
        keys.value += key;
        void ask();
    }
}

function hangUp() {
    call.value++;
    stopSpeaking();
    step.value = null;
    keys.value = '';
}
onBeforeUnmount(hangUp);
</script>

<template>
    <div class="card p-5">
        <p class="font-medium text-ink">{{ t('Try it') }}</p>
        <p class="text-xs text-muted">{{ t('Plays the saved flow on this computer. No real call is made.') }}</p>
        <button v-if="!step" type="button" class="mt-3 btn-primary w-full" @click="start">
            <Phone class="size-4" /> {{ t('Call') }}
        </button>
        <p v-if="problem" class="mt-2 text-sm text-brand">{{ problem }}</p>

        <div v-if="step" class="mt-3 space-y-3">
            <p v-if="step.wrong_key" class="pill-amber">{{ t('Wrong key — the menu plays again.') }}</p>
            <div v-if="step.say?.length" class="space-y-1 rounded-xl bg-wash p-3 text-sm">
                <p v-for="(message, i) in step.say" :key="i" class="flex gap-2">
                    <Volume2 class="mt-0.5 size-4 shrink-0 text-brand" /> {{ message.text || t('Recorded message') }}
                </p>
            </div>
            <div v-if="step.step === 'menu'" class="grid grid-cols-3 gap-2">
                <button
                    v-for="key in ['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0']"
                    :key="key"
                    type="button"
                    class="rounded-xl border py-2 text-center"
                    :class="key ? 'hover:border-brand' : 'invisible'"
                    @click="press(key)"
                >
                    <span class="text-lg text-ink">{{ key }}</span
                    ><span class="block truncate px-1 text-[10px] text-muted">{{
                        step.keys?.find((k) => k.key === key)?.label ?? '&nbsp;'
                    }}</span>
                </button>
            </div>
            <div v-else-if="step.step === 'connect'" class="space-y-2 text-sm">
                <p class="font-medium text-ink">
                    {{ step.department ? t('Department :name', { name: step.department }) : t('Agents') }}
                </p>
                <p class="text-xs text-muted">
                    {{ ringText }} · {{ t(':count seconds each', { count: step.ring_seconds ?? 20 }) }}
                </p>
                <p v-for="(a, i) in step.agents" :key="a.id" class="flex justify-between rounded-lg border px-3 py-2">
                    <span>{{ i + 1 }}. {{ a.name }}</span
                    ><span class="text-xs text-muted tabular-nums">{{ a.phones.join(', ') }}</span>
                </p>
                <p v-if="!step.agents?.length" class="rounded-lg bg-brand-soft p-2 text-brand">
                    {{ t('No agent can take this call now.') }}
                </p>
                <p class="text-xs text-muted">{{ t('If nobody answers') }}: {{ noAnswerText }}</p>
            </div>
            <p v-else-if="step.step === 'closed'" class="pill-amber">
                {{ step.then === 'voicemail' ? t('Closed now → voicemail') : t('Closed now → call-back') }}
            </p>
            <p v-else class="rounded-lg bg-brand-soft p-2 text-sm text-brand">
                {{ t('Nothing is set up: add keys, or choose a department.') }}
            </p>
            <button type="button" class="btn-light w-full" @click="hangUp">
                <PhoneOff class="size-4" /> {{ t('Hang up') }}
            </button>
        </div>
    </div>
</template>
