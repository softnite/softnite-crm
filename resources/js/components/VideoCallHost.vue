<script setup lang="ts">
/**
 * Lives in both app frames (Admin panel and agent app). Shows:
 *   - the ringing pop-up when someone video-calls this user (Accept / Decline)
 *   - the call window (other person big, me small, mute / camera / hang up buttons)
 * All call logic is in lib/videoCall.ts.
 */
import { Mic, MicOff, Phone, PhoneOff, Video, VideoOff } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useT } from '@/lib/i18n';
import { acceptCall, declineCall, hangUp, listenForCalls, toggleCamera, toggleMute, video } from '@/lib/videoCall';

const { t } = useT();
const remoteEl = ref<HTMLVideoElement | null>(null);
const localEl = ref<HTMLVideoElement | null>(null);
const now = ref(Date.now());
let stop: (() => void) | undefined;
let clock: ReturnType<typeof setInterval> | undefined;

const open = computed(() => video.phase !== 'idle');
const timer = computed(() => {
    const s = video.startedAt ? Math.max(0, Math.floor((now.value - video.startedAt) / 1000)) : 0;

    return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
});
const statusText = computed(
    () =>
        ({
            calling: t('Calling…'),
            connecting: t('Connecting…'),
            live: timer.value,
            ended: t(video.message),
            idle: '',
            ringing: '',
        })[video.phase],
);

watch(
    () => [video.remoteStream, video.localStream, remoteEl.value, localEl.value],
    () => {
        if (remoteEl.value && remoteEl.value.srcObject !== video.remoteStream) {
            remoteEl.value.srcObject = video.remoteStream;
        }
        if (localEl.value && localEl.value.srcObject !== video.localStream) {
            localEl.value.srcObject = video.localStream;
        }
    },
);

onMounted(() => {
    stop = listenForCalls();
    clock = setInterval(() => (now.value = Date.now()), 1000);
});
onBeforeUnmount(() => {
    stop?.();
    clearInterval(clock);
});
</script>

<template>
    <!-- Someone is calling -->
    <div
        v-if="video.incoming && !open"
        class="fixed inset-x-0 top-4 z-50 mx-auto w-[min(92vw,24rem)] rounded-3xl bg-white p-5 shadow-2xl ring-1 ring-black/5"
    >
        <div class="flex items-center gap-3">
            <span class="grid size-12 animate-pulse place-items-center rounded-full bg-brand text-white"
                ><Video class="size-6"
            /></span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium text-ink">{{ video.incoming.from }}</p>
                <p class="text-sm text-muted">{{ t('Video call') }}</p>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button class="btn-light" @click="declineCall"><PhoneOff class="size-4" /> {{ t('Decline') }}</button>
            <button class="btn-primary !bg-ok" @click="acceptCall"><Phone class="size-4" /> {{ t('Accept') }}</button>
        </div>
    </div>

    <!-- The call window -->
    <div v-if="open" class="fixed inset-0 z-50 flex flex-col bg-gray-950 text-white">
        <div
            class="flex items-center justify-between px-5 py-4"
            style="padding-top: max(1rem, env(safe-area-inset-top))"
        >
            <div>
                <p class="font-medium">{{ video.otherName }}</p>
                <p class="text-sm text-white/70 tabular-nums">{{ statusText }}</p>
            </div>
            <span v-if="video.recording" class="flex items-center gap-1.5 rounded-full bg-brand px-3 py-1 text-xs"
                ><span class="size-2 animate-pulse rounded-full bg-white" /> {{ t('Recording') }}</span
            >
        </div>
        <div class="relative flex-1 overflow-hidden">
            <video ref="remoteEl" autoplay playsinline class="size-full object-contain" />
            <p v-if="video.phase !== 'live'" class="absolute inset-0 grid place-items-center text-lg text-white/70">
                {{ statusText }}
            </p>
            <video
                ref="localEl"
                autoplay
                playsinline
                muted
                class="absolute right-4 bottom-4 w-28 rounded-2xl border border-white/20 bg-black object-cover sm:w-44"
            />
        </div>
        <div class="flex justify-center gap-4 py-5" style="padding-bottom: max(1.25rem, env(safe-area-inset-bottom))">
            <button
                class="grid size-14 place-items-center rounded-full bg-white/15"
                :aria-label="t('Microphone')"
                @click="toggleMute"
            >
                <MicOff v-if="video.muted" class="size-6" /><Mic v-else class="size-6" />
            </button>
            <button
                class="grid size-14 place-items-center rounded-full bg-white/15"
                :aria-label="t('Camera')"
                @click="toggleCamera"
            >
                <VideoOff v-if="video.cameraOff" class="size-6" /><Video v-else class="size-6" />
            </button>
            <button
                class="grid size-14 place-items-center rounded-full bg-brand disabled:opacity-50"
                :aria-label="t('Hang up')"
                :disabled="video.phase === 'ended'"
                @click="hangUp()"
            >
                <PhoneOff class="size-6" />
            </button>
        </div>
    </div>
</template>
