<script setup lang="ts">
/** Public website: edit pages (title + text). */
import { Head, useForm } from '@inertiajs/vue3';
import { ExternalLink, FilePlus2, Pencil } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Page = { id: number; slug: string; title: string; body: string | null; is_published: boolean; sort: number };

const props = defineProps<{ pages: Page[]; siteUrl: string }>();
const { t } = useT();

const open = ref(false);
const form = useForm({ id: null as number | null, slug: '', title: '', body: '', is_published: true, sort: 0 });

function edit(p?: Page) {
    form.defaults({
        id: p?.id ?? null,
        slug: p?.slug ?? (props.pages.length ? '' : 'home'),
        title: p?.title ?? '',
        body: p?.body ?? '',
        is_published: p?.is_published ?? true,
        sort: p?.sort ?? props.pages.length,
    });
    form.reset();
    open.value = true;
}

function save() {
    form.post('/admin/website/pages', { onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Head :title="t('Website')" />
    <PageHeader
        :title="t('Website')"
        :subtitle="t('Your public pages. Registrations from it are in New registrations.')"
    >
        <a :href="siteUrl" target="_blank" class="btn-light"><ExternalLink class="size-4" /> {{ t('Open website') }}</a>
        <button class="btn-primary" @click="edit()"><FilePlus2 class="size-4" /> {{ t('New page') }}</button>
    </PageHeader>

    <div class="grid gap-6">
        <div class="overflow-hidden card">
            <div class="border-b px-5 py-4">
                <h2 class="text-lg">{{ t('Pages') }}</h2>
                <p class="text-xs text-muted">{{ siteUrl }}</p>
            </div>
            <EmptyState v-if="!pages.length" :title="t('No pages yet')" :text="t('Make a page called home first.')" />
            <ul class="divide-y">
                <li v-for="p in pages" :key="p.id" class="flex items-center gap-3 px-5 py-3">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-ink">{{ p.title }}</p>
                        <p class="text-xs text-muted">/{{ p.slug }}</p>
                    </div>
                    <span :class="p.is_published ? 'pill-green' : 'pill-grey'">{{
                        p.is_published ? t('Live') : t('Hidden')
                    }}</span>
                    <button class="btn-ghost btn-sm" @click="edit(p)"><Pencil class="size-4" /></button>
                </li>
            </ul>
        </div>
    </div>

    <Modal :open="open" :title="form.id ? t('Edit page') : t('New page')" wide @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-3">
                <Field class="sm:col-span-2" :label="t('Title')" :error="form.errors.title"
                    ><input v-model="form.title" class="input" required
                /></Field>
                <Field :label="t('Address (slug)')" :hint="t('home, services, about …')" :error="form.errors.slug"
                    ><input v-model="form.slug" class="input" required
                /></Field>
            </div>
            <Field :label="t('Text')" :hint="t('Leave an empty line between paragraphs.')">
                <textarea v-model="form.body" class="min-h-64 input leading-relaxed" />
            </Field>
            <div class="flex flex-wrap items-center gap-4">
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="form.is_published" type="checkbox" class="size-4 accent-brand" />
                    {{ t('Show on website') }}</label
                >
                <Field :label="t('Order in menu')"
                    ><input v-model.number="form.sort" type="number" min="0" class="input w-24"
                /></Field>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
