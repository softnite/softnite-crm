<script setup lang="ts">
/** Agent quality: average score out of 100 and per point out of 20, from scored calls. */
import { Head, Link } from '@inertiajs/vue3';
import { Star } from '@lucide/vue';
import DateRange from '@/components/DateRange.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();

defineProps<{
    rows: { agent: string; scored_calls: number; average: number; points: Record<string, number> }[];
    points: Record<string, string>;
    filters: { from: string; to: string };
}>();

const tone = (v: number, max: number) => (v / max >= 0.8 ? 'text-ok' : v / max >= 0.6 ? 'text-warn' : 'text-brand');
</script>

<template>
    <Head :title="t('Quality')" />
    <PageHeader :title="t('Agent quality')" :subtitle="t('5 points × 20 marks. Score calls from the Calls screen.')">
        <DateRange url="/admin/reports/quality" :from="filters.from" :to="filters.to" />
    </PageHeader>

    <div class="overflow-hidden card">
        <EmptyState
            v-if="!rows.length"
            :title="t('No scored calls yet')"
            :text="t('Open Calls, listen to a recording and press Score.')"
            :icon="Star"
        >
            <Link href="/admin/calls" class="btn-primary">{{ t('Go to calls') }}</Link>
        </EmptyState>
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th class="text-right">{{ t('Scored calls') }}</th>
                        <th class="text-right">{{ t('Average / 100') }}</th>
                        <th v-for="(label, key) in points" :key="key" class="text-right">{{ label }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.agent">
                        <td class="font-medium text-ink">{{ r.agent }}</td>
                        <td class="text-right tabular-nums">{{ r.scored_calls }}</td>
                        <td class="text-right text-lg font-medium tabular-nums" :class="tone(r.average, 100)">
                            {{ r.average }}
                        </td>
                        <td
                            v-for="(label, key) in points"
                            :key="key"
                            class="text-right tabular-nums"
                            :class="tone(r.points[key] ?? 0, 20)"
                        >
                            {{ r.points[key] }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
