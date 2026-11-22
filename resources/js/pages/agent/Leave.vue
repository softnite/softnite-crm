<script setup lang="ts">
/** Agent: ask for leave and see the answer. A pending request can be cancelled. */
import { Head, router, useForm } from '@inertiajs/vue3';
import Field from '@/components/Field.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type LeaveRow = {
    id: number;
    from: string;
    to: string;
    days: number;
    kind: string;
    reason: string;
    status: string;
    note: string | null;
};
defineProps<{ leaves: Paginated<LeaveRow>; kinds: Record<string, string> }>();
const { t } = useT();
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ from_date: today, to_date: today, kind: 'paid', reason: '' });
const pills: Record<string, string> = {
    pending: 'pill-amber',
    approved: 'pill-green',
    rejected: 'pill-red',
    cancelled: 'pill-grey',
};

function send() {
    form.post('/agent/leave', { preserveScroll: true, onSuccess: () => form.reset('reason') });
}
</script>

<template>
    <Head :title="t('Leave')" />
    <h1 class="mb-4 text-2xl">{{ t('Leave') }}</h1>

    <form class="space-y-3 card p-4" @submit.prevent="send">
        <div class="grid grid-cols-2 gap-3">
            <Field :label="t('From')" :error="form.errors.from_date"
                ><input v-model="form.from_date" type="date" :min="today" class="input"
            /></Field>
            <Field :label="t('To')" :error="form.errors.to_date"
                ><input v-model="form.to_date" type="date" :min="form.from_date" class="input"
            /></Field>
        </div>
        <Field :label="t('Type')"
            ><select v-model="form.kind" class="input">
                <option v-for="(label, key) in kinds" :key="key" :value="key">{{ t(label) }}</option>
            </select></Field
        >
        <Field :label="t('Reason')" :error="form.errors.reason">
            <textarea v-model="form.reason" rows="2" class="input" maxlength="500" />
        </Field>
        <button class="btn-primary w-full" :disabled="form.processing || !form.reason.trim()">
            {{ t('Ask for leave') }}
        </button>
    </form>

    <h2 class="mt-6 mb-2 px-1 text-sm text-muted">{{ t('My requests') }}</h2>
    <div class="divide-y card">
        <div v-for="l in leaves.data" :key="l.id" class="px-4 py-3">
            <div class="flex items-center justify-between gap-2">
                <p class="font-medium text-ink">
                    {{ date(l.from) }} – {{ date(l.to) }}
                    <span class="text-xs text-muted">· {{ t(':count days', { count: l.days }) }}</span>
                </p>
                <span :class="pills[l.status]">{{ t(l.status.charAt(0).toUpperCase() + l.status.slice(1)) }}</span>
            </div>
            <p class="mt-1 text-sm text-body">{{ t(kinds[l.kind] ?? l.kind) }} · {{ l.reason }}</p>
            <p v-if="l.note" class="mt-1 text-xs text-muted">{{ t('Reply') }}: {{ l.note }}</p>
            <button
                v-if="l.status === 'pending'"
                class="mt-1 btn-ghost btn-sm"
                @click="router.post(`/agent/leave/${l.id}/cancel`, {}, { preserveScroll: true })"
            >
                {{ t('Cancel request') }}
            </button>
        </div>
        <p v-if="!leaves.data.length" class="px-4 py-8 text-center text-sm text-muted">{{ t('No leave requests.') }}</p>
    </div>
</template>
