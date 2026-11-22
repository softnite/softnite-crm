<script setup lang="ts">
/** Agent app → Videos the partner shared with me. */
import { Head } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';

defineProps<{ videos: { id: number; title: string; size_mb: number; at: string; deleted_on: string }[] }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Videos')" />
    <h1 class="mb-4 text-2xl">{{ t('Videos') }}</h1>
    <div class="space-y-4">
        <div v-for="video in videos" :key="video.id" class="overflow-hidden card">
            <video
                :src="`/training-videos/${video.id}`"
                controls
                playsinline
                preload="metadata"
                class="w-full bg-black"
            />
            <div class="flex items-center gap-3 p-4">
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium text-ink">{{ video.title }}</p>
                    <p class="text-xs text-muted">
                        {{ date(video.at) }} · {{ video.size_mb }} MB ·
                        {{ t('Until :date', { date: date(video.deleted_on) }) }}
                    </p>
                </div>
                <a
                    :href="`/training-videos/${video.id}?download=1`"
                    class="btn-light btn-sm"
                    :aria-label="t('Download')"
                >
                    <Download class="size-4" />
                </a>
            </div>
        </div>
        <p v-if="!videos.length" class="card p-8 text-center text-sm text-muted">{{ t('No videos yet.') }}</p>
    </div>
</template>
