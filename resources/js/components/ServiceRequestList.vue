<script setup lang="ts">
/** Service requests with filters, details and the history of remarks. The slot adds the Admin's answer buttons. */
import { router } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import { reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated, ServiceRequest, ServiceRequestType } from '@/types';

type Filters = { search?: string; status?: string; type?: string; from?: string; to?: string };
const props = defineProps<{
    tickets: Paginated<ServiceRequest>;
    types: Record<string, ServiceRequestType>;
    statuses: Record<string, string>;
    filters: Filters;
    base: string;
    showPartner?: boolean;
}>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', status: '', type: '', from: '', to: '', ...props.filters });
const used = () => Object.fromEntries(Object.entries(filter).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get(props.base, used(), { preserveState: true, replace: true });
defineExpose({ exportUrl: () => `${props.base}/export?${new URLSearchParams(used())}` });

const pills: Record<string, string> = {
    open: 'pill-blue',
    resolved: 'pill-green',
    approved: 'pill-green',
    deactivated: 'pill-amber',
    cancelled: 'pill-grey',
    rejected: 'pill-red',
};
</script>

<template>
    <form class="mb-4 grid gap-2 sm:grid-cols-3 lg:grid-cols-5" @submit.prevent="apply">
        <input v-model="filter.search" class="input" :placeholder="t('Ticket ID or request')" @change="apply" />
        <select v-model="filter.type" class="input" @change="apply">
            <option value="">{{ t('All requests') }}</option>
            <option v-for="(type, key) in types" :key="key" :value="key">{{ t(type.name) }}</option>
        </select>
        <select v-model="filter.status" class="input" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
        </select>
        <input v-model="filter.from" type="date" class="input" :aria-label="t('From')" @change="apply" />
        <input v-model="filter.to" type="date" class="input" :aria-label="t('To')" @change="apply" />
    </form>

    <div class="overflow-hidden card">
        <EmptyState v-if="!tickets.data.length" :title="t('No requests here')" :icon="LifeBuoy" />
        <ul v-else class="divide-y">
            <li v-for="ticket in tickets.data" :key="ticket.id" class="px-5 py-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-ink">{{ ticket.no }}</span>
                    <span>{{ t(ticket.subject) }}</span>
                    <span v-if="showPartner" class="pill-grey">{{ ticket.partner }}</span>
                    <span class="ml-auto" :class="pills[ticket.status]">
                        {{ t(statuses[ticket.status] ?? ticket.status) }}
                    </span>
                </div>
                <p v-if="ticket.details.services" class="mt-1 text-sm">
                    <span v-for="s in ticket.details.services" :key="s.id" class="mr-2 pill-blue">
                        {{ s.name }} · {{ t('Grade') }} {{ s.grade }} · ₹{{ number(s.price) }}
                    </span>
                </p>
                <p v-if="ticket.details.agent" class="mt-1 text-sm">
                    {{ t('Agent') }}: {{ ticket.details.agent.name }} ({{ ticket.details.agent.code }})
                </p>
                <p v-if="ticket.details.number" class="mt-1 text-sm">{{ t('Number') }}: {{ ticket.details.number }}</p>
                <ol class="mt-2 space-y-1 border-l-2 pl-3 text-sm">
                    <li v-for="(h, i) in ticket.history" :key="i">
                        <span class="text-xs text-muted">{{ dateTime(h.at) }} · {{ h.by ?? '—' }}</span>
                        <span v-if="h.status" class="ml-2" :class="pills[h.status]">
                            {{ t(statuses[h.status] ?? h.status) }}
                        </span>
                        <p class="whitespace-pre-line">{{ h.text }}</p>
                    </li>
                </ol>
                <slot :ticket="ticket" />
            </li>
        </ul>
        <Pagination :page="tickets" />
    </div>
</template>
