<script setup lang="ts">
/** Agent app → Training: PDF, audio and video the Admin gave me, in the language I pick. */
import { Head, usePage } from '@inertiajs/vue3';
import { Download, FileText } from '@lucide/vue';
import { reactive } from 'vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';

type File = {
    id: number;
    language: string;
    kind: 'pdf' | 'audio' | 'video';
    name: string;
    size_mb: number;
    url: string;
};
type Training = { id: number; title: string; note: string | null; at: string; files: File[] };
const props = defineProps<{ trainings: Training[]; myLanguages: string[] }>();
const { t } = useT();

const languageName = (code: string) => usePage().props.languages.find((l) => l.code === code)?.name ?? code;
const languagesOf = (training: Training) => [...new Set(training.files.map((file) => file.language))];

/** My language when the training has it, else the first one it has. */
const chosen = reactive<Record<number, string>>({});
const languageFor = (training: Training) => {
    const available = languagesOf(training);

    return chosen[training.id] ?? props.myLanguages.find((code) => available.includes(code)) ?? available[0];
};
const filesFor = (training: Training) => training.files.filter((file) => file.language === languageFor(training));
</script>

<template>
    <Head :title="t('Training')" />
    <h1 class="mb-4 text-2xl">{{ t('Training') }}</h1>
    <div class="space-y-4">
        <article v-for="training in trainings" :key="training.id" class="card p-4">
            <h2 class="text-lg">{{ training.title }}</h2>
            <p class="text-xs text-muted">{{ date(training.at) }}</p>
            <p v-if="training.note" class="mt-2 text-sm whitespace-pre-line">{{ training.note }}</p>

            <div v-if="languagesOf(training).length > 1" class="mt-3 flex flex-wrap gap-2">
                <button
                    v-for="code in languagesOf(training)"
                    :key="code"
                    class="btn-sm"
                    :class="code === languageFor(training) ? 'btn-primary' : 'btn-light'"
                    @click="chosen[training.id] = code"
                >
                    {{ languageName(code) }}
                </button>
            </div>

            <div v-for="file in filesFor(training)" :key="file.id" class="mt-3 rounded-2xl border p-3">
                <video
                    v-if="file.kind === 'video'"
                    :src="file.url"
                    controls
                    playsinline
                    preload="metadata"
                    class="mb-2 w-full rounded-xl bg-black"
                />
                <audio v-else-if="file.kind === 'audio'" :src="file.url" controls preload="none" class="mb-2 w-full" />
                <a v-else :href="file.url" target="_blank" rel="noopener" class="mb-2 btn-light w-full">
                    <FileText class="size-4" /> {{ t('Read PDF') }}
                </a>
                <div class="flex items-center gap-2 text-xs text-muted">
                    <span class="min-w-0 flex-1 truncate">{{ file.name }} · {{ file.size_mb }} MB</span>
                    <a :href="`${file.url}?download=1`" class="btn-ghost btn-sm" :aria-label="t('Download')">
                        <Download class="size-4" />
                    </a>
                </div>
            </div>
        </article>
        <p v-if="!trainings.length" class="card p-8 text-center text-sm text-muted">{{ t('No training yet.') }}</p>
    </div>
</template>
