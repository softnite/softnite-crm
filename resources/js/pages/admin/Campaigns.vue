<script setup lang="ts">
/** List of campaigns with their progress; create a new one. */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Megaphone, Plus } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number, statusPill } from '@/lib/format';

type Campaign = { id: number; name: string; status: string; description: string | null; group: { name: string } | null; scripts: { language: string }[]; leads_count: number; open_leads_count: number; qualified_count: number };
defineProps<{ campaigns: Campaign[]; groups: { id: number; name: string }[] }>();

const open = ref(false);
const form = useForm({ name: '', group_id: null as number | null, description: '', status: 'active' });

function create() {
    form.post('/admin/campaigns');
}

function progress(c: Campaign): number {
    return c.leads_count ? Math.round(((c.leads_count - c.open_leads_count) * 100) / c.leads_count) : 0;
}
</script>

<template>
    <Head title="Campaigns" />
    <PageHeader title="Campaigns" subtitle="A calling job with a script and answers in each language.">
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> New campaign</button>
    </PageHeader>

    <div v-if="!campaigns.length" class="card">
        <EmptyState title="No campaigns yet" text="Create one, write the script in Hindi / English / any language, then upload its leads." :icon="Megaphone">
            <button class="btn-primary" @click="open = true"><Plus class="size-4" /> New campaign</button>
        </EmptyState>
    </div>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <Link v-for="c in campaigns" :key="c.id" :href="`/admin/campaigns/${c.id}`" class="card group flex flex-col p-5 transition hover:-translate-y-0.5 hover:shadow-[var(--shadow-lift)]">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-lg group-hover:text-brand">{{ c.name }}</h2>
                <span :class="statusPill(c.status)">{{ c.status }}</span>
            </div>
            <p class="mt-1 line-clamp-2 text-sm text-muted">{{ c.description || (c.group ? `Group: ${c.group.name}` : 'All agents') }}</p>
            <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-gray-50 py-2"><p class="text-lg font-medium text-ink tabular-nums">{{ number(c.leads_count) }}</p><p class="text-[11px] text-muted">Leads</p></div>
                <div class="rounded-xl bg-gray-50 py-2"><p class="text-lg font-medium text-ink tabular-nums">{{ number(c.open_leads_count) }}</p><p class="text-[11px] text-muted">Open</p></div>
                <div class="rounded-xl bg-ok-soft py-2"><p class="text-lg font-medium text-ok tabular-nums">{{ number(c.qualified_count) }}</p><p class="text-[11px] text-ok">Qualified</p></div>
            </div>
            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand" :style="{ width: `${progress(c)}%` }" /></div>
            <div class="mt-3 flex flex-wrap gap-1">
                <span v-for="s in c.scripts" :key="s.language" class="pill-grey uppercase">{{ s.language }}</span>
                <span v-if="!c.scripts.length" class="pill-amber">No script yet</span>
            </div>
        </Link>
    </div>

    <Modal :open="open" title="New campaign" @close="open = false">
        <form class="space-y-4" @submit.prevent="create">
            <Field label="Name" :error="form.errors.name"><input v-model="form.name" class="input" placeholder="Diwali offer — old customers" required /></Field>
            <Field label="Leads go to" hint="Agents of this group get its leads">
                <select v-model="form.group_id" class="input"><option :value="null">All agents</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
            </Field>
            <Field label="Notes for agents"><textarea v-model="form.description" class="input" rows="3" /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="open = false">Cancel</button><button class="btn-primary" :disabled="form.processing">Create</button></div>
        </form>
    </Modal>
</template>
