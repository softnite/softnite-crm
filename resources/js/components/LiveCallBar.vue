<script setup lang="ts">
/**
 * The agent's bar during a live call: who it is, how long, Hold / Resume and Transfer to another agent.
 * The call itself is on the phone line; the buttons ask the operator (App\Services\Calls\CallControl).
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRightLeft, Pause, PhoneCall, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Modal from '@/components/Modal.vue';
import { duration } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { AgentLead } from '@/types';

export type LiveCall = {
    id: number;
    lead: AgentLead | null;
    direction: string;
    answered_at: string | null;
    on_hold: boolean;
    from: string | null;
    note: string | null;
    can_control: boolean;
};
type OtherAgent = { id: number; name: string; languages: string[]; departments: string[]; on_call: boolean };
const props = defineProps<{ call: LiveCall }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useT();

const busy = ref(false);
const problem = ref('');
const transferOpen = ref(false);
const agents = ref<OtherAgent[]>([]);
const note = ref('');
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 1000)));
onBeforeUnmount(() => clearInterval(clock));

const seconds = computed(() =>
    props.call.answered_at
        ? Math.max(0, Math.floor((now.value - new Date(props.call.answered_at).getTime()) / 1000))
        : 0,
);

async function send(action: string, body: Record<string, unknown> = {}): Promise<boolean> {
    busy.value = true;
    problem.value = '';
    try {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const res = await fetch(`/agent/live/${props.call.id}/${action}`, {
            method: 'POST',
            body: JSON.stringify(body),
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
        });
        if (!res.ok) {
            problem.value = (await res.json().catch(() => null))?.message ?? t('That did not work. Try again.');
        }

        return res.ok;
    } catch {
        problem.value = t('No internet. Try again.');

        return false;
    } finally {
        busy.value = false;
        emit('changed');
    }
}

async function openTransfer() {
    note.value = '';
    problem.value = '';
    const res = await fetch('/agent/live/agents', { headers: { Accept: 'application/json' } });
    agents.value = res.ok ? await res.json() : [];
    transferOpen.value = true;
}

async function transfer(agent: OtherAgent) {
    if (await send('transfer', { agent_id: agent.id, note: note.value || null })) {
        transferOpen.value = false;
    }
}
</script>

<template>
    <div class="fixed inset-x-0 bottom-16 z-20 px-3" style="padding-bottom: env(safe-area-inset-bottom)">
        <div class="mx-auto max-w-xl rounded-2xl bg-ink p-3 text-white shadow-lg">
            <div class="flex items-center gap-3">
                <span
                    class="grid size-10 shrink-0 place-items-center rounded-full"
                    :class="call.on_hold ? 'bg-warn' : 'bg-ok'"
                    ><PhoneCall class="size-5"
                /></span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">
                        {{ call.lead?.name ?? t('New caller') }}
                        <span class="text-sm text-white/70 tabular-nums">{{ call.lead?.phone }}</span>
                    </p>
                    <p class="truncate text-xs text-white/70">
                        <span v-if="call.on_hold">{{ t('On hold') }} · </span
                        ><span class="tabular-nums">{{
                            call.answered_at ? duration(seconds) : t('Pick up the call on your phone.')
                        }}</span
                        ><span v-if="call.from"> · {{ t('from :name', { name: call.from }) }}</span>
                    </p>
                    <p v-if="call.note" class="text-xs text-white/90">“{{ call.note }}”</p>
                </div>
                <Link
                    v-if="call.lead"
                    :href="`/agent/leads/${call.lead.id}`"
                    class="shrink-0 rounded-full bg-white/15 px-3 py-1.5 text-sm"
                    >{{ t('Open lead') }}</Link
                >
            </div>
            <div v-if="call.answered_at" class="mt-2 grid grid-cols-2 gap-2">
                <button
                    class="flex items-center justify-center gap-2 rounded-xl bg-white/15 py-2 text-sm disabled:opacity-40"
                    :disabled="busy || !call.can_control"
                    @click="send(call.on_hold ? 'resume' : 'hold')"
                >
                    <component :is="call.on_hold ? Play : Pause" class="size-4" />
                    {{ call.on_hold ? t('Resume') : t('Hold') }}
                </button>
                <button
                    class="flex items-center justify-center gap-2 rounded-xl bg-white/15 py-2 text-sm disabled:opacity-40"
                    :disabled="busy || !call.can_control"
                    @click="openTransfer"
                >
                    <ArrowRightLeft class="size-4" /> {{ t('Transfer') }}
                </button>
            </div>
            <p v-if="call.answered_at && !call.can_control" class="mt-2 text-xs text-white/70">
                {{ t('Hold and transfer are not connected to your operator yet. Please tell your Admin.') }}
            </p>
            <p v-if="problem && !transferOpen" class="mt-2 text-xs text-warn">{{ problem }}</p>
        </div>

        <Modal :open="transferOpen" :title="t('Transfer the call to')" @close="transferOpen = false">
            <p class="mb-2 text-sm text-muted">
                {{ t('The customer hears the hold music until the other agent picks up.') }}
            </p>
            <input
                v-model="note"
                class="mb-3 input"
                maxlength="255"
                :placeholder="t('Tell the next agent (optional)')"
            />
            <button
                v-for="a in agents"
                :key="a.id"
                class="mb-2 flex w-full items-center justify-between gap-3 rounded-xl border px-4 py-3 text-left disabled:opacity-50"
                :disabled="busy || a.on_call"
                @click="transfer(a)"
            >
                <span
                    ><b class="font-medium text-ink">{{ a.name }}</b
                    ><br /><span class="text-xs text-muted">{{
                        [...a.departments, a.languages.join(', ')].filter(Boolean).join(' · ')
                    }}</span></span
                >
                <span :class="a.on_call ? 'pill-amber' : 'pill-green'">{{
                    a.on_call ? t('On a call') : t('Available')
                }}</span>
            </button>
            <p v-if="!agents.length" class="py-6 text-center text-sm text-muted">
                {{ t('No other agent is available now.') }}
            </p>
            <p v-if="problem" class="text-sm text-brand">{{ problem }}</p>
        </Modal>
    </div>
</template>
