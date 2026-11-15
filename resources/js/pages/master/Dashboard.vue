<script setup lang="ts">
/** Master Admin home: counts only — Admins, agents, calls and minutes this month. No leads or recordings. */
import { Head, Link } from '@inertiajs/vue3';
import { Building2, Clock, Headphones, PhoneCall } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { date, number, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

defineProps<{
    admins: { id: string; company_name: string; package: string | null; status: string; expiry_date: string | null; agents: number; leads: number; calls_month: number; minutes_month: number }[];
    totals: { admins: number; active: number; agents: number; calls_month: number; minutes_month: number };
}>();
</script>

<template>
    <Head :title="t('Master dashboard')" />
    <PageHeader :title="t('Softnite CRM')" :subtitle="t('All Admins at a glance. Leads and recordings stay private to each Admin.')">
        <Link href="/master/admins" class="btn-primary">{{ t('Add Admin') }}</Link>
    </PageHeader>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard :label="t('Admins')" :value="totals.admins" :hint="t(':count active', { count: totals.active })" :icon="Building2" />
        <StatCard :label="t('Active agents')" :value="number(totals.agents)" :icon="Headphones" tone="blue" />
        <StatCard :label="t('Calls this month')" :value="number(totals.calls_month)" :icon="PhoneCall" tone="green" />
        <StatCard :label="t('Minutes this month')" :value="number(totals.minutes_month)" :icon="Clock" tone="amber" />
    </div>

    <div class="card mt-6 overflow-hidden">
        <div class="border-b px-5 py-4"><h2 class="text-lg">{{ t('Usage by Admin') }}</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr><th>{{ t('Admin') }}</th><th>{{ t('Package') }}</th><th>{{ t('Valid till') }}</th><th class="text-right">{{ t('Agents') }}</th><th class="text-right">{{ t('Leads') }}</th><th class="text-right">{{ t('Calls (month)') }}</th><th class="text-right">{{ t('Minutes') }}</th><th>{{ t('Status') }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="a in admins" :key="a.id">
                        <td><p class="font-medium text-ink">{{ a.company_name }}</p><p class="text-xs text-muted">{{ a.id }}</p></td>
                        <td>{{ a.package ?? '—' }}</td>
                        <td>{{ date(a.expiry_date) }}</td>
                        <td class="text-right tabular-nums">{{ a.agents }}</td>
                        <td class="text-right tabular-nums">{{ number(a.leads) }}</td>
                        <td class="text-right tabular-nums">{{ number(a.calls_month) }}</td>
                        <td class="text-right tabular-nums">{{ number(a.minutes_month) }}</td>
                        <td><span :class="statusPill(a.status)">{{ a.status }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
