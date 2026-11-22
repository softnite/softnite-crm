<script setup lang="ts">
/** Partner: my invoices and documents (agreement, TDS certificates …). */
import { Head } from '@inertiajs/vue3';
import { FileText, Receipt } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

defineProps<{
    invoices: { id: number; number: string; date: string; period: string | null; total: string; status: string }[];
    documents: { id: number; type: string; title: string; period: string | null }[];
    documentTypes: Record<string, string>;
}>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Bills & documents')" />
    <PageHeader :title="t('Bills & documents')" />
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="overflow-hidden card">
            <div class="border-b px-5 py-4">
                <h2 class="text-lg">{{ t('Invoices') }}</h2>
            </div>
            <EmptyState v-if="!invoices.length" :title="t('No invoices yet')" :icon="Receipt" />
            <ul class="divide-y">
                <li v-for="i in invoices" :key="i.id">
                    <a
                        :href="`/partner/invoices/${i.id}`"
                        target="_blank"
                        class="flex items-center gap-3 px-5 py-3 hover:bg-brand-soft/30"
                    >
                        <div class="flex-1">
                            <p class="font-medium text-ink">{{ i.number }}</p>
                            <p class="text-xs text-muted">{{ date(i.date) }} · {{ i.period }}</p>
                        </div>
                        <span class="font-medium tabular-nums">₹{{ number(Math.round(Number(i.total))) }}</span>
                        <span :class="i.status === 'paid' ? 'pill-green' : 'pill-amber'">{{
                            i.status === 'paid' ? t('Paid') : t('Not paid')
                        }}</span>
                    </a>
                </li>
            </ul>
        </div>
        <div class="overflow-hidden card">
            <div class="border-b px-5 py-4">
                <h2 class="text-lg">{{ t('Documents') }}</h2>
            </div>
            <EmptyState v-if="!documents.length" :title="t('No documents yet')" :icon="FileText" />
            <ul class="divide-y">
                <li v-for="d in documents" :key="d.id">
                    <a :href="`/documents/${d.id}`" class="flex items-center gap-3 px-5 py-3 hover:bg-brand-soft/30">
                        <FileText class="size-5 text-brand" />
                        <div class="flex-1">
                            <p class="text-ink">{{ d.title }}</p>
                            <p class="text-xs text-muted">
                                {{ t(documentTypes[d.type] ?? d.type) }} {{ d.period ? `· ${d.period}` : '' }}
                            </p>
                        </div>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</template>
