<script setup lang="ts">
/** Month grid: P present, A absent, L paid leave, U unpaid leave, H holiday, W weekly off. Present = the agent opened the app or answered a call. */
import { Head, router } from '@inertiajs/vue3';
import { FileSpreadsheet } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();

const props = defineProps<{
    report: {
        month: string;
        days: number[];
        holidays: Record<number, string>;
        rows: {
            agent: string;
            marks: Record<number, string>;
            present: number;
            absent: number;
            leave: number;
            off: number;
            working_days: number;
        }[];
    };
    base?: string;
}>();
const url = props.base ?? '/admin/reports/attendance';

function pick(e: Event) {
    router.get(url, { month: (e.target as HTMLInputElement).value }, { preserveState: true });
}

const colour: Record<string, string> = {
    P: 'bg-ok-soft text-ok',
    A: 'bg-brand-soft text-brand',
    H: 'bg-warn-soft text-warn',
    W: 'bg-gray-100 text-muted',
    L: 'bg-info-soft text-info',
    U: 'bg-warn-soft text-brand',
    '': '',
};
</script>

<template>
    <Head :title="t('Attendance')" />
    <PageHeader
        :title="t('Attendance')"
        :subtitle="t('P present · A absent · L paid leave · U unpaid leave · H holiday · W weekly off')"
    >
        <a :href="`${url}/export?month=${report.month}`" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <input :value="report.month" type="month" class="input w-44 py-2" @change="pick" />
    </PageHeader>

    <div class="overflow-x-auto card">
        <table class="text-xs">
            <thead>
                <tr class="border-b">
                    <th class="sticky left-0 bg-white px-4 py-3 text-left font-medium text-muted">{{ t('Agent') }}</th>
                    <th
                        v-for="d in report.days"
                        :key="d"
                        class="w-8 px-0.5 py-3 text-center font-medium text-muted"
                        :title="report.holidays[d]"
                    >
                        {{ d }}
                    </th>
                    <th class="px-3 text-right font-medium text-muted">{{ t('P') }}</th>
                    <th class="px-3 text-right font-medium text-muted">{{ t('A') }}</th>
                    <th class="px-3 text-right font-medium text-muted">{{ t('Leave') }}</th>
                    <th class="px-3 text-right font-medium text-muted">{{ t('Off') }}</th>
                    <th class="px-3 text-right font-medium text-muted">{{ t('Working days') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in report.rows" :key="r.agent" class="border-b last:border-0">
                    <td class="sticky left-0 bg-white px-4 py-2 text-sm font-medium whitespace-nowrap text-ink">
                        {{ r.agent }}
                    </td>
                    <td v-for="d in report.days" :key="d" class="px-0.5 py-2 text-center">
                        <span
                            v-if="r.marks[d]"
                            class="grid size-7 place-items-center rounded-lg font-medium"
                            :class="colour[r.marks[d]]"
                            >{{ r.marks[d] }}</span
                        >
                    </td>
                    <td class="px-3 text-right font-medium text-ok">{{ r.present }}</td>
                    <td class="px-3 text-right font-medium text-brand">{{ r.absent }}</td>
                    <td class="px-3 text-right">{{ r.leave }}</td>
                    <td class="px-3 text-right">{{ r.off }}</td>
                    <td class="px-3 text-right font-medium text-ink">{{ r.working_days }}</td>
                </tr>
                <tr v-if="!report.rows.length">
                    <td :colspan="report.days.length + 6" class="py-10 text-center text-muted">
                        {{ t('No agents.') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
