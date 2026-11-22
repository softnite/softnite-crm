<script setup lang="ts">
/**
 * Master Admin: one Admin's wallet.
 *   left   switch video calls on / off and set ₹ per minute; add money (or a minus amount to correct a mistake)
 *   right  every credit and debit with the balance after it
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, FileText, PhoneCall, Receipt, Video, Wallet } from '@lucide/vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

const props = defineProps<{
    admin: {
        id: string;
        company_name: string;
        balance: number;
        video_enabled: boolean;
        video_rate_per_minute: number;
        package_id: number | null;
        valid_till: string | null;
        billing_mode: string;
        price_group_video: number | null;
        price_recording: number | null;
        general_group_video: number;
        general_recording: number;
        maintenance_fee: number;
        maintenance_until: string | null;
        minute_rate_human: number | null;
        minute_rate_ai: number | null;
        package_minute_human: number;
        package_minute_ai: number;
    };
    transactions: Paginated<WalletRow>;
    bills: {
        id: number;
        no: string;
        date: string;
        amount: number;
        total: number;
        status: string;
        method: string | null;
        reference: string | null;
    }[];
}>();
const { t } = useT();

const video = useForm({
    video_enabled: props.admin.video_enabled,
    video_rate_per_minute: props.admin.video_rate_per_minute,
});
const money = useForm({ amount: '' as number | string, note: '' });
const mode = useForm({ billing_mode: props.admin.billing_mode });
const prices = useForm({
    price_group_video: props.admin.price_group_video as number | string | null,
    price_recording: props.admin.price_recording as number | string | null,
});
const maintenance = useForm({ maintenance_until: props.admin.maintenance_until ?? '' });
const rates = useForm({
    minute_rate_human: props.admin.minute_rate_human as number | string | null,
    minute_rate_ai: props.admin.minute_rate_ai as number | string | null,
});

function addMoney() {
    money.post(`/master/admins/${props.admin.id}/wallet`, { preserveScroll: true, onSuccess: () => money.reset() });
}
</script>

<template>
    <Head :title="t('Wallet')" />
    <PageHeader
        :title="t('Wallet · :name', { name: admin.company_name })"
        :subtitle="t('Prepaid balance for paid services like video calls.')"
    >
        <Link href="/master/admins" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Admins') }}</Link>
    </PageHeader>

    <div class="grid gap-5 lg:grid-cols-[22rem_1fr]">
        <div class="space-y-5">
            <div class="card p-5">
                <p class="text-sm text-muted">{{ t('Balance') }}</p>
                <p
                    class="mt-1 text-3xl font-medium tabular-nums"
                    :class="admin.balance < 0 ? 'text-brand' : 'text-ink'"
                >
                    ₹{{ number(admin.balance) }}
                </p>
            </div>

            <form
                class="space-y-3 card p-5"
                @submit.prevent="video.put(`/master/admins/${admin.id}/video`, { preserveScroll: true })"
            >
                <p class="flex items-center gap-2 font-medium text-ink">
                    <Video class="size-4 text-brand" /> {{ t('Video calls') }}
                </p>
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="video.video_enabled" type="checkbox" class="size-4 accent-brand" />
                    {{ t('Switch on for this Admin') }}</label
                >
                <Field
                    :label="t('₹ per minute')"
                    :hint="t('Every started minute is charged: 1 min 5 sec = 2 minutes.')"
                    :error="video.errors.video_rate_per_minute"
                >
                    <input v-model="video.video_rate_per_minute" type="number" min="0" step="0.01" class="input" />
                </Field>
                <button class="btn-primary w-full" :disabled="video.processing">{{ t('Save') }}</button>
            </form>

            <form
                class="space-y-3 card p-5"
                @submit.prevent="mode.put(`/master/admins/${admin.id}/billing-mode`, { preserveScroll: true })"
            >
                <p class="font-medium text-ink">{{ t('How this Admin pays') }}</p>
                <label class="flex items-start gap-2 text-sm"
                    ><input v-model="mode.billing_mode" type="radio" value="wallet" class="mt-1 accent-brand" />
                    <span
                        ><b>{{ t('Everything from the wallet') }}</b
                        ><br /><span class="text-xs text-muted">{{
                            t(
                                "Agents' month in advance, call minutes, video — all from the prepaid wallet. GST bill on each recharge. Absent days come back.",
                            )
                        }}</span></span
                    ></label
                >
                <label class="flex items-start gap-2 text-sm"
                    ><input v-model="mode.billing_mode" type="radio" value="invoice" class="mt-1 accent-brand" />
                    <span
                        ><b>{{ t('Plan for some months, from the wallet') }}</b
                        ><br /><span class="text-xs text-muted">{{
                            t(
                                'The plan has a valid-till date; the Admin renews it for 1, 3, 6 or 12 months from the wallet.',
                            )
                        }}</span></span
                    ></label
                >
                <button
                    class="btn-light w-full"
                    :disabled="mode.processing || mode.billing_mode === admin.billing_mode"
                >
                    {{ t('Save') }}
                </button>
            </form>
            <form
                class="space-y-3 card p-5"
                @submit.prevent="
                    prices
                        .transform((d) => ({
                            price_group_video: d.price_group_video === '' ? null : d.price_group_video,
                            price_recording: d.price_recording === '' ? null : d.price_recording,
                        }))
                        .put(`/master/admins/${admin.id}/service-prices`, { preserveScroll: true })
                "
            >
                <p class="font-medium text-ink">{{ t('Prices of paid services') }}</p>
                <p class="text-xs text-muted">{{ t('Only for this Admin. Empty = the price in Paid services.') }}</p>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('Group video (₹ per person and minute)')" :error="prices.errors.price_group_video">
                        <input
                            v-model="prices.price_group_video"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input"
                            :placeholder="String(admin.general_group_video)"
                        />
                    </Field>
                    <Field :label="t('Recording (₹ per minute)')" :error="prices.errors.price_recording">
                        <input
                            v-model="prices.price_recording"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input"
                            :placeholder="String(admin.general_recording)"
                        />
                    </Field>
                </div>
                <button class="btn-light w-full" :disabled="prices.processing">{{ t('Save') }}</button>
            </form>
            <form
                v-if="admin.maintenance_fee"
                class="space-y-3 card p-5"
                @submit.prevent="maintenance.put(`/master/admins/${admin.id}/maintenance`, { preserveScroll: true })"
            >
                <p class="font-medium text-ink">{{ t('Yearly maintenance') }}</p>
                <p class="text-xs text-muted">
                    ₹{{ number(admin.maintenance_fee) }} + GST.
                    {{ t('The bill goes out 15 days before this date; after it the services stop until it is paid.') }}
                </p>
                <Field :label="t('Paid till')" :error="maintenance.errors.maintenance_until">
                    <input v-model="maintenance.maintenance_until" type="date" class="input" />
                </Field>
                <button class="btn-light w-full" :disabled="maintenance.processing">{{ t('Save') }}</button>
            </form>
            <form
                class="space-y-3 card p-5"
                @submit.prevent="
                    rates
                        .transform((d) => ({
                            minute_rate_human: d.minute_rate_human === '' ? null : d.minute_rate_human,
                            minute_rate_ai: d.minute_rate_ai === '' ? null : d.minute_rate_ai,
                        }))
                        .put(`/master/admins/${admin.id}/minute-rates`, { preserveScroll: true })
                "
            >
                <p class="flex items-center gap-2 font-medium text-ink">
                    <PhoneCall class="size-4 text-brand" /> {{ t('Call price per minute') }}
                </p>
                <p class="text-xs text-muted">
                    {{ t('Every started minute of talk is taken from the wallet. Empty = package price.') }}
                </p>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('Human agent (₹/min)')" :error="rates.errors.minute_rate_human"
                        ><input
                            v-model="rates.minute_rate_human"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input"
                            :placeholder="String(admin.package_minute_human)"
                    /></Field>
                    <Field :label="t('AI agent (₹/min)')" :error="rates.errors.minute_rate_ai"
                        ><input
                            v-model="rates.minute_rate_ai"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input"
                            :placeholder="String(admin.package_minute_ai)"
                    /></Field>
                </div>
                <button class="btn-light w-full" :disabled="rates.processing">{{ t('Save') }}</button>
            </form>
            <Link
                :href="`/master/billing/create?admin=${admin.id}`"
                class="flex items-center gap-3 card p-5 hover:border-brand/40"
            >
                <Receipt class="size-5 text-brand" />
                <span
                    ><span class="block font-medium text-ink">{{ t('New bill') }}</span
                    ><span class="text-xs text-muted">{{
                        t('Renewal or wallet recharge, with GST and a payment link.')
                    }}</span></span
                >
            </Link>
            <form class="space-y-3 card p-5" @submit.prevent="addMoney">
                <p class="flex items-center gap-2 font-medium text-ink">
                    <Wallet class="size-4 text-brand" /> {{ t('Add money without a bill') }}
                </p>
                <Field
                    :label="t('Amount (₹)')"
                    :hint="t('Use a minus amount, e.g. -100, to correct a mistake.')"
                    :error="money.errors.amount"
                >
                    <input v-model="money.amount" type="number" step="0.01" class="input" required />
                </Field>
                <Field :label="t('Note')" :hint="t('e.g. UPI / bank reference')" :error="money.errors.note"
                    ><input v-model="money.note" class="input" maxlength="200" required
                /></Field>
                <button class="btn-primary w-full" :disabled="money.processing">{{ t('Update wallet') }}</button>
            </form>
        </div>

        <div class="space-y-5">
            <div class="overflow-hidden card">
                <WalletHistory :rows="transactions.data" />
                <Pagination :page="transactions" />
            </div>
            <div v-if="bills.length" class="divide-y card">
                <p class="flex items-center justify-between px-4 py-3 text-sm font-medium text-ink">
                    {{ t('Recharge bills') }}
                    <a href="/master/billing" class="text-xs text-brand">{{ t('All bills') }} →</a>
                </p>
                <div v-for="b in bills" :key="b.id" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <span class="flex-1"
                        ><b class="text-ink">{{ b.no }}</b>
                        <span class="text-xs text-muted">· {{ date(b.date) }}</span></span
                    >
                    <span class="tabular-nums">₹{{ number(b.amount) }} → ₹{{ number(b.total) }}</span>
                    <span
                        :class="
                            b.status === 'paid' ? 'pill-green' : b.status === 'cancelled' ? 'pill-grey' : 'pill-amber'
                        "
                        >{{
                            t(b.status === 'paid' ? 'Paid' : b.status === 'cancelled' ? 'Cancelled' : 'Not paid')
                        }}</span
                    >
                    <a :href="`/master/billing/bills/${b.id}/pdf`" target="_blank" class="btn-ghost btn-sm"
                        ><FileText class="size-4"
                    /></a>
                </div>
            </div>
        </div>
    </div>
</template>
