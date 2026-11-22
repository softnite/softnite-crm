<script setup lang="ts">
/**
 * Admin: wallet (same flow as the Softnite ERP VMS wallet).
 *   Recharge ₹X → Softnite's GST bill (₹X + GST) with a Razorpay link and QR. Paid → ₹X into the wallet.
 *   While a recharge waits, the page asks the server every 5 seconds whether it has been paid.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { CheckCircle2, FileText, QrCode, Video } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Bill = {
    id: number;
    no: string;
    date: string;
    amount: number;
    total: number;
    status: string;
    pay_url: string | null;
    method: string | null;
    reference: string | null;
};
const props = defineProps<{
    balance: number;
    alertAmount: number;
    videoEnabled: boolean;
    videoRate: number;
    pending: { id: number; no: string; amount: number; total: number; url: string; qr: string } | null;
    transactions: Paginated<WalletRow>;
    invoices: Bill[];
    online: boolean;
    gst: number;
    limits: { min: number; max: number };
    billing: {
        name: string;
        gstin: string | null;
        address: string | null;
        pincode: string | null;
        state: string | null;
    };
    states: string[];
}>();
const { t } = useT();

const recharge = useForm({ amount: Math.max(props.limits.min, 1000) });
const alert = useForm({ alert_amount: props.alertAmount });
const gstOnTop = computed(() => Math.round(Number(recharge.amount || 0) * props.gst) / 100);
const pills: Record<string, string> = { paid: 'pill-green', unpaid: 'pill-amber', cancelled: 'pill-grey' };
const labels: Record<string, string> = { paid: 'Paid', unpaid: 'Not paid', cancelled: 'Cancelled' };

// While a recharge waits: ask every 5 s; when paid, reload the page (new balance, bill marked paid).
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    if (!props.pending) {
        return;
    }
    poll = setInterval(async () => {
        try {
            const res = await fetch(`/admin/wallet/bills/${props.pending?.id}/status`, {
                headers: { Accept: 'application/json' },
            });
            if (res.ok && (await res.json()).paid) {
                clearInterval(poll);
                router.reload();
            }
        } catch {
            // try again next time
        }
    }, 5000);
});
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <Head :title="t('Wallet')" />
    <PageHeader :title="t('Wallet')" :subtitle="t('Prepaid balance for paid services like video calls.')" />

    <div class="mb-5 grid gap-4 lg:grid-cols-3">
        <StatCard
            :label="t('Balance')"
            :value="`₹${number(balance)}`"
            :tone="balance < alertAmount ? 'amber' : 'green'"
            :hint="balance < alertAmount ? t('Balance is low') : undefined"
        />
        <div class="flex items-center gap-3 card p-5">
            <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"
                ><Video class="size-5"
            /></span>
            <div>
                <p class="font-medium text-ink">{{ t('Video calls') }}</p>
                <p class="text-sm text-muted">
                    {{
                        videoEnabled
                            ? t('On · ₹:rate per minute', { rate: videoRate })
                            : t('Not switched on. Ask Softnite to switch it on.')
                    }}
                </p>
            </div>
        </div>

        <!-- Recharge -->
        <form
            class="space-y-3 card p-5"
            @submit.prevent="recharge.post('/admin/wallet/recharge', { preserveScroll: true })"
        >
            <p class="font-medium text-ink">{{ t('Recharge') }}</p>
            <template v-if="online">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <span class="absolute top-1/2 left-3 -translate-y-1/2 text-muted">₹</span>
                        <input
                            v-model.number="recharge.amount"
                            type="number"
                            :min="limits.min"
                            :max="limits.max"
                            step="1"
                            class="input pl-7"
                            required
                        />
                    </div>
                    <button class="btn-primary" :disabled="recharge.processing">{{ t('Make bill') }}</button>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="a in [500, 1000, 2000, 5000]"
                        :key="a"
                        type="button"
                        class="btn-light btn-sm"
                        @click="recharge.amount = a"
                    >
                        ₹{{ number(a) }}
                    </button>
                </div>
                <p class="text-xs text-muted">
                    {{
                        t('₹:amount + :gst% GST ₹:tax = you pay ₹:total. The full ₹:amount goes into the wallet.', {
                            amount: number(recharge.amount || 0),
                            gst: gst,
                            tax: number(gstOnTop),
                            total: number(Number(recharge.amount || 0) + gstOnTop),
                        })
                    }}
                </p>
                <p v-if="recharge.errors.amount" class="text-sm text-brand">{{ recharge.errors.amount }}</p>
            </template>
            <p v-else class="text-sm text-muted">{{ t('Online recharge is not set up yet — contact Softnite.') }}</p>
        </form>
    </div>

    <!-- Recharge waiting to be paid -->
    <div v-if="pending" class="mb-5 grid gap-5 card p-5 md:grid-cols-[auto_1fr]">
        <div class="mx-auto rounded-2xl border bg-white p-2" v-html="pending.qr" />
        <div class="space-y-3">
            <p class="flex items-center gap-2 font-medium text-ink">
                <QrCode class="size-4 text-brand" /> {{ t('Bill :no is waiting for payment', { no: pending.no }) }}
            </p>
            <p class="text-sm text-body">
                {{
                    t(
                        'Pay ₹:total (₹:amount + GST). Scan the QR with any UPI app, or press Pay now for card / net banking.',
                        { total: number(pending.total), amount: number(pending.amount) },
                    )
                }}
            </p>
            <div class="flex flex-wrap gap-2">
                <a :href="pending.url" target="_blank" rel="noopener" class="btn-primary">{{ t('Pay now') }}</a>
                <button
                    class="btn-light"
                    @click="router.post(`/admin/wallet/bills/${pending.id}/check`, {}, { preserveScroll: true })"
                >
                    <CheckCircle2 class="size-4" /> {{ t('I have paid') }}
                </button>
                <a :href="`/admin/wallet/bills/${pending.id}/pdf`" target="_blank" class="btn-ghost"
                    ><FileText class="size-4" /> {{ t('Bill PDF') }}</a
                >
            </div>
            <p class="text-xs text-muted">
                {{ t('The wallet is recharged by itself as soon as Razorpay confirms the payment.') }}
            </p>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-5">
            <div class="overflow-hidden card">
                <WalletHistory :rows="transactions.data" />
                <Pagination :page="transactions" />
            </div>

            <div v-if="invoices.length" class="overflow-hidden card">
                <p class="border-b px-4 py-3 font-medium text-ink">{{ t('Recharge bills') }}</p>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ t('Bill') }}</th>
                                <th>{{ t('Date') }}</th>
                                <th class="text-right">{{ t('Wallet') }}</th>
                                <th class="text-right">{{ t('Total paid') }}</th>
                                <th>{{ t('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="b in invoices" :key="b.id">
                                <td class="font-medium text-ink">{{ b.no }}</td>
                                <td class="text-xs">{{ date(b.date) }}</td>
                                <td class="text-right tabular-nums">₹{{ number(b.amount) }}</td>
                                <td class="text-right tabular-nums">₹{{ number(b.total) }}</td>
                                <td>
                                    <span :class="pills[b.status]">{{ t(labels[b.status] ?? b.status) }}</span>
                                    <p v-if="b.method" class="text-xs text-muted">{{ b.method }}</p>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a
                                        :href="`/admin/wallet/bills/${b.id}/pdf`"
                                        target="_blank"
                                        class="btn-ghost btn-sm"
                                        ><FileText class="size-4" /> PDF</a
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="space-y-5">
            <!-- Details printed on Softnite's bill: set by the Master Admin (Softnite) -->
            <div class="space-y-1 card p-5 text-sm">
                <p class="font-medium text-ink">{{ t('Billing details') }}</p>
                <p class="text-ink">{{ billing.name }}</p>
                <p v-if="billing.gstin">GSTIN {{ billing.gstin }}</p>
                <p class="text-muted">
                    {{ [billing.address, billing.pincode, billing.state].filter(Boolean).join(', ') || '—' }}
                </p>
                <p class="pt-1 text-xs text-muted">
                    {{ t("Printed on Softnite's GST bills. To change, ask Softnite.") }}
                </p>
            </div>
            <form
                class="space-y-3 card p-5"
                @submit.prevent="alert.put('/admin/wallet/alert', { preserveScroll: true })"
            >
                <p class="font-medium text-ink">{{ t('Low balance alert') }}</p>
                <Field :label="t('Show a warning when the balance is below (₹)')"
                    ><input v-model.number="alert.alert_amount" type="number" min="0" class="input"
                /></Field>
                <button class="btn-light w-full" :disabled="alert.processing">{{ t('Save') }}</button>
            </form>
        </div>
    </div>
</template>
