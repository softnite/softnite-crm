<script setup lang="ts">
/** Call log with recordings and the 5 × 20 quality score. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Bot, PhoneIncoming, PhoneMissed, PhoneOutgoing, Star } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CallSteps from '@/components/CallSteps.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import { dateTime, duration, number, statusPill } from '@/lib/format';
import type { CallRow, Paginated } from '@/types';
import { useT } from '@/lib/i18n';

const { t } = useT();

const props = defineProps<{
    calls: Paginated<CallRow>;
    summary: {
        total: number;
        answered: number;
        missed: number;
        missed_pct: number;
        talk_seconds: number;
        avg_talk_seconds: number;
        called_back: number;
    };
    filters: { from: string; to: string; direction: string | null; agent_id: number | null; missed: string | null };
    agents: { id: number; name: string }[];
    qualityPoints: Record<string, string>;
}>();

const filter = reactive({
    ...props.filters,
    direction: props.filters.direction ?? '',
    agent_id: props.filters.agent_id ?? '',
    missed: props.filters.missed ?? '',
});
const stepsOf = ref<number | null>(null);
const scoring = ref<CallRow | null>(null);
const score = useForm({ marks: {} as Record<string, number>, remarks: '' });
const total = computed(() => Object.values(score.marks).reduce((a, b) => a + (Number(b) || 0), 0));

function apply() {
    router.get('/admin/calls', Object.fromEntries(Object.entries(filter).filter(([, v]) => v !== '' && v !== null)), {
        preserveState: true,
        replace: true,
    });
}

function openScore(c: CallRow) {
    scoring.value = c;
    score.marks = Object.fromEntries(Object.keys(props.qualityPoints).map((k) => [k, c.marks?.[k] ?? 15]));
    score.remarks = c.remarks ?? '';
}

function saveScore() {
    score.post(`/admin/calls/${scoring.value?.id}/score`, {
        preserveScroll: true,
        onSuccess: () => (scoring.value = null),
    });
}
</script>

<template>
    <Head :title="t('Calls')" />
    <PageHeader :title="t('Calls')" :subtitle="t('Every call the operator reported, with its recording.')" />

    <div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
            :label="t('Calls')"
            :value="number(summary.total)"
            :hint="t(':count answered', { count: number(summary.answered) })"
        />
        <StatCard
            :label="t('Missed')"
            :value="`${summary.missed_pct}%`"
            :hint="
                t(':missed missed · :back called back', { missed: number(summary.missed), back: summary.called_back })
            "
            tone="amber"
        />
        <StatCard :label="t('Talk time')" :value="duration(summary.talk_seconds)" tone="green" />
        <StatCard :label="t('Average call')" :value="duration(summary.avg_talk_seconds)" tone="blue" />
    </div>

    <form class="mb-4 grid gap-3 card p-4 md:grid-cols-6" @submit.prevent="apply">
        <input v-model="filter.from" type="date" class="input" @change="apply" />
        <input v-model="filter.to" type="date" class="input" @change="apply" />
        <select v-model="filter.direction" class="input" @change="apply">
            <option value="">{{ t('In + out') }}</option>
            <option value="in">{{ t('Incoming') }}</option>
            <option value="out">{{ t('Outgoing') }}</option>
        </select>
        <select v-model="filter.agent_id" class="input" @change="apply">
            <option value="">{{ t('All agents') }}</option>
            <option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }}</option>
        </select>
        <select v-model="filter.missed" class="input" @change="apply">
            <option value="">{{ t('All calls') }}</option>
            <option value="1">{{ t('Missed only') }}</option>
        </select>
    </form>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th></th>
                        <th>{{ t('Customer') }}</th>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Number / IVR') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th class="text-right">{{ t('Talk') }}</th>
                        <th>{{ t('Recording') }}</th>
                        <th>{{ t('Quality') }}</th>
                        <th>{{ t('Time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in calls.data" :key="c.id">
                        <td>
                            <PhoneMissed v-if="c.is_missed" class="size-4 text-brand" />
                            <PhoneIncoming v-else-if="c.direction === 'in'" class="size-4 text-info" />
                            <PhoneOutgoing v-else class="size-4 text-ok" />
                        </td>
                        <td>
                            <p class="text-ink">{{ c.customer }}</p>
                            <p class="text-xs text-muted tabular-nums">{{ c.phone }}</p>
                        </td>
                        <td>
                            <button class="text-left hover:text-brand" @click="stepsOf = c.id">
                                {{ c.agent ?? '—' }}
                                <span v-if="c.transfers" class="pill-blue">{{
                                    t('transferred :count×', { count: c.transfers })
                                }}</span
                                ><br /><span class="text-xs text-brand">{{ t('Details') }}</span>
                            </button>
                        </td>
                        <td class="text-xs tabular-nums">
                            {{ c.dni ?? '—' }}<span v-if="c.dtmf" class="ml-1 pill-grey">key {{ c.dtmf }}</span>
                        </td>
                        <td>
                            <span :class="c.is_missed ? 'pill-red' : statusPill(c.status)">{{
                                c.is_missed ? t('Missed') : c.status
                            }}</span>
                        </td>
                        <td class="text-right tabular-nums">
                            {{ duration(c.talk_seconds) }}
                            <p v-if="c.charged" class="text-xs text-muted">₹{{ c.charged }}</p>
                        </td>
                        <td>
                            <audio
                                v-if="c.has_recording"
                                :src="`/admin/calls/${c.id}/recording`"
                                controls
                                preload="none"
                                class="h-8 w-44"
                            /><span v-else class="text-xs text-muted">—</span>
                        </td>
                        <td>
                            <button v-if="!c.is_missed" class="btn-ghost btn-sm" @click="openScore(c)">
                                <Star class="size-4" :class="c.quality !== null && 'fill-warn text-warn'" />
                                {{ c.quality ?? t('Score') }}
                            </button>
                            <p
                                v-if="c.ai_total != null"
                                class="mt-1 flex max-w-56 items-start gap-1 text-xs text-muted"
                                :title="c.ai_summary ?? ''"
                            >
                                <Bot class="size-3.5 shrink-0 text-brand" /><span
                                    ><b class="text-ink">{{ t('AI') }} {{ c.ai_total }}</b> · {{ c.ai_summary }}</span
                                >
                            </p>
                        </td>
                        <td class="text-xs whitespace-nowrap">{{ dateTime(c.started_at) }}</td>
                    </tr>
                    <tr v-if="!calls.data.length">
                        <td colspan="9" class="py-12 text-center text-muted">{{ t('No calls in these dates.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="calls" />
    </div>

    <CallSteps :call-id="stepsOf" @close="stepsOf = null" />

    <Modal :open="!!scoring" :title="t('Score call — :agent', { agent: scoring?.agent ?? '' })" @close="scoring = null">
        <form class="space-y-5" @submit.prevent="saveScore">
            <audio
                v-if="scoring?.has_recording"
                :src="`/admin/calls/${scoring?.id}/recording`"
                controls
                class="w-full"
            />
            <div v-for="(label, key) in qualityPoints" :key="key">
                <div class="mb-1 flex justify-between text-sm">
                    <span class="text-ink">{{ label }}</span
                    ><span class="font-medium text-brand tabular-nums">{{ score.marks[key] }} / 20</span>
                </div>
                <input v-model.number="score.marks[key]" type="range" min="0" max="20" class="w-full accent-brand" />
            </div>
            <textarea v-model="score.remarks" class="input" rows="2" :placeholder="t('Remarks for the agent')" />
            <div class="flex items-center justify-between">
                <p class="text-2xl font-medium text-ink">{{ total }} <span class="text-sm text-muted">/ 100</span></p>
                <button class="btn-primary" :disabled="score.processing">{{ t('Save score') }}</button>
            </div>
        </form>
    </Modal>
</template>
