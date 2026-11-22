<script setup lang="ts">
/** Partner → Campaigns: make a campaign in a group; script and Q&A are written on the campaign's own page. */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Megaphone, Plus } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Campaign = {
    id: number;
    name: string;
    status: string;
    group: { name: string } | null;
    scripts: { language: string }[];
    leads_count: number;
    qualified_count: number;
};
defineProps<{ campaigns: Campaign[]; groups: { id: number; name: string }[] }>();
const { t } = useT();

const open = ref(false);
const form = useForm({ name: '', group_id: null as number | null, description: '', status: 'active' });
</script>

<template>
    <Head :title="t('Campaigns')" />
    <PageHeader :title="t('Campaigns')" :subtitle="t('Your calling campaigns with script and questions & answers.')">
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('New campaign') }}</button>
    </PageHeader>

    <div v-if="!campaigns.length" class="card">
        <EmptyState :title="t('No campaigns yet')" :icon="Megaphone" />
    </div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <Link
            v-for="c in campaigns"
            :key="c.id"
            :href="`/partner/campaigns/${c.id}`"
            class="card p-5 hover:border-brand/40"
        >
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-lg">{{ c.name }}</h2>
                <span class="pill-grey">{{ t(c.status) }}</span>
            </div>
            <p class="text-sm text-muted">{{ c.group?.name ?? '—' }}</p>
            <p class="mt-3 text-sm">
                {{ t(':count leads', { count: number(c.leads_count) }) }} ·
                {{ t(':count qualified', { count: number(c.qualified_count) }) }}
            </p>
            <p class="mt-1 text-xs text-muted">
                {{ t('Script in: :languages', { languages: c.scripts.map((s) => s.language).join(', ') || '—' }) }}
            </p>
        </Link>
    </div>

    <Modal :open="open" :title="t('New campaign')" @close="open = false">
        <form class="space-y-4" @submit.prevent="form.post('/partner/campaigns')">
            <Field :label="t('Group')" :error="form.errors.group_id">
                <select v-model="form.group_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                </select>
            </Field>
            <Field :label="t('Campaign name')" :error="form.errors.name">
                <input v-model="form.name" class="input" required maxlength="120" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Next') }}</button>
            </div>
        </form>
    </Modal>
</template>
