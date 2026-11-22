<script setup lang="ts">
/** Partner → Videos: upload, choose the agents who may watch, take the access back, delete. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2, Upload, Video } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Row = {
    id: number;
    title: string;
    size_mb: number;
    at: string;
    deleted_on: string;
    agent_ids: number[];
    agents: string[];
};
const props = defineProps<{
    videos: Row[];
    agents: { id: number; name: string; hint: string | null }[];
    keepDays: number;
    maxMb: number;
}>();
const { t } = useT();

const open = ref(false);
const editing = ref<Row | null>(null);
const form = useForm({ title: '', file: null as File | null, agent_ids: [] as number[] });

function start(row: Row | null) {
    editing.value = row;
    form.clearErrors();
    form.title = row?.title ?? '';
    form.file = null;
    form.agent_ids = row ? [...row.agent_ids] : props.agents.map((agent) => agent.id);
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) {
        form.put(`/partner/videos/${editing.value.id}`, done);
    } else {
        form.post('/partner/videos', { ...done, forceFormData: true });
    }
}

function remove(row: Row) {
    if (confirm(t('Delete this video?'))) {
        router.delete(`/partner/videos/${row.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Videos')" />
    <PageHeader
        :title="t('Videos')"
        :subtitle="t('Videos for your agents. Each one is deleted after :days days.', { days: keepDays })"
    >
        <button class="btn-primary" @click="start(null)"><Upload class="size-4" /> {{ t('Upload video') }}</button>
    </PageHeader>

    <div v-if="!videos.length" class="card">
        <EmptyState :title="t('No videos yet.')" :icon="Video" />
    </div>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="video in videos" :key="video.id" class="overflow-hidden card">
            <video
                :src="`/training-videos/${video.id}`"
                controls
                preload="metadata"
                class="aspect-video w-full bg-black"
            />
            <div class="p-4">
                <p class="font-medium text-ink">{{ video.title }}</p>
                <p class="text-xs text-muted">
                    {{ date(video.at) }} · {{ video.size_mb }} MB ·
                    {{ t('Until :date', { date: date(video.deleted_on) }) }}
                </p>
                <p class="mt-2 text-sm">
                    {{ video.agents.length ? video.agents.join(', ') : t('Nobody can watch it now') }}
                </p>
                <div class="mt-3 flex gap-2">
                    <button class="btn-light btn-sm" @click="start(video)">
                        <Pencil class="size-4" /> {{ t('Who can watch') }}
                    </button>
                    <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="remove(video)">
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </div>
        </div>
    </div>

    <Modal :open="open" :title="editing ? editing.title : t('Upload video')" @close="open = false">
        <!-- Tall enough for the open list of agents -->
        <form class="min-h-96 space-y-4" @submit.prevent="save">
            <Field :label="t('Title')" :error="form.errors.title">
                <input v-model="form.title" class="input" required maxlength="120" />
            </Field>
            <Field v-if="!editing" :label="t('Video (MP4, up to :mb MB)', { mb: maxMb })" :error="form.errors.file">
                <input
                    type="file"
                    accept="video/mp4,video/webm,video/quicktime"
                    class="input"
                    required
                    @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <Field :label="t('Agents who can watch')" :error="form.errors.agent_ids">
                <MultiSelect v-model="form.agent_ids" :options="agents" :placeholder="t('Nobody')" />
            </Field>
            <p v-if="form.progress" class="text-xs text-muted">{{ form.progress.percentage }}%</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
