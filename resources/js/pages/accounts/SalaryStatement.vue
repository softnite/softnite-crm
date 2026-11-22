<script setup lang="ts">
/** Printable yearly salary statement (April → March) with totals for TDS work. */
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Printer } from '@lucide/vue';
import Logo from '@/components/Logo.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Row = {
    month: string;
    payable_days: string;
    gross: string;
    pf: string;
    esi: string;
    pt: string;
    tds: string;
    advance: string;
    net: string;
    status: string;
};
const props = defineProps<{
    agent: { id: number; name: string; code: string | null; pan: string | null };
    company: string;
    year: number;
    rows: Row[];
    totals: Record<string, number>;
    years: number[];
    back: string;
}>();
const { t } = useT();
const rupees = (v: string | number) => `₹${number(Number(v))}`;
const monthName = (m: string) => new Date(`${m}-01`).toLocaleDateString('en-IN', { month: 'short', year: 'numeric' });
const cols = ['gross', 'pf', 'esi', 'pt', 'tds', 'advance', 'net'] as const;
const labels: Record<string, string> = {
    gross: 'Gross',
    pf: 'PF',
    esi: 'ESI',
    pt: 'PT',
    tds: 'TDS',
    advance: 'Advance',
    net: 'Net paid',
};

function pick(e: Event) {
    router.get(`/salary-statement/${props.agent.id}/${(e.target as HTMLSelectElement).value}`);
}
</script>

<template>
    <Head :title="t('Salary statement')" />
    <div class="min-h-screen bg-gray-100 px-4 py-8 print:bg-white print:p-0">
        <div class="mx-auto mb-4 flex max-w-3xl items-center justify-between gap-2 print:hidden">
            <Link :href="back" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Back') }}</Link>
            <div class="flex gap-2">
                <select :value="year" class="input py-2" @change="pick">
                    <option v-for="y in years" :key="y" :value="y">FY {{ y }}–{{ String(y + 1).slice(2) }}</option>
                </select>
                <button class="btn-primary" onclick="window.print();">
                    <Printer class="size-4" /> {{ t('Print / save PDF') }}
                </button>
            </div>
        </div>
        <div class="mx-auto max-w-3xl rounded-2xl bg-white p-8 shadow-[var(--shadow-card)] print:shadow-none">
            <div class="flex items-start justify-between border-b pb-5">
                <div>
                    <Logo />
                    <p class="mt-2 font-medium text-ink">{{ company }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-medium text-ink">{{ t('Salary statement') }}</p>
                    <p class="text-muted">FY {{ year }}–{{ String(year + 1).slice(2) }} ({{ t('April to March') }})</p>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3 py-4 text-sm">
                <div>
                    <p class="text-muted">{{ t('Name') }}</p>
                    <p class="font-medium text-ink">{{ agent.name }}</p>
                </div>
                <div>
                    <p class="text-muted">{{ t('Agent ID') }}</p>
                    <p class="font-medium text-ink">{{ agent.code ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-muted">PAN</p>
                    <p class="font-medium text-ink">{{ agent.pan ?? '—' }}</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table text-sm">
                    <thead>
                        <tr>
                            <th>{{ t('Month') }}</th>
                            <th class="text-right">{{ t('Days') }}</th>
                            <th v-for="c in cols" :key="c" class="text-right">{{ t(labels[c]) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.month">
                            <td>{{ monthName(r.month) }}</td>
                            <td class="text-right tabular-nums">{{ Number(r.payable_days) }}</td>
                            <td v-for="c in cols" :key="c" class="text-right tabular-nums">{{ rupees(r[c]) }}</td>
                        </tr>
                        <tr v-if="!rows.length">
                            <td :colspan="cols.length + 2" class="py-10 text-center text-muted">
                                {{ t('No salary slips in this year.') }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="rows.length">
                        <tr class="border-t-2 font-medium text-ink">
                            <td>{{ t('Total') }}</td>
                            <td></td>
                            <td v-for="c in cols" :key="c" class="text-right tabular-nums">{{ rupees(totals[c]) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-6 text-xs text-muted">
                {{
                    t(
                        'This is a summary from salary slips. The official Form 16 is downloaded from the TRACES website.',
                    )
                }}
            </p>
        </div>
    </div>
</template>
