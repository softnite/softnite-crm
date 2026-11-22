<script setup lang="ts">
/** Partner: my invoices and documents (agreement, TDS certificates …). */
import { Head, router } from '@inertiajs/vue3';
import { FileText, Receipt } from '@lucide/vue';
import { reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const props = defineProps<{
    invoices: { id: number; number: string; date: string; period: string | null; total: string; status: string }[];
    documents: { id: number; type: string; title: string; period: string | null }[];
    documentTypes: Record<string, string>;
    filters: { month?: string; year?: string; type?: string };
}>();
const { t } = useT();

const filter = reactive({ month: '', year: '', type: '', ...props.filters });
const months = Array.from({ length: 12 }, (_, i) => new Date(2024, i, 1).toLocaleString('en-IN', { month: 'long' }));
const years = Array.from({ length: 6 }, (_, i) => new Date().getFullYear() - i);
const apply = () =>
    router.get('/partner/billing', Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), {
        preserveState: true,
        replace: true,
    });
</script>

<template>
    <Head :title="t('Bills & documents')" />
    <PageHeader :title="t('Bills & documents')" />
    <div class="mb-4 grid gap-2 sm:grid-cols-3">
        <select v-model="filter.month" class="input" :aria-label="t('Month')" @change="apply">
            <option value="">{{ t('All months') }}</option>
            <option v-for="(name, i) in months" :key="name" :value="i + 1">{{ name }}</option>
        </select>
        <select v-model="filter.year" class="input" :aria-label="t('Year')" @change="apply">
            <option value="">{{ t('All years') }}</option>
            <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
        </select>
        <select v-model="filter.type" class="input" :aria-label="t('Document')" @change="apply">
            <option value="">{{ t('All documents') }}</option>
            <option v-for="(name, type) in documentTypes" :key="type" :value="type">{{ t(name) }}</option>
        </select>
    </div>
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
