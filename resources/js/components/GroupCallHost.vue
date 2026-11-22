<script setup lang="ts">
/**
 * Lives in the app frames, beside VideoCallHost. Shows the invitation to a group video call and the call window.
 * All call logic is in lib/groupCall.ts.
 */
import { Mic, MicOff, Phone, PhoneOff, UsersRound, Video, VideoOff } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import GroupCallTile from '@/components/GroupCallTile.vue';
import {
    declineGroupCall,
    group,
    joinGroupCall,
    leaveGroupCall,
    tiles,
    toggleGroupCamera,
    toggleGroupMic,
} from '@/lib/groupCall';
import { useT } from '@/lib/i18n';

const { t } = useT();
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;

const open = computed(() => group.phase !== 'idle');
const status = computed(() => {
    if (group.phase === 'connecting') {
        return t('Connecting…');
    }
    if (group.phase === 'ended') {
        return t(group.message);
    }
    const seconds = Math.max(0, Math.floor((now.value - group.startedAt) / 1000));

    return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
});
/** 1 person fills the window, 2 share it, up to 4 in two columns, more in three (two on a phone). */
const columns = computed(() => {
    const count = tiles.value.length;

    return count <= 1 ? '' : count === 2 ? 'sm:grid-cols-2' : count <= 4 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3';
});

onMounted(() => (clock = setInterval(() => (now.value = Date.now()), 1000)));
onBeforeUnmount(() => clearInterval(clock));
</script>

<template>
    <!-- Invitation -->
    <div
        v-if="group.invitation && !open"
        class="fixed inset-x-0 top-4 z-50 mx-auto w-[min(92vw,24rem)] rounded-3xl bg-white p-5 shadow-2xl ring-1 ring-black/5"
    >
        <div class="flex items-center gap-3">
            <span class="grid size-12 animate-pulse place-items-center rounded-full bg-brand text-white">
                <UsersRound class="size-6" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium text-ink">{{ group.invitation.title }}</p>
                <p class="text-sm text-muted">
                    {{ t('Group video call') }} · {{ t('from :name', { name: group.invitation.from }) }}
                </p>
            </div>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button class="btn-light" @click="declineGroupCall"><PhoneOff class="size-4" /> {{ t('Decline') }}</button>
            <button
                class="btn-primary !bg-ok"
                @click="group.invitation && joinGroupCall(group.invitation.id, group.invitation.title)"
            >
                <Phone class="size-4" /> {{ t('Join') }}
            </button>
        </div>
    </div>

    <!-- The call -->
    <div v-if="open" class="fixed inset-0 z-50 flex flex-col bg-gray-950 text-white">
        <div
            class="flex items-center justify-between px-5 py-4"
            style="padding-top: max(1rem, env(safe-area-inset-top))"
        >
            <div class="min-w-0">
                <p class="truncate font-medium">{{ group.title }}</p>
                <p class="text-sm text-white/70 tabular-nums">{{ status }}</p>
            </div>
            <span class="flex items-center gap-1.5 text-sm text-white/70">
                <UsersRound class="size-4" /> {{ tiles.length }}
            </span>
        </div>
        <div class="grid min-h-0 flex-1 auto-rows-fr gap-2 px-3" :class="columns">
            <GroupCallTile v-for="tile in tiles" :key="tile.id" :tile="tile" />
            <p v-if="tiles.length === 1 && group.phase === 'live'" class="p-4 text-center text-sm text-white/70">
                {{ t('Waiting for the others…') }}
            </p>
        </div>
        <div class="flex justify-center gap-4 py-5" style="padding-bottom: max(1.25rem, env(safe-area-inset-bottom))">
            <button
                class="grid size-14 place-items-center rounded-full bg-white/15"
                :aria-label="t('Microphone')"
                @click="toggleGroupMic"
            >
                <Mic v-if="group.micOn" class="size-6" /><MicOff v-else class="size-6" />
            </button>
            <button
                class="grid size-14 place-items-center rounded-full bg-white/15"
                :aria-label="t('Camera')"
                @click="toggleGroupCamera"
            >
                <Video v-if="group.cameraOn" class="size-6" /><VideoOff v-else class="size-6" />
            </button>
            <button
                class="grid size-14 place-items-center rounded-full bg-brand disabled:opacity-50"
                :aria-label="t('Hang up')"
                :disabled="group.phase === 'ended'"
                @click="leaveGroupCall"
            >
                <PhoneOff class="size-6" />
            </button>
        </div>
    </div>
</template>
