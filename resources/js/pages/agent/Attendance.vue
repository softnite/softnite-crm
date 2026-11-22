<script setup lang="ts">
/** Agent app → Attendance: my month as a calendar, totals, and the month's salary with deductions. */
import { Head, router } from '@inertiajs/vue3';
import { FileText } from '@lucide/vue';
import { computed } from 'vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Money = 'gross' | 'pf' | 'esi' | 'tds' | 'pt' | 'advance' | 'net';
const props = defineProps<{
    month: string;
    firstWeekday: number; // 1 = Monday
    holidays: Record<number, string>;
    row: {
        marks: Record<number, string>;
        present: number;
        absent: number;
        leave: number;
        off: number;
        working_days: number;
    } | null;
    slip: (Record<Money, string> & { id: number; status: string; deductions: number }) | null;
}>();
const { t } = useT();

const colour: Record<string, string> = {
    P: 'bg-ok-soft text-ok',
    A: 'bg-brand-soft text-brand',
    H: 'bg-warn-soft text-warn',
    W: 'bg-gray-100 text-muted',
    L: 'bg-info-soft text-info',
    U: 'bg-warn-soft text-brand',
};
const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const totals = computed(() => [
    [t('Present'), props.row?.present],
    [t('Absent'), props.row?.absent],
    [t('Leave'), props.row?.leave],
    [t('Holidays and weekly off'), props.row?.off],
    [t('Working days'), props.row?.working_days],
]);
const money: [Money, string][] = [
    ['gross', 'Gross salary'],
    ['pf', 'PF'],
    ['esi', 'ESI'],
    ['tds', 'TDS'],
    ['pt', 'Professional tax'],
    ['advance', 'Advance'],
    ['net', 'Net salary'],
];

function pick(event: Event) {
    router.get('/agent/attendance', { month: (event.target as HTMLInputElement).value }, { preserveState: true });
}
</script>

<template>
    <Head :title="t('Attendance')" />
    <div class="mb-4 flex items-center justify-between gap-3">
        <h1 class="text-2xl">{{ t('Attendance') }}</h1>
        <input :value="month" type="month" class="input w-44 py-2" :aria-label="t('Month')" @change="pick" />
    </div>

    <div v-if="row" class="card p-4">
        <div class="grid grid-cols-7 gap-1.5 text-center text-xs">
            <span v-for="day in weekdays" :key="day" class="text-muted">{{ t(day) }}</span>
            <span v-for="blank in firstWeekday - 1" :key="`blank-${blank}`" />
            <div
                v-for="(mark, day) in row.marks"
                :key="day"
                class="rounded-xl py-1.5"
                :class="colour[mark] ?? 'bg-gray-50 text-muted'"
                :title="holidays[day]"
            >
                <p class="text-sm">{{ day }}</p>
                <p class="h-4">{{ mark }}</p>
            </div>
        </div>
        <p class="mt-3 text-xs text-muted">
            {{ t('P present · A absent · L paid leave · U unpaid leave · H holiday · W weekly off') }}
        </p>
    </div>

    <dl class="mt-4 divide-y card">
        <div v-for="[label, value] in totals" :key="String(label)" class="flex justify-between px-4 py-2.5 text-sm">
            <dt class="text-muted">{{ label }}</dt>
            <dd class="font-medium text-ink tabular-nums">{{ value ?? 0 }}</dd>
        </div>
    </dl>

    <h2 class="mt-6 mb-2 px-1 text-sm text-muted">{{ t('Salary details') }}</h2>
    <p v-if="!slip" class="card p-6 text-center text-sm text-muted">{{ t('No salary slip for this month yet.') }}</p>
    <template v-else>
        <dl class="divide-y card">
            <div v-for="[key, label] in money" :key="key" class="flex justify-between px-4 py-2.5 text-sm">
                <dt class="text-muted">{{ t(label) }}</dt>
                <dd class="text-ink tabular-nums" :class="key === 'net' && 'font-medium'">
                    {{ key === 'gross' || key === 'net' ? '' : '− ' }}₹{{ number(Math.round(Number(slip[key]))) }}
                </dd>
            </div>
        </dl>
        <a :href="`/payslips/${slip.id}`" target="_blank" class="mt-3 btn-light w-full">
            <FileText class="size-4" /> {{ t('Salary slip') }}
        </a>
    </template>
</template>
