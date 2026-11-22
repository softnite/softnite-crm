<script setup lang="ts">
/** Admin: everything that happened in one call — each agent, when, how long they talked and held, and every transfer. */
import { ArrowRightLeft, PhoneCall, PhoneMissed } from '@lucide/vue';
import { ref, watch } from 'vue';
import Modal from '@/components/Modal.vue';
import { dateTime, duration } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Step = {
    id: number;
    agent: string;
    number: string | null;
    how: string;
    from: string | null;
    note: string | null;
    started_at: string | null;
    answered_at: string | null;
    ended_at: string | null;
    on_hold: boolean;
    hold_seconds: number;
    talk_seconds: number;
};
type Call = {
    customer: string;
    phone: string;
    dni: string | null;
    direction: string;
    department: string | null;
    started_at: string | null;
    ended_at: string | null;
    total_seconds: number;
    steps: Step[];
};
const props = defineProps<{ callId: number | null }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useT();

const call = ref<Call | null>(null);
const problem = ref('');
watch(
    () => props.callId,
    async (id) => {
        call.value = null;
        problem.value = '';
        if (!id) {
            return;
        }
        try {
            const res = await fetch(`/admin/calls/${id}/steps`, { headers: { Accept: 'application/json' } });
            if (!res.ok) {
                throw new Error();
            }
            call.value = await res.json();
        } catch {
            problem.value = t('That did not work. Try again.');
        }
    },
);
const time = (iso: string | null) =>
    iso ? new Date(iso).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—';
</script>

<template>
    <Modal :open="callId !== null" :title="t('Call details')" @close="emit('close')">
        <p v-if="problem" class="text-sm text-brand">{{ problem }}</p>
        <div v-if="call" class="space-y-4 text-sm">
            <div class="rounded-2xl bg-wash/60 p-4">
                <p class="font-medium text-ink">
                    {{ call.customer }} <span class="text-muted tabular-nums">{{ call.phone }}</span>
                </p>
                <p class="text-muted">
                    {{
                        [call.direction === 'in' ? t('Incoming') : t('Outgoing'), call.dni, call.department]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                </p>
                <p class="text-muted">
                    {{ dateTime(call.started_at) }} ·
                    {{ t('whole call :time', { time: duration(call.total_seconds) }) }}
                </p>
            </div>
            <ol class="space-y-3">
                <li v-for="(s, i) in call.steps" :key="s.id" class="rounded-2xl border p-4">
                    <p v-if="s.how === 'transfer'" class="mb-2 flex items-center gap-1 text-xs text-brand">
                        <ArrowRightLeft class="size-4" />
                        {{ s.from ? t('Transferred by :name', { name: s.from }) : t('Transferred by the operator') }} ·
                        {{ time(s.started_at) }}
                    </p>
                    <p class="flex items-center gap-2 font-medium text-ink">
                        <component
                            :is="s.answered_at ? PhoneCall : PhoneMissed"
                            class="size-4"
                            :class="s.answered_at ? 'text-ok' : 'text-brand'"
                        />
                        {{ i + 1 }}. {{ s.agent }} <span class="text-xs text-muted tabular-nums">{{ s.number }}</span>
                    </p>
                    <p v-if="s.note" class="mt-1 text-muted">“{{ s.note }}”</p>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                        <div class="flex justify-between">
                            <dt class="text-muted">{{ t('Call came') }}</dt>
                            <dd>{{ time(s.started_at) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted">{{ t('Picked up') }}</dt>
                            <dd>{{ s.answered_at ? time(s.answered_at) : t('Not answered') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted">{{ t('Ended') }}</dt>
                            <dd>{{ s.ended_at ? time(s.ended_at) : t('Going on') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted">{{ t('On hold') }}</dt>
                            <dd>{{ s.on_hold ? t('now') : duration(s.hold_seconds) }}</dd>
                        </div>
                        <div class="col-span-2 flex justify-between border-t pt-1 font-medium text-ink">
                            <dt>{{ t('Talked') }}</dt>
                            <dd>{{ s.ended_at ? duration(s.talk_seconds) : t('Going on') }}</dd>
                        </div>
                    </dl>
                </li>
            </ol>
            <p v-if="!call.steps.length" class="text-muted">{{ t('No agent picked up this call.') }}</p>
        </div>
    </Modal>
</template>
