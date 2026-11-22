<script setup lang="ts">
/** One person in a group video call: picture (or first letter), name, microphone, and their voice. */
import { MicOff } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import type { Tile } from '@/lib/groupCall';
import { useT } from '@/lib/i18n';

const props = defineProps<{ tile: Tile }>();
const { t } = useT();
const picture = ref<HTMLVideoElement | null>(null);
const voice = ref<HTMLAudioElement | null>(null);

/** Connects a track to its element, and disconnects the old one. */
watch(
    [() => props.tile.video, picture],
    ([track, element], [oldTrack]) => {
        oldTrack?.detach();
        if (track && element) {
            track.attach(element);
        }
    },
    { flush: 'post' },
);
watch(
    [() => props.tile.audio, voice],
    ([track, element], [oldTrack]) => {
        oldTrack?.detach();
        if (track && element) {
            track.attach(element);
        }
    },
    { flush: 'post', immediate: true },
);
onBeforeUnmount(() => {
    props.tile.video?.detach();
    props.tile.audio?.detach();
});
</script>

<template>
    <div
        class="relative grid min-h-0 place-items-center overflow-hidden rounded-2xl bg-gray-800 ring-2"
        :class="tile.isSpeaking ? 'ring-ok' : 'ring-transparent'"
    >
        <video
            v-show="tile.video"
            ref="picture"
            autoplay
            playsinline
            muted
            class="size-full object-cover"
            :class="tile.isMe && '-scale-x-100'"
        />
        <span v-if="!tile.video" class="grid size-20 place-items-center rounded-full bg-brand text-3xl">
            {{ tile.name.charAt(0) }}
        </span>
        <audio v-if="!tile.isMe" ref="voice" autoplay />
        <p class="absolute bottom-2 left-2 flex items-center gap-1.5 rounded-full bg-black/60 px-3 py-1 text-xs">
            <MicOff v-if="!tile.micOn" class="size-3.5 text-brand" />
            {{ tile.isMe ? t('You') : tile.name }}
        </p>
    </div>
</template>
