<script setup lang="ts">
/** Admin → Training: PDF, audio and video for chosen agents; one file per language. */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { FileText, GraduationCap, Music, Pencil, Plus, Trash2, Video } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type File_ = {
    id: number;
    language: string;
    kind: 'pdf' | 'audio' | 'video';
    name: string;
    size_mb: number;
    url: string;
};
type Training = {
    id: number;
    title: string;
    note: string | null;
    at: string;
    files: File_[];
    agent_ids: number[];
    agents: string[];
};
const props = defineProps<{
    trainings: Paginated<Training>;
    agents: { id: number; name: string; hint: string | null }[];
    maxMb: number;
    accept: string;
}>();
const { t } = useT();
const languages = computed(() => usePage().props.languages);
const languageName = (code: string) => languages.value.find((l) => l.code === code)?.name ?? code;
const icons = { pdf: FileText, audio: Music, video: Video };

const open = ref(false);
const editingId = ref<number | null>(null);
const editing = computed(() => props.trainings.data.find((training) => training.id === editingId.value) ?? null);
const details = useForm({ title: '', note: '', agent_ids: [] as number[], language: 'hi', file: null as File | null });
const extra = useForm({ language: 'en', file: null as File | null });
/** Empties the file box after an upload. */
const fileBox = ref(0);

function start(training: Training | null) {
    editingId.value = training?.id ?? null;
    details.reset();
    details.clearErrors();
    extra.reset();
    extra.clearErrors();
    if (training) {
        details.title = training.title;
        details.note = training.note ?? '';
        details.agent_ids = [...training.agent_ids];
    }
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) {
        details
            .transform(({ title, note, agent_ids }) => ({ title, note, agent_ids }))
            .put(`/admin/training/${editing.value.id}`, done);
    } else {
        details.transform((data) => data).post('/admin/training', { ...done, forceFormData: true });
    }
}

function addFile() {
    extra.post(`/admin/training/${editing.value?.id}/files`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            extra.reset('file');
            fileBox.value++;
        },
    });
}

function removeFile(file: File_) {
    if (confirm(t('Delete this file?'))) {
        router.delete(`/admin/training/${editing.value?.id}/files/${file.id}`, { preserveScroll: true });
    }
}

function remove(training: Training) {
    if (confirm(t('Delete this training and its files?'))) {
        router.delete(`/admin/training/${training.id}`, { preserveScroll: true });
    }
}

const chosenFile = (event: Event) => (event.target as HTMLInputElement).files?.[0] ?? null;
</script>

<template>
    <Head :title="t('Training')" />
    <PageHeader
        :title="t('Training')"
        :subtitle="t('PDF, audio and video for your agents. Only the agents you choose see it.')"
    >
        <button class="btn-primary" @click="start(null)"><Plus class="size-4" /> {{ t('Add training') }}</button>
    </PageHeader>

    <div v-if="!trainings.data.length" class="card">
        <EmptyState :title="t('No training yet.')" :icon="GraduationCap" />
    </div>
    <div class="grid gap-5 lg:grid-cols-2">
        <div v-for="training in trainings.data" :key="training.id" class="card p-5">
            <div class="flex items-start gap-2">
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg">{{ training.title }}</h2>
                    <p class="text-xs text-muted">{{ date(training.at) }}</p>
                </div>
                <button class="btn-light btn-sm" @click="start(training)">
                    <Pencil class="size-4" /> {{ t('Edit') }}
                </button>
                <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="remove(training)">
                    <Trash2 class="size-4" />
                </button>
            </div>
            <p v-if="training.note" class="mt-2 text-sm whitespace-pre-line">{{ training.note }}</p>
            <ul class="mt-3 space-y-1.5">
                <li v-for="file in training.files" :key="file.id" class="flex items-center gap-2 text-sm">
                    <component :is="icons[file.kind]" class="size-4 shrink-0 text-brand" />
                    <span class="pill-grey">{{ languageName(file.language) }}</span>
                    <a
                        :href="file.url"
                        target="_blank"
                        rel="noopener"
                        class="min-w-0 truncate text-ink hover:text-brand"
                    >
                        {{ file.name }}
                    </a>
                    <span class="ml-auto shrink-0 text-xs text-muted">{{ file.size_mb }} MB</span>
                </li>
            </ul>
            <p class="mt-3 border-t pt-3 text-sm">
                <span class="text-muted">{{ t('Agents') }}:</span>
                {{ training.agents.length ? training.agents.join(', ') : t('Nobody') }}
            </p>
        </div>
    </div>
    <Pagination :page="trainings" />

    <Modal :open="open" :title="editing ? editing.title : t('Add training')" @close="open = false">
        <!-- Files of an existing training: one more language, or one more kind -->
        <section v-if="editing" class="mb-6 rounded-2xl border p-4">
            <p class="mb-2 font-medium text-ink">{{ t('Files') }}</p>
            <ul class="mb-3 space-y-1">
                <li v-for="file in editing.files" :key="file.id" class="flex items-center gap-2 text-sm">
                    <component :is="icons[file.kind]" class="size-4 shrink-0 text-brand" />
                    <span class="pill-grey">{{ languageName(file.language) }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ file.name }}</span>
                    <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="removeFile(file)">
                        <Trash2 class="size-4" />
                    </button>
                </li>
            </ul>
            <form class="space-y-3" @submit.prevent="addFile">
                <Field :label="t('Language')" :error="extra.errors.language">
                    <select v-model="extra.language" class="input">
                        <option v-for="l in languages" :key="l.code" :value="l.code">
                            {{ l.name }} · {{ l.english }}
                        </option>
                    </select>
                </Field>
                <Field :label="t('PDF, audio or video (up to :mb MB)', { mb: maxMb })" :error="extra.errors.file">
                    <input
                        :key="fileBox"
                        type="file"
                        :accept="accept"
                        class="input"
                        required
                        @change="extra.file = chosenFile($event)"
                    />
                </Field>
                <p v-if="extra.progress" class="text-xs text-muted">{{ extra.progress.percentage }}%</p>
                <button class="btn-light" :disabled="extra.processing">
                    <Plus class="size-4" /> {{ t('Add file') }}
                </button>
            </form>
        </section>

        <!-- Tall enough for the open list of agents -->
        <form class="min-h-96 space-y-4" @submit.prevent="save">
            <Field :label="t('Title')" :error="details.errors.title">
                <input v-model="details.title" class="input" required maxlength="120" />
            </Field>
            <Field :label="t('Note (optional)')" :error="details.errors.note">
                <textarea v-model="details.note" class="input" rows="2" maxlength="500" />
            </Field>
            <template v-if="!editing">
                <Field :label="t('Language')" :error="details.errors.language">
                    <select v-model="details.language" class="input">
                        <option v-for="l in languages" :key="l.code" :value="l.code">
                            {{ l.name }} · {{ l.english }}
                        </option>
                    </select>
                </Field>
                <Field :label="t('PDF, audio or video (up to :mb MB)', { mb: maxMb })" :error="details.errors.file">
                    <input
                        type="file"
                        :accept="accept"
                        class="input"
                        required
                        @change="details.file = chosenFile($event)"
                    />
                </Field>
                <p class="text-xs text-muted">{{ t('Add the other languages after saving, with Edit.') }}</p>
            </template>
            <Field :label="t('Agents who see it')" :error="details.errors.agent_ids">
                <MultiSelect v-model="details.agent_ids" :options="agents" :placeholder="t('Choose…')" />
            </Field>
            <div class="flex gap-3 text-sm">
                <button type="button" class="text-brand" @click="details.agent_ids = agents.map((a) => a.id)">
                    {{ t('Choose all agents') }}
                </button>
                <button type="button" class="text-muted" @click="details.agent_ids = []">{{ t('Nobody') }}</button>
            </div>
            <p v-if="details.progress" class="text-xs text-muted">{{ details.progress.percentage }}%</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="details.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
