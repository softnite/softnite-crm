<script setup lang="ts">
/** Partner home: notifications and the results of each of my campaigns. */
import { Head, Link } from '@inertiajs/vue3';
import { Bell, CalendarOff, Contact, LifeBuoy, Megaphone, Receipt } from '@lucide/vue';
import AlertList from '@/components/AlertList.vue';
import type { AlertRow } from '@/components/AlertList.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Campaign = {
    id: number;
    name: string;
    status: string;
    leads_count: number;
    open_count: number;
    qualified_count: number;
    not_interested_count: number;
};
defineProps<{
    campaigns: Campaign[];
    openTickets: number;
    unpaid: number;
    alerts: AlertRow[];
    pendingLeaves: number;
}>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Dashboard')" />
    <PageHeader :title="t('Your campaigns')" :subtitle="t('Live results of the calling we do for you.')">
        <Link href="/partner/tickets" class="btn-primary"
            ><LifeBuoy class="size-4" /> {{ t('Ask for something') }}</Link
        >
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard :label="t('Campaigns')" :value="campaigns.length" :icon="Megaphone" />
        <StatCard
            :label="t('Qualified leads')"
            :value="number(campaigns.reduce((s, c) => s + c.qualified_count, 0))"
            tone="green"
        />
        <StatCard :label="t('Open tickets')" :value="openTickets" :icon="LifeBuoy" tone="amber" />
        <StatCard :label="t('Amount due')" :value="`₹${number(Math.round(unpaid))}`" :icon="Receipt" tone="blue" />
    </div>

    <Link
        v-if="pendingLeaves"
        href="/partner/leaves"
        class="mb-5 flex items-center gap-3 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn"
    >
        <CalendarOff class="size-5" /> {{ t(':count leave requests are waiting for you', { count: pendingLeaves }) }}
    </Link>
    <section v-if="alerts.length" class="mb-6">
        <div class="mb-2 flex items-center justify-between">
            <h2 class="flex items-center gap-2 text-lg"><Bell class="size-5 text-brand" /> {{ t('Notifications') }}</h2>
            <Link href="/partner/alerts" class="text-sm text-brand">{{ t('All') }}</Link>
        </div>
        <AlertList :alerts="alerts.slice(0, 5)" />
    </section>

    <div v-if="!campaigns.length" class="card">
        <EmptyState
            :title="t('No campaigns yet')"
            :text="t('Open a ticket to start your first campaign.')"
            :icon="Megaphone"
        />
    </div>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="c in campaigns" :key="c.id" class="card p-5">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-lg">{{ c.name }}</h2>
                <span class="pill-grey">{{ c.status }}</span>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-center">
                <div class="rounded-xl bg-gray-50 py-2">
                    <p class="text-lg font-medium text-ink">{{ number(c.leads_count) }}</p>
                    <p class="text-[11px] text-muted">{{ t('Leads') }}</p>
                </div>
                <div class="rounded-xl bg-gray-50 py-2">
                    <p class="text-lg font-medium text-ink">{{ number(c.open_count) }}</p>
                    <p class="text-[11px] text-muted">{{ t('Still calling') }}</p>
                </div>
                <div class="rounded-xl bg-ok-soft py-2">
                    <p class="text-lg font-medium text-ok">{{ number(c.qualified_count) }}</p>
                    <p class="text-[11px] text-ok">{{ t('Qualified') }}</p>
                </div>
                <div class="rounded-xl bg-brand-soft py-2">
                    <p class="text-lg font-medium text-brand">{{ number(c.not_interested_count) }}</p>
                    <p class="text-[11px] text-brand">{{ t('Not interested') }}</p>
                </div>
            </div>
            <Link :href="`/partner/leads?campaign_id=${c.id}`" class="mt-4 btn-light w-full btn-sm">
                <Contact class="size-4" /> {{ t('Leads') }}
            </Link>
        </div>
    </div>
</template>
