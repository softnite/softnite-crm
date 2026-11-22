<script setup lang="ts">
/** Master Admin home: counts only — Admins, agents, calls and minutes this month. No leads or recordings. */
import { Head, Link } from '@inertiajs/vue3';
import { Building2, Clock, Headphones, PhoneCall, PhoneIncoming, PhoneOutgoing } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { date, number, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

defineProps<{
    admins: {
        id: string;
        company_name: string;
        package: string | null;
        status: string;
        expiry_date: string | null;
        agents: number;
        leads: number;
        calls_month: number;
        minutes_month: number;
    }[];
    numbers: {
        all: number;
        assigned: number;
        free: number;
        list: {
            number: string;
            direction: 'in' | 'out';
            is_active: boolean;
            admin: string | null;
            partner: string | null;
            assigned_at: string | null;
        }[];
    };
    totals: { admins: number; active: number; agents: number; calls_month: number; minutes_month: number };
}>();
</script>

<template>
    <Head :title="t('Master dashboard')" />
    <PageHeader
        :title="t('Softnite CRM')"
        :subtitle="t('All Admins at a glance. Leads and recordings stay private to each Admin.')"
    >
        <Link href="/master/admins" class="btn-primary">{{ t('Add Admin') }}</Link>
    </PageHeader>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
            :label="t('Admins')"
            :value="totals.admins"
            :hint="t(':count active', { count: totals.active })"
            :icon="Building2"
        />
        <StatCard :label="t('Active agents')" :value="number(totals.agents)" :icon="Headphones" tone="blue" />
        <StatCard :label="t('Calls this month')" :value="number(totals.calls_month)" :icon="PhoneCall" tone="green" />
        <StatCard :label="t('Minutes this month')" :value="number(totals.minutes_month)" :icon="Clock" tone="amber" />
    </div>

    <div class="mt-6 overflow-hidden card">
        <div class="border-b px-5 py-4">
            <h2 class="text-lg">{{ t('Usage by Admin') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Admin') }}</th>
                        <th>{{ t('Package') }}</th>
                        <th>{{ t('Valid till') }}</th>
                        <th class="text-right">{{ t('Agents') }}</th>
                        <th class="text-right">{{ t('Leads') }}</th>
                        <th class="text-right">{{ t('Calls (month)') }}</th>
                        <th class="text-right">{{ t('Minutes') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in admins" :key="a.id">
                        <td>
                            <p class="font-medium text-ink">{{ a.company_name }}</p>
                            <p class="text-xs text-muted">{{ a.id }}</p>
                        </td>
                        <td>{{ a.package ?? '—' }}</td>
                        <td>{{ date(a.expiry_date) }}</td>
                        <td class="text-right tabular-nums">{{ a.agents }}</td>
                        <td class="text-right tabular-nums">{{ number(a.leads) }}</td>
                        <td class="text-right tabular-nums">{{ number(a.calls_month) }}</td>
                        <td class="text-right tabular-nums">{{ number(a.minutes_month) }}</td>
                        <td>
                            <span :class="statusPill(a.status)">{{ a.status }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Which number is with which Admin -->
    <div class="mt-6 overflow-hidden card">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
            <h2 class="text-lg">{{ t('Mobile numbers') }}</h2>
            <p class="text-sm text-muted">
                {{
                    t(':all in all · :assigned given · :free free', {
                        all: numbers.all,
                        assigned: numbers.assigned,
                        free: numbers.free,
                    })
                }}
                <Link href="/master/numbers" class="ml-2 text-brand">{{ t('All numbers') }} →</Link>
            </p>
        </div>
        <div class="max-h-96 overflow-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Number') }}</th>
                        <th>{{ t('Given to') }}</th>
                        <th>{{ t('Partner') }}</th>
                        <th>{{ t('Date') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="n in numbers.list" :key="n.number">
                        <td class="tabular-nums">
                            <span class="flex items-center gap-2 font-medium text-ink"
                                ><component
                                    :is="n.direction === 'in' ? PhoneIncoming : PhoneOutgoing"
                                    class="size-4 text-muted"
                                />
                                {{ n.number }}</span
                            >
                        </td>
                        <td>{{ n.admin }}</td>
                        <td>{{ n.partner ?? '—' }}</td>
                        <td>{{ date(n.assigned_at) }}</td>
                        <td>
                            <span :class="n.is_active ? 'pill-green' : 'pill-grey'">{{
                                n.is_active ? t('Active') : t('Off')
                            }}</span>
                        </td>
                    </tr>
                    <tr v-if="!numbers.list.length">
                        <td colspan="5" class="py-8 text-center text-muted">
                            {{ t('No number is given to an Admin yet.') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
