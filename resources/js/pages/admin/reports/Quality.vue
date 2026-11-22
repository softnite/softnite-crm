<script setup lang="ts">
/** Agent quality (Admin and partner): the 5 points and the total, scored by people and by AI separately, with bars. */
import { Head } from '@inertiajs/vue3';
import { FileSpreadsheet, Star } from '@lucide/vue';
import DateRange from '@/components/DateRange.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Result = { calls: number; points: Record<string, number | null>; missing_marks: number; total: number } | null;
type Row = {
    agent: string;
    agent_code: string | null;
    missing: { received: number; missed: number; percent: number; marks: number };
    people: Result;
    ai: Result;
};
const props = defineProps<{
    rows: Row[];
    points: Record<string, string>;
    filters: { from: string; to: string };
    base?: string;
}>();
const { t } = useT();

const url = props.base ?? '/admin/reports/quality';
const tone = (marks: number, best: number) =>
    marks / best >= 0.8 ? 'bg-ok' : marks / best >= 0.6 ? 'bg-warn' : 'bg-brand';
</script>

<template>
    <Head :title="t('Quality')" />
    <PageHeader
        :title="t('Agent quality')"
        :subtitle="t('5 points × 20 marks. Missed incoming calls are counted by the software.')"
    >
        <a :href="`${url}/export?from=${filters.from}&to=${filters.to}`" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <DateRange :url="url" :from="filters.from" :to="filters.to" />
    </PageHeader>

    <div v-if="!rows.length" class="card">
        <EmptyState :title="t('No scored calls yet')" :icon="Star" />
    </div>
    <div class="grid gap-5 lg:grid-cols-2">
        <div v-for="row in rows" :key="row.agent" class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg">
                    {{ row.agent }} <span class="text-sm text-muted">{{ row.agent_code }}</span>
                </h2>
                <span class="pill-grey">
                    {{
                        t('Incoming: :missed of :received missed (:percent%)', {
                            missed: row.missing.missed,
                            received: row.missing.received,
                            percent: row.missing.percent,
                        })
                    }}
                </span>
            </div>
            <p v-if="!row.people && !row.ai" class="mt-4 text-sm text-muted">{{ t('No scored calls yet') }}</p>
            <template
                v-for="[key, label] in [
                    ['people', 'Partner / supervisor'],
                    ['ai', 'AI'],
                ] as ['people' | 'ai', string][]"
                :key="key"
            >
                <div v-if="row[key]" class="mt-4">
                    <div class="mb-2 flex items-center justify-between text-sm">
                        <span :class="key === 'ai' ? 'pill-blue' : 'pill-green'">{{ t(label) }}</span>
                        <span>
                            {{ t(':count calls', { count: row[key]!.calls }) }} ·
                            <b class="text-ink">{{ row[key]!.total }}%</b>
                        </span>
                    </div>
                    <div v-for="(name, point) in points" :key="point" class="mb-1.5">
                        <div class="flex justify-between text-xs">
                            <span class="text-muted">{{ t(name) }}</span>
                            <span class="tabular-nums">
                                {{ row[key]!.points[point] ?? '—' }} / 20 ({{
                                    Math.round((row[key]!.points[point] ?? 0) * 5)
                                }}%)
                            </span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                            <div
                                class="h-full"
                                :class="tone(row[key]!.points[point] ?? 0, 20)"
                                :style="{ width: `${(row[key]!.points[point] ?? 0) * 5}%` }"
                            />
                        </div>
                    </div>
                    <div v-if="row.missing.received" class="mb-1.5">
                        <div class="flex justify-between text-xs">
                            <span class="text-muted">{{ t('Call missing') }}</span>
                            <span class="tabular-nums">{{ row.missing.marks }} / 20</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                            <div
                                class="h-full"
                                :class="tone(row.missing.marks, 20)"
                                :style="{ width: `${row.missing.marks * 5}%` }"
                            />
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
