<script setup lang="ts">
/** Notices: write a message for all agents or one group. Shows how many agents have read each one. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type NoticeRow = {
    id: number;
    title: string;
    body: string;
    important: boolean;
    group: string | null;
    by: string | null;
    at: string;
    read: number;
};
defineProps<{ notices: Paginated<NoticeRow>; groups: { id: number; name: string }[]; agentCount: number }>();
const { t } = useT();
const form = useForm({ title: '', body: '', group_id: null as number | null, is_important: false });

function send() {
    form.post('/admin/notices', { preserveScroll: true, onSuccess: () => form.reset() });
}

function remove(n: NoticeRow) {
    if (confirm(t('Delete this notice?'))) {
        router.delete(`/admin/notices/${n.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Notices')" />
    <PageHeader :title="t('Notices')" :subtitle="t('Announcements that agents see in their app.')" />

    <div class="grid gap-5 lg:grid-cols-[22rem_1fr]">
        <form class="h-fit space-y-3 card p-5" @submit.prevent="send">
            <Field :label="t('Title')" :error="form.errors.title"
                ><input v-model="form.title" class="input" maxlength="150"
            /></Field>
            <Field :label="t('Message')" :error="form.errors.body">
                <textarea v-model="form.body" rows="5" class="input" maxlength="5000" />
            </Field>
            <Field :label="t('Send to')">
                <select v-model="form.group_id" class="input">
                    <option :value="null">{{ t('All agents') }}</option>
                    <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
            </Field>
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.is_important" type="checkbox" class="size-4 accent-brand" />
                {{ t('Important (shown on top in red)') }}</label
            >
            <button class="btn-primary w-full" :disabled="form.processing">{{ t('Send notice') }}</button>
        </form>

        <div class="space-y-3">
            <div v-for="n in notices.data" :key="n.id" class="card p-4" :class="n.important && 'border-brand/40'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-medium text-ink">
                            <span v-if="n.important" class="mr-1 pill-red">{{ t('Important') }}</span
                            >{{ n.title }}
                        </p>
                        <p class="text-xs text-muted">
                            {{ n.group ?? t('All agents') }} · {{ n.by }} · {{ dateTime(n.at) }} ·
                            {{ t(':read of :total read', { read: n.read, total: agentCount }) }}
                        </p>
                    </div>
                    <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="remove(n)">
                        <Trash2 class="size-4" />
                    </button>
                </div>
                <p class="mt-2 text-sm whitespace-pre-line text-body">{{ n.body }}</p>
            </div>
            <p v-if="!notices.data.length" class="card p-10 text-center text-muted">{{ t('No notices yet.') }}</p>
            <Pagination :page="notices" />
        </div>
    </div>
</template>
