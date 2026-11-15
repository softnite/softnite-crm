<script setup lang="ts">
/**
 * Admin: wallet balance, paid services and history.
 * "Add money online" pays Softnite with Razorpay (lib/razorpay.ts); the server checks the payment and adds the money.
 */
import { Head, router } from '@inertiajs/vue3';
import { CreditCard, Video } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { payWithRazorpay } from '@/lib/razorpay';
import type { Paginated } from '@/types';

type Payment = { id: number; amount: number; status: string; at: string; ref: string | null };
const props = defineProps<{
    balance: number; videoEnabled: boolean; videoRate: number; transactions: Paginated<WalletRow>;
    payments: Payment[]; online: { enabled: boolean; min: number; max: number };
}>();
const { t } = useT();
const amount = ref<number>(Math.max(props.online.min, 1000));
const busy = ref(false);
const error = ref('');
const pills: Record<string, string> = { paid: 'pill-green', created: 'pill-amber', failed: 'pill-red' };
const labels: Record<string, string> = { paid: 'Paid', created: 'Not completed', failed: 'Failed' };

function xsrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}

async function post<T>(url: string, body: object): Promise<T> {
    const res = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(data.message ?? t('Something went wrong. Please try again.'));
    }

    return data as T;
}

async function addMoney() {
    error.value = '';
    busy.value = true;
    try {
        const order = await post<Parameters<typeof payWithRazorpay>[0]>('/admin/wallet/pay', { amount: amount.value });
        const answer = await payWithRazorpay(order);
        await post('/admin/wallet/confirm', answer);
        router.reload();
    } catch (e) {
        const message = e instanceof Error ? e.message : '';
        if (message !== 'closed') {
            error.value = t(message);
        }
        router.reload({ only: ['payments'] });
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head :title="t('Wallet')" />
    <PageHeader :title="t('Wallet')" :subtitle="t('Prepaid balance for paid services like video calls.')" />

    <div class="mb-5 grid gap-4 lg:grid-cols-3">
        <StatCard :label="t('Balance')" :value="`₹${number(balance)}`" :tone="balance < videoRate * 10 ? 'amber' : 'green'" :hint="balance < videoRate * 10 ? t('Balance is low') : undefined" />
        <div class="card flex items-center gap-3 p-5">
            <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"><Video class="size-5" /></span>
            <div>
                <p class="font-medium text-ink">{{ t('Video calls') }}</p>
                <p class="text-sm text-muted">{{ videoEnabled ? t('On · ₹:rate per minute', { rate: videoRate }) : t('Not switched on. Ask Softnite to switch it on.') }}</p>
            </div>
        </div>

        <!-- Add money online -->
        <form class="card space-y-3 p-5" @submit.prevent="addMoney">
            <p class="flex items-center gap-2 font-medium text-ink"><CreditCard class="size-4 text-brand" /> {{ t('Add money online') }}</p>
            <template v-if="online.enabled">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <span class="absolute top-1/2 left-3 -translate-y-1/2 text-muted">₹</span>
                        <input v-model.number="amount" type="number" :min="online.min" :max="online.max" step="1" class="input pl-7" required />
                    </div>
                    <button class="btn-primary" :disabled="busy || amount < online.min || amount > online.max">{{ busy ? t('Please wait…') : t('Pay') }}</button>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button v-for="a in [500, 1000, 2000, 5000]" :key="a" type="button" class="btn-light btn-sm" @click="amount = a">₹{{ number(a) }}</button>
                </div>
                <p class="text-xs text-muted">{{ t('UPI, card or net banking through Razorpay. From ₹:min to ₹:max.', { min: number(online.min), max: number(online.max) }) }}</p>
                <p v-if="error" class="text-sm text-brand">{{ error }}</p>
            </template>
            <p v-else class="text-sm text-muted">{{ t('To add money, pay Softnite and share the payment reference.') }}</p>
        </form>
    </div>

    <div class="card overflow-hidden">
        <WalletHistory :rows="transactions.data" />
        <Pagination :page="transactions" />
    </div>

    <template v-if="payments.length">
        <h2 class="mt-6 mb-2 px-1 text-sm text-muted">{{ t('Online payments') }}</h2>
        <div class="card divide-y">
            <div v-for="p in payments" :key="p.id" class="flex items-center gap-3 px-4 py-3 text-sm">
                <span class="flex-1 text-xs text-muted">{{ dateTime(p.at) }} <span v-if="p.ref">· {{ p.ref }}</span></span>
                <span class="font-medium tabular-nums">₹{{ number(p.amount) }}</span>
                <span :class="pills[p.status]">{{ t(labels[p.status] ?? p.status) }}</span>
            </div>
        </div>
    </template>
</template>
