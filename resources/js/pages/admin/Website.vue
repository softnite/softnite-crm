<script setup lang="ts">
/** Public website: edit pages (title + text) and see "join us" signups from it. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ExternalLink, FilePlus2, Pencil, UserPlus } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Page = { id: number; slug: string; title: string; body: string | null; is_published: boolean; sort: number };
type Signup = { id: number; type: string; name: string; mobile: string; email: string | null; city: string | null; company: string | null; languages: string[] | null; message: string | null; status: string; created_at: string };

const props = defineProps<{ pages: Page[]; signups: Signup[]; siteUrl: string }>();
const { t } = useT();

const open = ref(false);
const form = useForm({ id: null as number | null, slug: '', title: '', body: '', is_published: true, sort: 0 });

function edit(p?: Page) {
    form.defaults({ id: p?.id ?? null, slug: p?.slug ?? (props.pages.length ? '' : 'home'), title: p?.title ?? '', body: p?.body ?? '', is_published: p?.is_published ?? true, sort: p?.sort ?? props.pages.length });
    form.reset();
    open.value = true;
}

function save() {
    form.post('/admin/website/pages', { onSuccess: () => (open.value = false) });
}

function setStatus(s: Signup, status: string) {
    router.put(`/admin/website/signups/${s.id}`, { status }, { preserveScroll: true });
}

const statusPill: Record<string, string> = { new: 'pill-blue', approved: 'pill-green', rejected: 'pill-grey' };
</script>

<template>
    <Head :title="t('Website')" />
    <PageHeader :title="t('Website')" :subtitle="t('Your public pages and the join-us form.')">
        <a :href="siteUrl" target="_blank" class="btn-light"><ExternalLink class="size-4" /> {{ t('Open website') }}</a>
        <button class="btn-primary" @click="edit()"><FilePlus2 class="size-4" /> {{ t('New page') }}</button>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="border-b px-5 py-4"><h2 class="text-lg">{{ t('Pages') }}</h2><p class="text-xs text-muted">{{ siteUrl }}</p></div>
            <EmptyState v-if="!pages.length" :title="t('No pages yet')" :text="t('Make a page called home first.')" />
            <ul class="divide-y">
                <li v-for="p in pages" :key="p.id" class="flex items-center gap-3 px-5 py-3">
                    <div class="min-w-0 flex-1"><p class="font-medium text-ink">{{ p.title }}</p><p class="text-xs text-muted">/{{ p.slug }}</p></div>
                    <span :class="p.is_published ? 'pill-green' : 'pill-grey'">{{ p.is_published ? t('Live') : t('Hidden') }}</span>
                    <button class="btn-ghost btn-sm" @click="edit(p)"><Pencil class="size-4" /></button>
                </li>
            </ul>
        </div>

        <div class="card overflow-hidden lg:col-span-3">
            <div class="border-b px-5 py-4"><h2 class="text-lg">{{ t('Join requests') }}</h2></div>
            <EmptyState v-if="!signups.length" :title="t('No join requests yet')" :icon="UserPlus" />
            <ul class="divide-y">
                <li v-for="s in signups" :key="s.id" class="px-5 py-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span :class="s.type === 'agent' ? 'pill-blue' : 'pill-red'">{{ s.type === 'agent' ? t('Agent') : t('Partner') }}</span>
                        <span class="font-medium text-ink">{{ s.name }}</span>
                        <span class="text-sm tabular-nums">{{ s.mobile }}</span>
                        <span class="ml-auto" :class="statusPill[s.status]">{{ s.status === 'new' ? t('New') : s.status === 'approved' ? t('Approved') : t('Rejected') }}</span>
                    </div>
                    <p class="mt-1 text-xs text-muted">{{ [s.company, s.city, s.email, (s.languages ?? []).join(', ')].filter(Boolean).join(' · ') }} · {{ dateTime(s.created_at) }}</p>
                    <p v-if="s.message" class="mt-1 text-sm">{{ s.message }}</p>
                    <div v-if="s.status === 'new'" class="mt-2 flex gap-2">
                        <button class="btn-light btn-sm" @click="setStatus(s, 'approved')">{{ t('Approve') }}</button>
                        <button class="btn-ghost btn-sm" @click="setStatus(s, 'rejected')">{{ t('Reject') }}</button>
                    </div>
                </li>
            </ul>
        </div>
    </div>

    <Modal :open="open" :title="form.id ? t('Edit page') : t('New page')" wide @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-3">
                <Field class="sm:col-span-2" :label="t('Title')" :error="form.errors.title"><input v-model="form.title" class="input" required /></Field>
                <Field :label="t('Address (slug)')" :hint="t('home, services, about …')" :error="form.errors.slug"><input v-model="form.slug" class="input" required /></Field>
            </div>
            <Field :label="t('Text')" :hint="t('Leave an empty line between paragraphs.')"><textarea v-model="form.body" class="input min-h-64 leading-relaxed" /></Field>
            <div class="flex flex-wrap items-center gap-4">
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_published" type="checkbox" class="size-4 accent-brand" /> {{ t('Show on website') }}</label>
                <Field :label="t('Order in menu')"><input v-model.number="form.sort" type="number" min="0" class="input w-24" /></Field>
            </div>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button></div>
        </form>
    </Modal>
</template>
