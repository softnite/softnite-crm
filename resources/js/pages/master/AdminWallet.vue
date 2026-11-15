<script setup lang="ts">
/**
 * Master Admin: one Admin's wallet.
 *   left   switch video calls on / off and set ₹ per minute; add money (or a minus amount to correct a mistake)
 *   right  every credit and debit with the balance after it
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Video, Wallet } from '@lucide/vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

const props = defineProps<{
    admin: { id: string; company_name: string; balance: number; video_enabled: boolean; video_rate_per_minute: number };
    transactions: Paginated<WalletRow>;
    payments: { id: number; amount: number; status: string; at: string; ref: string | null }[];
}>();
const { t } = useT();

const video = useForm({ video_enabled: props.admin.video_enabled, video_rate_per_minute: props.admin.video_rate_per_minute });
const money = useForm({ amount: '' as number | string, note: '' });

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

            <form class="card space-y-3 p-5" @submit.prevent="addMoney">
                <p class="flex items-center gap-2 font-medium text-ink"><Wallet class="size-4 text-brand" /> {{ t('Add money') }}</p>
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
            <div v-if="payments.length" class="card divide-y">
                <p class="px-4 py-3 text-sm font-medium text-ink">{{ t('Online payments') }}</p>
                <div v-for="p in payments" :key="p.id" class="flex items-center gap-3 px-4 py-2.5 text-sm">
                    <span class="flex-1 text-xs text-muted">{{ dateTime(p.at) }} <span v-if="p.ref">· {{ p.ref }}</span></span>
                    <span class="font-medium tabular-nums">₹{{ number(p.amount) }}</span>
                    <span :class="p.status === 'paid' ? 'pill-green' : p.status === 'failed' ? 'pill-red' : 'pill-amber'">{{ t(p.status === 'paid' ? 'Paid' : p.status === 'failed' ? 'Failed' : 'Not completed') }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
