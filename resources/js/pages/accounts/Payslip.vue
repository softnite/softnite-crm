<script setup lang="ts">
/** Printable salary slip (opens in its own tab; the Print button uses the browser's print / save as PDF). */
import { Head } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import Logo from '@/components/Logo.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Slip = {
    month: string;
    days_in_month: number;
    absent_days: number;
    payable_days: string;
    monthly_salary: string;
    gross: string;
    pf: string;
    esi: string;
    pt: string;
    tds: string;
    advance: string;
    net: string;
    status: string;
    paid_at: string | null;
    payment_ref: string | null;
    user: { name: string; agent_code: string; salary_profile: { pan: string | null; bank_name: string | null } | null };
};
defineProps<{ slip: Slip; deductions: number; account: string | null; company: string }>();
const { t } = useT();
const rupees = (v: string | number) => `₹${number(Number(v))}`;
const monthName = (m: string) => new Date(`${m}-01`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
</script>

<template>
    <Head :title="t('Salary slip')" />
    <div class="min-h-screen bg-gray-100 px-4 py-8 print:bg-white print:p-0">
        <div class="mx-auto mb-4 flex max-w-2xl justify-end print:hidden">
            <button class="btn-primary" onclick="window.print();">
                <Printer class="size-4" /> {{ t('Print / save PDF') }}
            </button>
        </div>
        <div class="mx-auto max-w-2xl rounded-2xl bg-white p-8 shadow-[var(--shadow-card)] print:shadow-none">
            <div class="flex items-start justify-between border-b pb-5">
                <div>
                    <Logo />
                    <p class="mt-2 font-medium text-ink">{{ company }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-medium text-ink">{{ t('Salary slip') }}</p>
                    <p class="text-muted">{{ monthName(slip.month) }}</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 border-b py-4 text-sm">
                <p>
                    <span class="text-muted">{{ t('Name') }}:</span>
                    <b class="font-medium text-ink">{{ slip.user.name }}</b>
                </p>
                <p>
                    <span class="text-muted">{{ t('Agent ID') }}:</span> {{ slip.user.agent_code }}
                </p>
                <p><span class="text-muted">PAN:</span> {{ slip.user.salary_profile?.pan ?? '—' }}</p>
                <p>
                    <span class="text-muted">{{ t('Bank') }}:</span> {{ slip.user.salary_profile?.bank_name ?? '—' }}
                    {{ account }}
                </p>
                <p>
                    <span class="text-muted">{{ t('Paid days') }}:</span> {{ slip.payable_days }} /
                    {{ slip.days_in_month }}
                </p>
                <p>
                    <span class="text-muted">{{ t('Monthly salary') }}:</span> {{ rupees(slip.monthly_salary) }}
                </p>
            </div>
            <div class="grid grid-cols-2 gap-8 py-4 text-sm">
                <div>
                    <p class="mb-2 font-medium text-ink">{{ t('Earnings') }}</p>
                    <p class="flex justify-between">
                        <span>{{ t('Salary for paid days') }}</span
                        ><span class="tabular-nums">{{ rupees(slip.gross) }}</span>
                    </p>
                </div>
                <div>
                    <p class="mb-2 font-medium text-ink">{{ t('Deductions') }}</p>
                    <p class="flex justify-between">
                        <span>PF</span><span class="tabular-nums">{{ rupees(slip.pf) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>ESI</span><span class="tabular-nums">{{ rupees(slip.esi) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>{{ t('Professional tax') }}</span
                        ><span class="tabular-nums">{{ rupees(slip.pt) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>TDS</span><span class="tabular-nums">{{ rupees(slip.tds) }}</span>
                    </p>
                    <p class="flex justify-between">
                        <span>{{ t('Advance') }}</span
                        ><span class="tabular-nums">{{ rupees(slip.advance) }}</span>
                    </p>
                    <p class="mt-1 flex justify-between border-t pt-1 font-medium">
                        <span>{{ t('Total deductions') }}</span
                        ><span class="tabular-nums">{{ rupees(deductions) }}</span>
                    </p>
                </div>
            </div>
            <div class="flex items-center justify-between rounded-xl bg-brand-soft px-5 py-4">
                <span class="font-medium text-ink">{{ t('Net pay') }}</span>
                <span class="text-2xl font-medium text-brand tabular-nums">{{ rupees(slip.net) }}</span>
            </div>
            <p class="mt-4 text-xs text-muted">
                {{
                    slip.status === 'paid'
                        ? t('Paid') + (slip.payment_ref ? ` · UTR ${slip.payment_ref}` : '')
                        : t('Not paid yet')
                }}
                · {{ t('This is a computer-generated slip.') }}
            </p>
        </div>
    </div>
</template>
