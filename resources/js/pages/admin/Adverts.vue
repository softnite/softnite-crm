<script setup lang="ts">
/** Admin → App banners: pictures and small videos on the agent app's home screen. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Image, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Advert = { id: number; title: string; kind: string; is_active: boolean; url: string };
defineProps<{ adverts: Advert[] }>();
const { t } = useT();

const open = ref(false);
const form = useForm({ title: '', file: null as File | null });

function save() {
    form.post('/admin/adverts', {
        forceFormData: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

function toggle(advert: Advert) {
    const data = { title: advert.title, is_active: !advert.is_active };
    router.put(`/admin/adverts/${advert.id}`, data, { preserveScroll: true });
}

function remove(advert: Advert) {
    if (confirm(t('Delete this banner?'))) {
        router.delete(`/admin/adverts/${advert.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('App banners')" />
    <PageHeader :title="t('App banners')" :subtitle="t('Agents see these at the top of their app.')">
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('Add banner') }}</button>
    </PageHeader>

    <div v-if="!adverts.length" class="card">
        <EmptyState :title="t('No banners yet')" :icon="Image" />
    </div>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="advert in adverts" :key="advert.id" class="overflow-hidden card">
            <video
                v-if="advert.kind === 'video'"
                :src="advert.url"
                controls
                preload="metadata"
                class="h-44 w-full bg-black"
            />
            <img v-else :src="advert.url" :alt="advert.title" class="h-44 w-full object-cover" />
            <div class="flex items-center gap-2 p-4">
                <p class="flex-1 truncate font-medium text-ink">{{ advert.title }}</p>
                <button :class="advert.is_active ? 'pill-green' : 'pill-grey'" @click="toggle(advert)">
                    {{ advert.is_active ? t('Shown') : t('Hidden') }}
                </button>
                <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="remove(advert)">
                    <Trash2 class="size-4" />
                </button>
            </div>
        </div>
    </div>

    <Modal :open="open" :title="t('Add banner')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Title')" :error="form.errors.title">
                <input v-model="form.title" class="input" required maxlength="120" />
            </Field>
            <Field :label="t('Picture or small video (up to 20 MB)')" :error="form.errors.file">
                <input
                    type="file"
                    accept="image/*,video/mp4,video/webm"
                    class="input"
                    required
                    @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
