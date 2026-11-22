<script setup lang="ts">
/** Admin → Incoming calls: the audio a customer hears on hold and during a transfer (incoming and outgoing calls). */
import { router } from '@inertiajs/vue3';
import { Music } from '@lucide/vue';
import { ref, watch } from 'vue';
import FlowAudio from '@/components/FlowAudio.vue';
import { useT } from '@/lib/i18n';

const props = defineProps<{ path: string | null }>();
const { t } = useT();
const audio = ref(props.path);

watch(audio, (path) => router.put('/admin/call-flows/hold-music', { path }, { preserveScroll: true }));
</script>

<template>
    <div class="flex flex-wrap items-center gap-4 card p-5">
        <Music class="size-6 shrink-0 text-brand" />
        <div class="min-w-60 flex-1">
            <p class="font-medium text-ink">{{ t('Hold music') }}</p>
            <p class="text-xs text-muted">
                {{
                    t(
                        'Plays when an agent puts an incoming or outgoing call on hold, and while a call is transferred to another agent.',
                    )
                }}
            </p>
        </div>
        <FlowAudio v-model="audio" />
    </div>
</template>
