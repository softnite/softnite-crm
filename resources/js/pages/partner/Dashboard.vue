<script setup lang="ts">
/** Partner home: results of each of my campaigns, and upload more leads into a campaign. */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LifeBuoy, Megaphone, Receipt, Upload } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Campaign = {
    id: number;
    name: string;
    status: string;
    leads_count: number;
    open_count: number;
    qualified_count: number;
    not_interested_count: number;
};
defineProps<{ campaigns: Campaign[]; openTickets: number; unpaid: number }>();
const { t } = useT();

const uploadTo = ref<Campaign | null>(null);
const upload = useForm({ file: null as File | null });

function send() {
    upload.post(`/partner/campaigns/${uploadTo.value?.id}/upload`, {
        forceFormData: true,
        onSuccess: () => {
            uploadTo.value = null;
            upload.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('Dashboard')" />
    <PageHeader :title="t('Your campaigns')" :subtitle="t('Live results of the calling we do for you.')">
        <Link href="/partner/tickets" class="btn-primary"
            ><LifeBuoy class="size-4" /> {{ t('Ask for something') }}</Link
        >
    </PageHeader>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard :label="t('Campaigns')" :value="campaigns.length" :icon="Megaphone" />
        <StatCard
            :label="t('Qualified leads')"
            :value="number(campaigns.reduce((s, c) => s + c.qualified_count, 0))"
            tone="green"
        />
        <StatCard :label="t('Open tickets')" :value="openTickets" :icon="LifeBuoy" tone="amber" />
        <StatCard :label="t('Amount due')" :value="`₹${number(Math.round(unpaid))}`" :icon="Receipt" tone="blue" />
    </div>

    <div v-if="!campaigns.length" class="card">
        <EmptyState
            :title="t('No campaigns yet')"
            :text="t('Open a ticket to start your first campaign.')"
            :icon="Megaphone"
        />
    </div>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="c in campaigns" :key="c.id" class="card p-5">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-lg">{{ c.name }}</h2>
                <span class="pill-grey">{{ c.status }}</span>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 text-center">
                <div class="rounded-xl bg-gray-50 py-2">
                    <p class="text-lg font-medium text-ink">{{ number(c.leads_count) }}</p>
                    <p class="text-[11px] text-muted">{{ t('Leads') }}</p>
                </div>
                <div class="rounded-xl bg-gray-50 py-2">
                    <p class="text-lg font-medium text-ink">{{ number(c.open_count) }}</p>
                    <p class="text-[11px] text-muted">{{ t('Still calling') }}</p>
                </div>
                <div class="rounded-xl bg-ok-soft py-2">
                    <p class="text-lg font-medium text-ok">{{ number(c.qualified_count) }}</p>
                    <p class="text-[11px] text-ok">{{ t('Qualified') }}</p>
                </div>
                <div class="rounded-xl bg-brand-soft py-2">
                    <p class="text-lg font-medium text-brand">{{ number(c.not_interested_count) }}</p>
                    <p class="text-[11px] text-brand">{{ t('Not interested') }}</p>
                </div>
            </div>
            <button class="mt-4 btn-light w-full btn-sm" @click="uploadTo = c">
                <Upload class="size-4" /> {{ t('Upload leads') }}
            </button>
        </div>
    </div>

    <Modal
        :open="!!uploadTo"
        :title="t('Upload leads to :name', { name: uploadTo?.name ?? '' })"
        @close="uploadTo = null"
    >
        <form class="space-y-4" @submit.prevent="send">
            <input
                type="file"
                accept=".xlsx,.xls,.csv"
                class="input"
                required
                @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
            />
            <p class="text-xs text-muted">{{ t('Columns: name, mobile, email, state, city, language') }}</p>
            <p v-if="upload.errors.file" class="text-xs text-brand">{{ upload.errors.file }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="uploadTo = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="!upload.file || upload.processing">{{ t('Upload') }}</button>
            </div>
        </form>
    </Modal>
</template>
