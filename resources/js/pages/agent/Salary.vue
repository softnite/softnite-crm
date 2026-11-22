<script setup lang="ts">
/** Agent: my salary slips and my documents (TDS certificates …), plus a link to change my password. */
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CalendarRange, ChevronRight, FileText, KeyRound, Wallet } from '@lucide/vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

defineProps<{
    payslips: { id: number; month: string; gross: string; net: string; status: string }[];
    documents: { id: number; type: string; title: string; period: string | null }[];
    documentTypes: Record<string, string>;
}>();
const { t } = useT();
const page = usePage();
const monthName = (m: string) => new Date(`${m}-01`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
</script>

<template>
    <Head :title="t('Salary')" />
    <h1 class="mb-4 text-2xl">{{ t('Salary') }}</h1>

    <div class="divide-y card">
        <a
            v-for="s in payslips"
            :key="s.id"
            :href="`/payslips/${s.id}`"
            target="_blank"
            class="flex items-center gap-3 px-4 py-3"
        >
            <span class="grid size-10 place-items-center rounded-full bg-brand-soft text-brand"
                ><Wallet class="size-5"
            /></span>
            <div class="flex-1">
                <p class="font-medium text-ink">{{ monthName(s.month) }}</p>
                <p class="text-xs text-muted">{{ s.status === 'paid' ? t('Paid') : t('Not paid yet') }}</p>
            </div>
            <span class="font-medium tabular-nums">₹{{ number(Math.round(Number(s.net))) }}</span>
            <ChevronRight class="size-4 text-muted" />
        </a>
        <p v-if="!payslips.length" class="px-4 py-8 text-center text-sm text-muted">{{ t('No salary slips yet.') }}</p>
    </div>

    <h2 class="mt-6 mb-2 px-1 text-sm text-muted">{{ t('Documents') }}</h2>
    <div class="divide-y card">
        <a v-for="d in documents" :key="d.id" :href="`/documents/${d.id}`" class="flex items-center gap-3 px-4 py-3">
            <FileText class="size-5 text-brand" />
            <div class="flex-1">
                <p class="text-ink">{{ d.title }}</p>
                <p class="text-xs text-muted">
                    {{ t(documentTypes[d.type] ?? d.type) }} {{ d.period ? `· ${d.period}` : '' }}
                </p>
            </div>
        </a>
        <p v-if="!documents.length" class="px-4 py-6 text-center text-sm text-muted">{{ t('No documents yet') }}</p>
    </div>

    <Link :href="`/salary-statement/${page.props.auth.user?.id}`" class="mt-6 flex items-center gap-3 card px-4 py-3">
        <CalendarRange class="size-5 text-brand" /><span class="flex-1 text-ink">{{
            t('Yearly salary statement')
        }}</span
        ><ChevronRight class="size-4 text-muted" />
    </Link>
    <Link href="/account" class="mt-3 flex items-center gap-3 card px-4 py-3">
        <KeyRound class="size-5 text-brand" /><span class="flex-1 text-ink">{{ t('Change password') }}</span
        ><ChevronRight class="size-4 text-muted" />
    </Link>
</template>
