<script setup lang="ts">
/**
 * Admin → Plan: package, "valid till", and Renew. Renew makes Softnite's GST bill for the months chosen
 * (price per agent per month × agents × months, + GST) with a Razorpay link and QR; when paid, "valid till" moves on.
 * While a renewal waits, the page asks every 5 seconds whether it has been paid.
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarClock, CheckCircle2, FileText, QrCode } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Quote = { seats: number; ai_seats: number; months: number; amount: number; period: [string, string] };
type Bill = {
    id: number;
    no: string;
    date: string;
    what: string;
    amount: number;
    total: number;
    status: string;
    period_to: string | null;
    method: string | null;
};
type AgentFee = {
    id: number;
    name: string;
    kind: string;
    active: boolean;
    hold: boolean;
    fee: number;
    paid_from: string | null;
    paid_until: string | null;
};
const props = defineProps<{
    walletMode: boolean;
    agents: AgentFee[];
    balance: number;
    plan: {
        package: string | null;
        valid_till: string | null;
        days_left: number | null;
        seats: number | null;
        price_per_agent: number;
        price_per_ai_agent: number;
        minute_human: number;
        minute_ai: number;
    };
    quotes: Quote[];
    gst: number;
    online: boolean;
    bills: Bill[];
    pending: { id: number; no: string; amount: number; total: number; months: number; url: string; qr: string } | null;
}>();
const { t } = useT();
const form = useForm({ months: 12 });
const chosen = computed(() => props.quotes.find((q) => q.months === form.months));
const withGst = (a: number) => Math.round(a * (100 + props.gst)) / 100;
const pills: Record<string, string> = { paid: 'pill-green', unpaid: 'pill-amber', cancelled: 'pill-grey' };
const labels: Record<string, string> = { paid: 'Paid', unpaid: 'Not paid', cancelled: 'Cancelled' };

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
    <Head :title="t('Plan')" />
    <PageHeader :title="t('Plan')" :subtitle="t('Your Softnite CRM package and renewal.')" />

    <div class="mb-5 grid gap-4 md:grid-cols-3">
        <div class="card p-5">
            <p class="text-sm text-muted">{{ t('Package') }}</p>
            <p class="mt-1 text-xl font-medium text-ink">{{ plan.package ?? '—' }}</p>
            <p v-if="plan.seats" class="text-xs text-muted">{{ t(':count agents', { count: plan.seats }) }}</p>
        </div>
        <div v-if="!walletMode" class="card p-5">
            <p class="text-sm text-muted">{{ t('Valid till') }}</p>
            <p
                class="mt-1 text-xl font-medium"
                :class="plan.days_left !== null && plan.days_left <= 10 ? 'text-brand' : 'text-ink'"
            >
                {{ plan.valid_till ? date(plan.valid_till) : '—' }}
            </p>
            <p v-if="plan.days_left !== null" class="text-xs text-muted">
                {{ plan.days_left >= 0 ? t(':count days left', { count: plan.days_left }) : t('Expired') }}
            </p>
        </div>
        <div class="space-y-0.5 card p-5 text-sm">
            <p class="text-muted">{{ t('Price') }}</p>
            <p class="text-ink">
                <b>₹{{ number(plan.price_per_agent) }}</b> {{ t('/ human agent / month') }}
            </p>
            <p class="text-ink">
                <b>₹{{ number(plan.price_per_ai_agent) }}</b> {{ t('/ AI agent / month') }}
            </p>
            <p v-if="plan.minute_human || plan.minute_ai" class="text-xs text-body">
                {{
                    t('Calls: ₹:human / min human · ₹:ai / min AI (from the wallet)', {
                        human: plan.minute_human,
                        ai: plan.minute_ai,
                    })
                }}
            </p>
            <p class="text-xs text-muted">+ GST</p>
        </div>
    </div>

    <!-- Renewal waiting to be paid -->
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
                {{ t('The plan is renewed by itself as soon as Razorpay confirms the payment.') }}
            </p>
        </div>
    </div>

    <!-- Wallet billing: each agent's month from the wallet -->
    <template v-if="walletMode">
        <div class="mb-5 card p-5 text-sm text-body">
            {{
                t(
                    "Everything is paid from your wallet: each agent's month is taken in advance the day the agent is added, call minutes as they happen. A day an agent is absent or on leave (working days) comes back to the wallet the next day.",
                )
            }}
            <Link href="/admin/wallet" class="ml-1 font-medium text-brand"
                >{{ t('Wallet') }} ₹{{ number(balance) }} →</Link
            >
        </div>
        <div class="mb-5 overflow-hidden card">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ t('Agent') }}</th>
                            <th class="text-right">{{ t('Monthly fee') }}</th>
                            <th>{{ t('Paid month') }}</th>
                            <th>{{ t('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in agents" :key="a.id" :class="!a.active && 'opacity-50'">
                            <td>
                                <p class="font-medium text-ink">{{ a.name }}</p>
                                <p class="text-xs text-muted">
                                    {{ a.kind === 'ai' ? t('AI agent') : t('Human agent') }}
                                </p>
                            </td>
                            <td class="text-right tabular-nums">₹{{ number(a.fee) }}</td>
                            <td class="text-xs">
                                {{ a.paid_from && a.paid_until ? `${date(a.paid_from)} – ${date(a.paid_until)}` : '—' }}
                            </td>
                            <td>
                                <span v-if="a.hold" class="pill-red">{{ t('On hold — recharge') }}</span>
                                <span v-else-if="!a.active" class="pill-grey">{{ t('Off') }}</span>
                                <span v-else class="pill-green">{{ t('Paid') }}</span>
                            </td>
                        </tr>
                        <tr v-if="!agents.length">
                            <td colspan="4" class="py-10 text-center text-muted">{{ t('No agents yet') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </template>
    <template v-if="!walletMode">
        <!-- Renew -->
        <form
            v-if="quotes.length"
            class="mb-5 space-y-4 card p-5"
            @submit.prevent="form.post('/admin/plan/renew', { preserveScroll: true })"
        >
            <p class="flex items-center gap-2 font-medium text-ink">
                <CalendarClock class="size-4 text-brand" /> {{ t('Renew') }}
            </p>
            <div class="grid gap-2 sm:grid-cols-4">
                <button
                    v-for="q in quotes"
                    :key="q.months"
                    type="button"
                    class="rounded-2xl border p-3 text-left transition"
                    :class="form.months === q.months ? 'border-brand bg-brand-soft' : 'hover:border-brand/40'"
                    @click="form.months = q.months"
                >
                    <p class="font-medium text-ink">{{ t(':count months', { count: q.months }) }}</p>
                    <p class="text-sm tabular-nums">
                        ₹{{ number(withGst(q.amount)) }} <span class="text-xs text-muted">{{ t('incl. GST') }}</span>
                    </p>
                </button>
            </div>
            <p v-if="chosen" class="text-sm text-body">
                {{
                    t(
                        '(:seats human × ₹:price + :ai AI × ₹:aiprice) × :months months = ₹:amount + :gst% GST. Valid :from to :to.',
                        {
                            seats: chosen.seats,
                            price: number(plan.price_per_agent),
                            ai: chosen.ai_seats,
                            aiprice: number(plan.price_per_ai_agent),
                            months: chosen.months,
                            amount: number(chosen.amount),
                            gst: gst,
                            from: date(chosen.period[0]),
                            to: date(chosen.period[1]),
                        },
                    )
                }}
            </p>
            <button v-if="online" class="btn-primary" :disabled="form.processing">{{ t('Make renewal bill') }}</button>
            <p v-else class="text-sm text-muted">{{ t('Online payment is not set up yet — contact Softnite.') }}</p>
        </form>
        <p v-else class="mb-5 card p-5 text-sm text-muted">
            {{ t('Your package has no price yet — contact Softnite.') }}
        </p>

        <div v-if="bills.length" class="overflow-hidden card">
            <p class="border-b px-4 py-3 font-medium text-ink">{{ t('Renewal bills') }}</p>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ t('Bill') }}</th>
                            <th>{{ t('Date') }}</th>
                            <th>{{ t('What') }}</th>
                            <th class="text-right">{{ t('Total paid') }}</th>
                            <th>{{ t('Status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in bills" :key="b.id">
                            <td class="font-medium text-ink">{{ b.no }}</td>
                            <td class="text-xs">{{ date(b.date) }}</td>
                            <td class="text-sm">
                                {{ b.what }}
                                <p v-if="b.status === 'paid' && b.period_to" class="text-xs text-muted">
                                    {{ t('Valid till') }} {{ date(b.period_to) }}
                                </p>
                            </td>
                            <td class="text-right tabular-nums">₹{{ number(b.total) }}</td>
                            <td>
                                <span :class="pills[b.status]">{{ t(labels[b.status] ?? b.status) }}</span>
                            </td>
                            <td class="text-right">
                                <a :href="`/admin/wallet/bills/${b.id}/pdf`" target="_blank" class="btn-ghost btn-sm"
                                    ><FileText class="size-4" /> PDF</a
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </template>
</template>
