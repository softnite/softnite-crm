<script setup lang="ts">
/** Incoming and outgoing call summary side by side, with each agent's numbers. */
import { Head } from '@inertiajs/vue3';
import DateRange from '@/components/DateRange.vue';
import PageHeader from '@/components/PageHeader.vue';
import { duration, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Summary = {
    total: number;
    answered: number;
    missed: number;
    missed_pct: number;
    talk_seconds: number;
    avg_talk_seconds: number;
    called_back: number;
    by_status: Record<string, number>;
    per_agent: { agent: string; calls: number; answered: number; missed: number; talk_seconds: number }[];
};
defineProps<{ incoming: Summary; outgoing: Summary; filters: { from: string; to: string } }>();
</script>

<template>
    <Head :title="t('Call summary')" />
    <PageHeader :title="t('Call summary')" :subtitle="t('Incoming and outgoing calls in the chosen dates.')">
        <DateRange url="/admin/reports/calls" :from="filters.from" :to="filters.to" />
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-2">
        <div
            v-for="[title, s] in [
                ['Incoming', incoming],
                ['Outgoing', outgoing],
            ] as const"
            :key="title"
            class="overflow-hidden card"
        >
            <div class="flex items-center justify-between border-b px-5 py-4">
                <h2 class="text-lg">{{ t(title) }}</h2>
                <span class="pill-red">{{ t(':pct% missed', { pct: s.missed_pct }) }}</span>
            </div>
            <div class="grid grid-cols-3 divide-x border-b text-center">
                <div class="p-4">
                    <p class="text-2xl font-medium text-ink tabular-nums">{{ number(s.total) }}</p>
                    <p class="text-xs text-muted">{{ t('Calls') }}</p>
                </div>
                <div class="p-4">
                    <p class="text-2xl font-medium text-ok tabular-nums">{{ number(s.answered) }}</p>
                    <p class="text-xs text-muted">{{ t('Answered') }}</p>
                </div>
                <div class="p-4">
                    <p class="text-2xl font-medium text-brand tabular-nums">{{ number(s.missed) }}</p>
                    <p class="text-xs text-muted">{{ t('Missed · :count called back', { count: s.called_back }) }}</p>
                </div>
            </div>
            <div class="flex justify-between px-5 py-3 text-sm">
                <span class="text-muted">{{ t('Talk time') }}</span
                ><span class="text-ink"
                    >{{ duration(s.talk_seconds) }} · {{ t('avg') }} {{ duration(s.avg_talk_seconds) }}</span
                >
            </div>
            <div class="flex flex-wrap gap-1.5 px-5 pb-4">
                <span v-for="(n, status) in s.by_status" :key="status" class="pill-grey">{{ status }}: {{ n }}</span>
            </div>
            <table class="table border-t">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th class="text-right">{{ t('Calls') }}</th>
                        <th class="text-right">{{ t('Answered') }}</th>
                        <th class="text-right">{{ t('Missed') }}</th>
                        <th class="text-right">{{ t('Talk') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in s.per_agent" :key="a.agent">
                        <td class="text-ink">{{ a.agent }}</td>
                        <td class="text-right tabular-nums">{{ a.calls }}</td>
                        <td class="text-right tabular-nums">{{ a.answered }}</td>
                        <td class="text-right tabular-nums">{{ a.missed }}</td>
                        <td class="text-right tabular-nums">{{ duration(a.talk_seconds) }}</td>
                    </tr>
                    <tr v-if="!s.per_agent.length">
                        <td colspan="5" class="py-8 text-center text-muted">{{ t('No calls.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
