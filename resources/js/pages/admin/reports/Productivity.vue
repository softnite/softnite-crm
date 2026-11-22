<script setup lang="ts">
/** One or more days: each agent's available, break, talk and idle time inside office hours. */
import { Head } from '@inertiajs/vue3';
import { Bot, FileSpreadsheet } from '@lucide/vue';
import DateRange from '@/components/DateRange.vue';
import PageHeader from '@/components/PageHeader.vue';
import { duration } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

const props = defineProps<{
    report: {
        office: { start: string; end: string; work_seconds: number };
        rows: {
            agent: string;
            kind: string;
            available_seconds: number;
            break_seconds: number;
            talk_seconds: number;
            idle_seconds: number;
            work_seconds: number;
            idle_pct: number;
            used_pct: number;
            calls: number;
        }[];
    };
    filters: { from: string; to: string };
    base?: string;
}>();
const url = props.base ?? '/admin/reports/productivity';

type Row = (typeof props.report.rows)[number];
/** Share of the agent's working time, e.g. "38%", for the bar. */
const share = (row: Row, seconds: number) =>
    `${Math.min(100, Math.round((seconds * 100) / Math.max(1, row.work_seconds)))}%`;
</script>

<template>
    <Head :title="t('Productivity')" />
    <PageHeader
        :title="t('Productivity & idle time')"
        :subtitle="
            t('Office :start–:end, working time :time a day', {
                start: report.office.start,
                end: report.office.end,
                time: duration(report.office.work_seconds),
            })
        "
    >
        <a :href="`${url}/export?from=${filters.from}&to=${filters.to}`" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <DateRange :url="url" :from="filters.from" :to="filters.to" />
    </PageHeader>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th class="w-[34%]">{{ t('Day') }}</th>
                        <th class="text-right">{{ t('Available') }}</th>
                        <th class="text-right">{{ t('Talk') }}</th>
                        <th class="text-right">{{ t('Idle') }}</th>
                        <th class="text-right">{{ t('Break') }}</th>
                        <th class="text-right">{{ t('Calls') }}</th>
                        <th class="text-right">{{ t('Used') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in report.rows" :key="r.agent">
                        <td class="font-medium text-ink">
                            <Bot v-if="r.kind === 'ai'" class="mr-1 inline size-4 text-info" />{{ r.agent }}
                        </td>
                        <td>
                            <div class="flex h-2.5 overflow-hidden rounded-full bg-gray-100">
                                <div class="bg-ok" :style="{ width: share(r, r.talk_seconds) }" :title="t('Talk')" />
                                <div class="bg-ok/30" :style="{ width: share(r, r.idle_seconds) }" :title="t('Idle')" />
                                <div
                                    class="bg-warn"
                                    :style="{ width: share(r, r.break_seconds) }"
                                    :title="t('Break')"
                                />
                            </div>
                        </td>
                        <td class="text-right tabular-nums">{{ duration(r.available_seconds) }}</td>
                        <td class="text-right text-ok tabular-nums">{{ duration(r.talk_seconds) }}</td>
                        <td class="text-right tabular-nums">
                            {{ duration(r.idle_seconds) }}
                            <p class="text-xs text-muted">{{ r.idle_pct }}%</p>
                        </td>
                        <td class="text-right text-warn tabular-nums">{{ duration(r.break_seconds) }}</td>
                        <td class="text-right tabular-nums">{{ r.calls }}</td>
                        <td class="text-right font-medium tabular-nums">{{ r.used_pct }}%</td>
                    </tr>
                    <tr v-if="!report.rows.length">
                        <td colspan="8" class="py-10 text-center text-muted">{{ t('No agents.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-4 border-t px-5 py-3 text-xs text-muted">
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-ok" /> {{ t('Talk') }}</span>
            <span class="flex items-center gap-1.5"
                ><span class="size-2.5 rounded-full bg-ok/30" /> {{ t('Idle (available, not talking)') }}</span
            >
            <span class="flex items-center gap-1.5"
                ><span class="size-2.5 rounded-full bg-warn" /> {{ t('Break') }}</span
            >
        </div>
    </div>
</template>
