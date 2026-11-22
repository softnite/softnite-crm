<script setup lang="ts">
/**
 * Partner → Outgoing / Incoming leads: per agent and campaign each status with its percentage; a click on a number
 * shows the leads behind it, with the recording and the score.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { FileSpreadsheet, Star } from '@lucide/vue';
import { reactive, ref } from 'vue';
import ListenIn from '@/components/ListenIn.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import ScoreCall from '@/components/ScoreCall.vue';
import type { ScorableCall } from '@/components/ScoreCall.vue';
import { dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type SummaryRow = {
    agent_id: number;
    agent: string;
    agent_code: string | null;
    campaign_id: number | null;
    campaign: string;
    group: string;
    total: number;
    statuses: Record<string, { count: number; percent: number }>;
};
type LeadRow = {
    id: number;
    name: string;
    phone: string;
    status: string;
    agent: string | null;
    campaign: string | null;
    state: string | null;
    address: string | null;
    product: string | null;
    updated_at: string;
    call: (ScorableCall & { total: number | null }) | null;
};
type Filters = { agent_id?: string; campaign_id?: string; status?: string; from?: string; to?: string };
const props = defineProps<{
    direction: 'out' | 'in';
    summary: SummaryRow[];
    statuses: string[];
    outcomes: Record<string, string>;
    campaigns: { id: number; name: string }[];
    agents: { id: number; name: string }[];
    filters: Filters;
    leads: Paginated<LeadRow> | null;
    qualityPoints: Record<string, string>;
}>();
const { t } = useT();

const url = `/partner/reports/leads/${props.direction}`;
const filter = reactive<Filters>({ agent_id: '', campaign_id: '', status: '', from: '', to: '', ...props.filters });
const used = (more: Filters = {}) =>
    Object.fromEntries(Object.entries({ ...filter, ...more }).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get(url, used({ status: '' }), { preserveState: true, replace: true });
const exportUrl = () => `${url}/export?${new URLSearchParams(used({ status: '' }))}`;
const scoring = ref<LeadRow | null>(null);

function open(row: SummaryRow, status: string) {
    router.get(
        url,
        used({ agent_id: String(row.agent_id), campaign_id: row.campaign_id ? String(row.campaign_id) : '', status }),
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="direction === 'out' ? t('Outgoing leads') : t('Incoming leads')" />
    <PageHeader
        :title="direction === 'out' ? t('Outgoing leads') : t('Incoming leads')"
        :subtitle="t('Press a number to see its leads.')"
    >
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
    </PageHeader>

    <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
        <select v-model="filter.agent_id" class="input" @change="apply">
            <option value="">{{ t('All agents') }}</option>
            <option v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
        </select>
        <select v-model="filter.campaign_id" class="input" @change="apply">
            <option value="">{{ t('All campaigns') }}</option>
            <option v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
        </select>
        <input v-model="filter.from" type="date" class="input" :aria-label="t('From')" @change="apply" />
        <input v-model="filter.to" type="date" class="input" :aria-label="t('To')" @change="apply" />
    </form>

    <div class="mb-6 overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Group / campaign') }}</th>
                        <th class="text-right">{{ t('Leads') }}</th>
                        <th v-for="status in statuses" :key="status" class="text-right">
                            {{ t(outcomes[status] ?? status) }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in summary" :key="`${row.agent_id}-${row.campaign_id}`">
                        <td>
                            <p class="font-medium text-ink">{{ row.agent }}</p>
                            <p class="text-xs text-muted">{{ row.agent_code }}</p>
                        </td>
                        <td>
                            <p>{{ row.campaign }}</p>
                            <p class="text-xs text-muted">{{ row.group }}</p>
                        </td>
                        <td class="text-right tabular-nums">{{ number(row.total) }}</td>
                        <td v-for="status in statuses" :key="status" class="text-right tabular-nums">
                            <button class="text-brand hover:underline" @click="open(row, status)">
                                {{ row.statuses[status].count }}
                            </button>
                            <p class="text-xs text-muted">{{ row.statuses[status].percent }}%</p>
                        </td>
                    </tr>
                    <tr v-if="!summary.length">
                        <td :colspan="statuses.length + 3" class="py-10 text-center text-muted">
                            {{ t('Nothing here.') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div v-if="leads" class="overflow-hidden card">
        <div class="flex items-center justify-between border-b px-5 py-4">
            <h2 class="text-lg">{{ t(outcomes[filters.status ?? ''] ?? '') }}</h2>
            <Link :href="url" class="text-sm text-brand">{{ t('Close list') }}</Link>
        </div>
        <ul class="divide-y">
            <li v-for="lead in leads.data" :key="lead.id" class="flex flex-wrap items-center gap-3 px-5 py-3">
                <div class="min-w-48 flex-1">
                    <p class="font-medium text-ink">
                        {{ lead.name }} <span class="text-sm text-muted tabular-nums">{{ lead.phone }}</span>
                    </p>
                    <p class="text-xs text-muted">
                        {{ [lead.agent, lead.campaign, lead.state].filter(Boolean).join(' · ') }} ·
                        {{ dateTime(lead.updated_at) }}
                    </p>
                    <p v-if="lead.product || lead.address" class="text-sm">
                        {{ [lead.product, lead.address].filter(Boolean).join(' · ') }}
                    </p>
                </div>
                <ListenIn
                    v-if="lead.call?.has_recording"
                    :call-id="lead.call.id"
                    :recording-url="`/partner/calls/${lead.call.id}/recording`"
                />
                <button v-if="lead.call" class="btn-ghost btn-sm" @click="scoring = lead">
                    <Star class="size-4" :class="lead.call.total !== null && 'fill-warn text-warn'" />
                    {{ lead.call.total ?? t('Score') }}
                </button>
            </li>
        </ul>
        <Pagination :page="leads" />
    </div>

    <ScoreCall
        :call="scoring?.call ?? null"
        base="/partner/calls"
        :title="t('Score call — :agent', { agent: scoring?.agent ?? '' })"
        :names="qualityPoints"
        @close="scoring = null"
    />
</template>
