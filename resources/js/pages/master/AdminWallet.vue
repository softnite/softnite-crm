<script setup lang="ts">
/**
 * Master Admin: one Admin's wallet.
 *   left   switch video calls on / off and set ₹ per minute; add money (or a minus amount to correct a mistake)
 *   right  every credit and debit with the balance after it
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CalendarClock, FileText, PhoneCall, Receipt, Video, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

const props = defineProps<{
    admin: { id: string; company_name: string; balance: number; video_enabled: boolean; video_rate_per_minute: number; package_id: number | null; valid_till: string | null; billing_mode: string; minute_rate_human: number | null; minute_rate_ai: number | null; package_minute_human: number; package_minute_ai: number };
    packages: { id: number; name: string; price_per_agent: string; price_per_ai_agent: string; max_agents: number }[];
    agentCounts: { human: number; ai: number };
    transactions: Paginated<WalletRow>;
    bills: { id: number; no: string; date: string; amount: number; total: number; status: string; method: string | null; reference: string | null }[];
}>();
const { t } = useT();

const video = useForm({ video_enabled: props.admin.video_enabled, video_rate_per_minute: props.admin.video_rate_per_minute });
const money = useForm({ amount: '' as number | string, note: '' });
const mode = useForm({ billing_mode: props.admin.billing_mode });
const rates = useForm({ minute_rate_human: props.admin.minute_rate_human as number | string | null, minute_rate_ai: props.admin.minute_rate_ai as number | string | null });
const bill = useForm({ amount: '' as number | string, with_link: true });
// Renewal: price per agent per month × seats × months, unless an amount is typed.
const renewal = useForm({ package_id: props.admin.package_id, months: 12, seats: null as number | null, ai_seats: null as number | null, amount: '' as number | string, with_link: true });
const renewalPackage = computed(() => props.packages.find((p) => p.id === renewal.package_id));
// Same rule as the server: (human agents × human price + AI agents × AI price) × months. Agents default to the Admin's active agents.
const renewalPrice = computed(() => {
    const p = renewalPackage.value;
    if (!p) {
        return 0;
    }
    const human = renewal.seats ?? Math.max(1, props.agentCounts.human);
    const ai = renewal.ai_seats ?? props.agentCounts.ai;

    return (human * Number(p.price_per_agent) + ai * Number(p.price_per_ai_agent)) * renewal.months;
});

function addMoney() {
    money.post(`/master/admins/${props.admin.id}/wallet`, { preserveScroll: true, onSuccess: () => money.reset() });
}
</script>

<template>
    <Head :title="t('Wallet')" />
    <PageHeader :title="t('Wallet · :name', { name: admin.company_name })" :subtitle="t('Prepaid balance for paid services like video calls.')">
        <Link href="/master/admins" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Admins') }}</Link>
    </PageHeader>

    <div class="grid gap-5 lg:grid-cols-[22rem_1fr]">
        <div class="space-y-5">
            <div class="card p-5">
                <p class="text-sm text-muted">{{ t('Balance') }}</p>
                <p class="mt-1 text-3xl font-medium tabular-nums" :class="admin.balance < 0 ? 'text-brand' : 'text-ink'">₹{{ number(admin.balance) }}</p>
            </div>

            <form class="card space-y-3 p-5" @submit.prevent="video.put(`/master/admins/${admin.id}/video`, { preserveScroll: true })">
                <p class="flex items-center gap-2 font-medium text-ink"><Video class="size-4 text-brand" /> {{ t('Video calls') }}</p>
                <label class="flex items-center gap-2 text-sm"><input v-model="video.video_enabled" type="checkbox" class="size-4 accent-brand" /> {{ t('Switch on for this Admin') }}</label>
                <Field :label="t('₹ per minute')" :hint="t('Every started minute is charged: 1 min 5 sec = 2 minutes.')" :error="video.errors.video_rate_per_minute">
                    <input v-model="video.video_rate_per_minute" type="number" min="0" step="0.01" class="input" />
                </Field>
                <button class="btn-primary w-full" :disabled="video.processing">{{ t('Save') }}</button>
            </form>

            <form class="card space-y-3 p-5" @submit.prevent="mode.put(`/master/admins/${admin.id}/billing-mode`, { preserveScroll: true })">
                <p class="font-medium text-ink">{{ t('How this Admin pays') }}</p>
                <label class="flex items-start gap-2 text-sm"><input v-model="mode.billing_mode" type="radio" value="wallet" class="mt-1 accent-brand" /> <span><b>{{ t('Everything from the wallet') }}</b><br /><span class="text-xs text-muted">{{ t('Agents\' month in advance, call minutes, video — all from the prepaid wallet. GST bill on each recharge. Absent days come back.') }}</span></span></label>
                <label class="flex items-start gap-2 text-sm"><input v-model="mode.billing_mode" type="radio" value="invoice" class="mt-1 accent-brand" /> <span><b>{{ t('Renewal bill') }}</b><br /><span class="text-xs text-muted">{{ t('A GST bill for the plan with a valid-till date (calls and video still from the wallet).') }}</span></span></label>
                <button class="btn-light w-full" :disabled="mode.processing || mode.billing_mode === admin.billing_mode">{{ t('Save') }}</button>
            </form>
            <form class="card space-y-3 p-5" @submit.prevent="rates.transform((d) => ({ minute_rate_human: d.minute_rate_human === '' ? null : d.minute_rate_human, minute_rate_ai: d.minute_rate_ai === '' ? null : d.minute_rate_ai })).put(`/master/admins/${admin.id}/minute-rates`, { preserveScroll: true })">
                <p class="flex items-center gap-2 font-medium text-ink"><PhoneCall class="size-4 text-brand" /> {{ t('Call price per minute') }}</p>
                <p class="text-xs text-muted">{{ t('Every started minute of talk is taken from the wallet. Empty = package price.') }}</p>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('Human agent (₹/min)')" :error="rates.errors.minute_rate_human"><input v-model="rates.minute_rate_human" type="number" min="0" step="0.01" class="input" :placeholder="String(admin.package_minute_human)" /></Field>
                    <Field :label="t('AI agent (₹/min)')" :error="rates.errors.minute_rate_ai"><input v-model="rates.minute_rate_ai" type="number" min="0" step="0.01" class="input" :placeholder="String(admin.package_minute_ai)" /></Field>
                </div>
                <button class="btn-light w-full" :disabled="rates.processing">{{ t('Save') }}</button>
            </form>
            <form class="card space-y-3 p-5" @submit.prevent="renewal.post(`/master/admins/${admin.id}/renewal-bills`, { preserveScroll: true, onSuccess: () => renewal.reset('amount', 'seats', 'ai_seats') })">
                <p class="flex items-center gap-2 font-medium text-ink"><CalendarClock class="size-4 text-brand" /> {{ t('Make a renewal bill') }}</p>
                <p class="text-xs text-muted">{{ t('Valid till') }}: {{ admin.valid_till ? date(admin.valid_till) : '—' }}. {{ t('When paid, it moves forward by these months.') }}</p>
                <Field :label="t('Package')" :error="renewal.errors.package_id">
                    <select v-model="renewal.package_id" class="input" required><option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }} · ₹{{ number(Number(p.price_per_agent)) }} {{ t('human') }} · ₹{{ number(Number(p.price_per_ai_agent)) }} AI / {{ t('month') }}</option></select>
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('Months')" :error="renewal.errors.months"><input v-model.number="renewal.months" type="number" min="1" max="36" class="input" required /></Field>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('Human agents')" :error="renewal.errors.seats"><input v-model.number="renewal.seats" type="number" min="0" class="input" :placeholder="String(Math.max(1, agentCounts.human))" /></Field>
                    <Field :label="t('AI agents')" :error="renewal.errors.ai_seats"><input v-model.number="renewal.ai_seats" type="number" min="0" class="input" :placeholder="String(agentCounts.ai)" /></Field>
                </div>
                <Field :label="t('Amount (₹, before GST)')" :hint="t('Empty = :amount from the package price.', { amount: '₹' + number(renewalPrice) })" :error="renewal.errors.amount">
                    <input v-model="renewal.amount" type="number" min="1" step="0.01" class="input" />
                </Field>
                <label class="flex items-center gap-2 text-sm"><input v-model="renewal.with_link" type="checkbox" class="size-4 accent-brand" /> {{ t('Also make a Razorpay payment link') }}</label>
                <button class="btn-primary w-full" :disabled="renewal.processing || !renewal.package_id">{{ t('Make bill') }}</button>
            </form>
            <form class="card space-y-3 p-5" @submit.prevent="bill.post(`/master/admins/${admin.id}/bills`, { preserveScroll: true, onSuccess: () => bill.reset() })">
                <p class="flex items-center gap-2 font-medium text-ink"><Receipt class="size-4 text-brand" /> {{ t('Make a recharge bill') }}</p>
                <p class="text-xs text-muted">{{ t('GST is added on top. When the bill is paid (Razorpay, or marked paid in Billing) the amount goes into the wallet.') }}</p>
                <Field :label="t('Wallet amount (₹)')" :error="bill.errors.amount"><input v-model="bill.amount" type="number" min="1" step="0.01" class="input" required /></Field>
                <label class="flex items-center gap-2 text-sm"><input v-model="bill.with_link" type="checkbox" class="size-4 accent-brand" /> {{ t('Also make a Razorpay payment link') }}</label>
                <button class="btn-primary w-full" :disabled="bill.processing">{{ t('Make bill') }}</button>
            </form>

            <form class="card space-y-3 p-5" @submit.prevent="addMoney">
                <p class="flex items-center gap-2 font-medium text-ink"><Wallet class="size-4 text-brand" /> {{ t('Add money without a bill') }}</p>
                <Field :label="t('Amount (₹)')" :hint="t('Use a minus amount, e.g. -100, to correct a mistake.')" :error="money.errors.amount">
                    <input v-model="money.amount" type="number" step="0.01" class="input" required />
                </Field>
                <Field :label="t('Note')" :hint="t('e.g. UPI / bank reference')" :error="money.errors.note"><input v-model="money.note" class="input" maxlength="200" required /></Field>
                <button class="btn-primary w-full" :disabled="money.processing">{{ t('Update wallet') }}</button>
            </form>
        </div>

        <div class="space-y-5">
            <div class="card overflow-hidden">
                <WalletHistory :rows="transactions.data" />
                <Pagination :page="transactions" />
            </div>
            <div v-if="bills.length" class="card divide-y">
                <p class="flex items-center justify-between px-4 py-3 text-sm font-medium text-ink">{{ t('Recharge bills') }} <a href="/master/billing" class="text-xs text-brand">{{ t('All bills') }} →</a></p>
                <div v-for="b in bills" :key="b.id" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <span class="flex-1"><b class="text-ink">{{ b.no }}</b> <span class="text-xs text-muted">· {{ date(b.date) }}</span></span>
                    <span class="tabular-nums">₹{{ number(b.amount) }} → ₹{{ number(b.total) }}</span>
                    <span :class="b.status === 'paid' ? 'pill-green' : b.status === 'cancelled' ? 'pill-grey' : 'pill-amber'">{{ t(b.status === 'paid' ? 'Paid' : b.status === 'cancelled' ? 'Cancelled' : 'Not paid') }}</span>
                    <a :href="`/master/billing/bills/${b.id}/pdf`" target="_blank" class="btn-ghost btn-sm"><FileText class="size-4" /></a>
                </div>
            </div>
        </div>
    </div>
</template>
