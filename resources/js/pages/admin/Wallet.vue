<script setup lang="ts">
/** Admin: wallet balance, paid services and history. Softnite adds money after payment. */
import { Head } from '@inertiajs/vue3';
import { Video } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import WalletHistory from '@/components/WalletHistory.vue';
import type { WalletRow } from '@/components/WalletHistory.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

defineProps<{ balance: number; videoEnabled: boolean; videoRate: number; transactions: Paginated<WalletRow> }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Wallet')" />
    <PageHeader :title="t('Wallet')" :subtitle="t('To add money, pay Softnite and share the payment reference.')" />

    <div class="mb-5 grid gap-4 sm:grid-cols-2">
        <StatCard :label="t('Balance')" :value="`₹${number(balance)}`" :tone="balance < videoRate * 10 ? 'amber' : 'green'" :hint="balance < videoRate * 10 ? t('Balance is low') : undefined" />
        <div class="card flex items-center gap-3 p-5">
            <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"><Video class="size-5" /></span>
            <div>
                <p class="font-medium text-ink">{{ t('Video calls') }}</p>
                <p class="text-sm text-muted">{{ videoEnabled ? t('On · ₹:rate per minute', { rate: videoRate }) : t('Not switched on. Ask Softnite to switch it on.') }}</p>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <WalletHistory :rows="transactions.data" />
        <Pagination :page="transactions" />
    </div>
</template>
