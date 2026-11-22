<script setup lang="ts">
/** Printable tax invoice to a partner. */
import { Head } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import Logo from '@/components/Logo.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Invoice = {
    number: string;
    date: string;
    period: string | null;
    items: { description: string; qty: number; rate: number }[];
    subtotal: string;
    gst_percent: string;
    gst_amount: string;
    total: string;
    status: string;
    partner: { name: string; address: string | null; state: string | null; gstin: string | null; email: string | null };
};
defineProps<{ invoice: Invoice; company: string; companyEmail: string; companyMobile: string }>();
const { t } = useT();
const rupees = (v: string | number) => `₹${number(Number(Number(v).toFixed(2)))}`;
</script>

<template>
    <Head :title="invoice.number" />
    <div class="min-h-screen bg-gray-100 px-4 py-8 print:bg-white print:p-0">
        <div class="mx-auto mb-4 flex max-w-3xl justify-end print:hidden">
            <button class="btn-primary" onclick="window.print();">
                <Printer class="size-4" /> {{ t('Print / save PDF') }}
            </button>
        </div>
        <div class="mx-auto max-w-3xl rounded-2xl bg-white p-8 shadow-[var(--shadow-card)] print:shadow-none">
            <div class="flex items-start justify-between border-b pb-5">
                <div>
                    <Logo />
                    <p class="mt-2 font-medium text-ink">{{ company }}</p>
                    <p class="text-sm text-muted">{{ companyEmail }} · {{ companyMobile }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xl font-medium text-ink">{{ t('Tax invoice') }}</p>
                    <p class="text-sm">{{ invoice.number }}</p>
                    <p class="text-sm text-muted">{{ date(invoice.date) }}</p>
                    <span :class="invoice.status === 'paid' ? 'pill-green' : 'pill-amber'" class="mt-1">{{
                        invoice.status === 'paid' ? t('Paid') : t('Not paid')
                    }}</span>
                </div>
            </div>
            <div class="border-b py-4 text-sm">
                <p class="text-muted">{{ t('Bill to') }}</p>
                <p class="font-medium text-ink">{{ invoice.partner.name }}</p>
                <p v-if="invoice.partner.address" class="whitespace-pre-line">{{ invoice.partner.address }}</p>
                <p v-if="invoice.partner.gstin">GSTIN {{ invoice.partner.gstin }}</p>
                <p v-if="invoice.period" class="mt-2">
                    <span class="text-muted">{{ t('Period') }}:</span> {{ invoice.period }}
                </p>
            </div>
            <table class="mt-4 w-full text-sm">
                <thead>
                    <tr class="border-b text-left text-muted">
                        <th class="py-2">{{ t('Description') }}</th>
                        <th class="py-2 text-right">{{ t('Qty') }}</th>
                        <th class="py-2 text-right">{{ t('Rate') }}</th>
                        <th class="py-2 text-right">{{ t('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(i, n) in invoice.items" :key="n" class="border-b">
                        <td class="py-2">{{ i.description }}</td>
                        <td class="py-2 text-right tabular-nums">{{ i.qty }}</td>
                        <td class="py-2 text-right tabular-nums">{{ rupees(i.rate) }}</td>
                        <td class="py-2 text-right tabular-nums">{{ rupees(i.qty * i.rate) }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="mt-4 ml-auto w-64 space-y-1 text-sm">
                <p class="flex justify-between">
                    <span>{{ t('Subtotal') }}</span
                    ><span class="tabular-nums">{{ rupees(invoice.subtotal) }}</span>
                </p>
                <p class="flex justify-between">
                    <span>GST {{ Number(invoice.gst_percent) }}%</span
                    ><span class="tabular-nums">{{ rupees(invoice.gst_amount) }}</span>
                </p>
                <p class="flex justify-between rounded-lg bg-brand-soft px-3 py-2 text-base font-medium text-brand">
                    <span>{{ t('Total') }}</span
                    ><span class="tabular-nums">{{ rupees(invoice.total) }}</span>
                </p>
            </div>
            <p class="mt-8 text-xs text-muted">{{ t('This is a computer-generated invoice.') }}</p>
        </div>
    </div>
</template>
