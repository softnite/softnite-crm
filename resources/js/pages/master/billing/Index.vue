<script setup lang="ts">
/** Master Admin → Billing: totals of the year, every bill with search and filters, Excel export. */
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, Eye, FileSpreadsheet, Plus, Settings } from '@lucide/vue';
import { reactive } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { billPill, billStatus } from '@/lib/bills';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    no: string;
    date: string;
    due_date: string | null;
    what: string;
    total: number;
    shown_status: string;
    method: string | null;
    reference: string | null;
    admin: string;
    tenant_id: string;
    zoho: string | null;
};
type Filters = { search?: string; status?: string; tenant?: string; from?: string; to?: string };
const props = defineProps<{
    bills: Paginated<Row>;
    summary: { year: string; billed: number; collected: number; outstanding: number; overdue: number };
    admins: { id: string; company_name: string }[];
    filters: Filters;
    razorpay: { configured: boolean; mode: string | null };
}>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', status: '', tenant: '', from: '', to: '', ...props.filters });
const used = () => Object.fromEntries(Object.entries(filter).filter(([, value]) => value)) as Record<string, string>;
const apply = () => router.get('/master/billing', used(), { preserveState: true, preserveScroll: true, replace: true });
const exportUrl = () => `/master/billing/export?${new URLSearchParams(used())}`;
</script>

<template>
    <Head :title="t('Billing')" />
    <PageHeader
        :title="t('Billing')"
        :subtitle="t('Softnite\'s bills to Admins. A paid renewal renews the Admin by itself.')"
    >
        <Link href="/master/billing/settings" class="btn-light"><Settings class="size-4" /> {{ t('Settings') }}</Link>
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
        <Link href="/master/billing/create" class="btn-primary"><Plus class="size-4" /> {{ t('New bill') }}</Link>
    </PageHeader>

    <p
        v-if="!razorpay.configured"
        class="mb-4 flex items-center gap-2 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn"
    >
        <CircleAlert class="size-4 shrink-0" />
        <span
            >{{ t('Razorpay is not connected: bills work, but without a payment link.') }}
            <Link href="/master/billing/settings" class="font-medium underline">{{ t('Add the keys') }}</Link></span
        >
    </p>

    <div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="card p-4">
            <p class="text-xs text-muted">{{ t('Billed :year', { year: summary.year }) }}</p>
            <p class="mt-1 text-xl font-medium text-ink">₹{{ number(summary.billed) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-muted">{{ t('Received :year', { year: summary.year }) }}</p>
            <p class="mt-1 text-xl font-medium text-ok">₹{{ number(summary.collected) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-muted">{{ t('Not paid yet') }}</p>
            <p class="mt-1 text-xl font-medium text-warn">₹{{ number(summary.outstanding) }}</p>
        </div>
        <div class="card p-4">
            <p class="text-xs text-muted">{{ t('Overdue bills') }}</p>
            <p class="mt-1 text-xl font-medium" :class="summary.overdue ? 'text-brand' : 'text-ink'">
                {{ summary.overdue }}
            </p>
        </div>
    </div>

    <div class="overflow-hidden card">
        <form class="grid gap-2 border-b p-3 sm:grid-cols-3 lg:grid-cols-5" @submit.prevent="apply">
            <input v-model="filter.search" class="input py-2" :placeholder="t('Bill no. or Admin')" @change="apply" />
            <select v-model="filter.tenant" class="input py-2" @change="apply">
                <option value="">{{ t('All Admins') }}</option>
                <option v-for="a in admins" :key="a.id" :value="a.id">{{ a.company_name }}</option>
            </select>
            <select v-model="filter.status" class="input py-2" @change="apply">
                <option value="">{{ t('All bills') }}</option>
                <option v-for="status in ['unpaid', 'overdue', 'paid', 'cancelled']" :key="status" :value="status">
                    {{ t(billStatus[status]) }}
                </option>
            </select>
            <input v-model="filter.from" type="date" class="input py-2" :aria-label="t('From')" @change="apply" />
            <input v-model="filter.to" type="date" class="input py-2" :aria-label="t('To')" @change="apply" />
        </form>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Bill') }}</th>
                        <th>{{ t('Admin') }}</th>
                        <th class="text-right">{{ t('Total') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="b in bills.data" :key="b.id">
                        <td>
                            <p class="font-medium whitespace-nowrap text-ink">{{ b.no }}</p>
                            <p class="text-xs text-muted">{{ date(b.date) }} · {{ b.what }}</p>
                        </td>
                        <td>
                            <p>{{ b.admin }}</p>
                            <p class="text-xs text-muted">{{ b.tenant_id }}</p>
                        </td>
                        <td class="text-right">
                            <p class="font-medium tabular-nums">₹{{ number(b.total) }}</p>
                            <p
                                v-if="b.due_date && ['unpaid', 'overdue'].includes(b.shown_status)"
                                class="text-xs whitespace-nowrap text-muted"
                            >
                                {{ t('due :date', { date: date(b.due_date) }) }}
                            </p>
                        </td>
                        <td>
                            <span :class="billPill[b.shown_status]">{{ t(billStatus[b.shown_status]) }}</span>
                            <p v-if="b.method" class="text-xs text-muted">{{ b.method }} {{ b.reference }}</p>
                            <p v-if="b.zoho" class="text-xs" :class="b.zoho === 'failed' ? 'text-brand' : 'text-muted'">
                                Zoho: {{ b.zoho }}
                            </p>
                        </td>
                        <td class="text-right">
                            <Link :href="`/master/billing/${b.id}`" class="btn-ghost btn-sm"
                                ><Eye class="size-4" /> {{ t('Open') }}</Link
                            >
                        </td>
                    </tr>
                    <tr v-if="!bills.data.length">
                        <td colspan="5" class="py-12 text-center text-muted">{{ t('No bills here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="bills" />
    </div>
</template>
