/**
 * Group video calls through LiveKit. One shared state for the whole app, used by components/GroupCallHost.vue (the
 * invitation and the call window) and by the buttons in Chat.
 *
 *   startGroupCall()  POST /group-video → join      joinGroupCall()  POST /group-video/{id}/join → pass → connect
 *   every 20 seconds  POST /group-video/{id}/seen   (still here; has the call ended?)
 * The LiveKit library is big, so it is loaded only when somebody joins a call.
 */
import type { Participant, Room, Track } from 'livekit-client';
import { markRaw, reactive, shallowRef } from 'vue';
import { requestJson } from '@/lib/http';

export type Tile = {
    id: string;
    name: string;
    isMe: boolean;
    isSpeaking: boolean;
    micOn: boolean;
    video: Track | null;
    audio: Track | null;
};
type Invitation = { id: number; title: string; from: string };

export const group = reactive({
    phase: 'idle' as 'idle' | 'connecting' | 'live' | 'ended',
    callId: null as number | null,
    title: '',
    message: '',
    micOn: true,
    cameraOn: true,
    startedAt: 0,
    invitation: null as Invitation | null,
});
/** The people in the call; replaced as a whole on every change. */
export const tiles = shallowRef<Tile[]>([]);

const SEEN_EVERY_MS = 20_000;
let room: Room | null = null;
let seenTimer: ReturnType<typeof setInterval> | undefined;

export const inGroupCall = () => group.phase === 'connecting' || group.phase === 'live';

/** who = a chat group, or chosen people */
export async function startGroupCall(who: { group_id: number } | { user_ids: number[] }): Promise<string | null> {
    if (inGroupCall()) {
        return null;
    }
    const answer = await requestJson<{ id: number; title: string }>('/group-video', 'POST', who);
    if (!answer.ok) {
        return answer.message ?? 'Could not start the call.';
    }
    void joinGroupCall(answer.data.id, answer.data.title);

    return null;
}

export async function joinGroupCall(id: number, title: string): Promise<void> {
    group.invitation = null;
    Object.assign(group, { phase: 'connecting', callId: id, title, message: '', micOn: true, cameraOn: true });
    const pass = await requestJson<{ url: string; token: string }>(`/group-video/${id}/join`, 'POST', {});
    if (!pass.ok) {
        return finish(pass.message ?? 'Could not join the call.', false);
    }
    try {
        await connect(pass.data.url, pass.data.token);
        group.phase = 'live';
        group.startedAt = Date.now();
        seenTimer = setInterval(tellServer, SEEN_EVERY_MS);
    } catch {
        await finish('The connection failed. Check the internet and try again.', true);
    }
}

async function connect(url: string, token: string): Promise<void> {
    const { Room, RoomEvent } = await import('livekit-client');
    const current = markRaw(new Room({ adaptiveStream: true, dynacast: true }));
    room = current;
    const changes = [
        RoomEvent.ParticipantConnected,
        RoomEvent.ParticipantDisconnected,
        RoomEvent.TrackSubscribed,
        RoomEvent.TrackUnsubscribed,
        RoomEvent.TrackMuted,
        RoomEvent.TrackUnmuted,
        RoomEvent.LocalTrackPublished,
        RoomEvent.LocalTrackUnpublished,
        RoomEvent.ActiveSpeakersChanged,
    ] as const;
    changes.forEach((event) => current.on(event, showPeople));
    current.on(RoomEvent.Disconnected, () => {
        if (room === current) {
            void finish('The call has ended.', true);
        }
    });
    await current.connect(url, token);
    await openCamera(current);
    showPeople();
}

async function openCamera(current: Room): Promise<void> {
    try {
        await current.localParticipant.enableCameraAndMicrophone();
    } catch {
        // No camera (or not allowed): voice only; without a microphone the person can still listen.
        group.cameraOn = false;
        try {
            await current.localParticipant.setMicrophoneEnabled(true);
        } catch {
            group.micOn = false;
        }
    }
}

function tileOf(person: Participant, isMe: boolean): Tile {
    const tracks = [...person.trackPublications.values()];
    const camera = tracks.find((t) => t.source === 'camera' && !t.isMuted)?.track ?? null;
    const voice = tracks.find((t) => t.source === 'microphone')?.track ?? null;

    return {
        id: person.identity,
        name: person.name || person.identity,
        isMe,
        isSpeaking: person.isSpeaking,
        micOn: person.isMicrophoneEnabled,
        video: camera ? markRaw(camera) : null,
        audio: voice && !isMe ? markRaw(voice) : null, // nobody hears their own voice
    };
}

function showPeople() {
    if (!room) {
        return;
    }
    tiles.value = [
        tileOf(room.localParticipant, true),
        ...[...room.remoteParticipants.values()].map((person) => tileOf(person, false)),
    ];
}

async function tellServer() {
    const answer = await requestJson<{ open: boolean; reason: string | null }>(
        `/group-video/${group.callId}/seen`,
        'POST',
        {},
    );
    if (answer.ok && !answer.data.open) {
        const isWallet = answer.data.reason === 'wallet';
        await finish(isWallet ? 'The call stopped: the wallet balance is used up.' : 'The call has ended.', false);
    }
}

export async function toggleGroupMic() {
    group.micOn = !group.micOn;
    await room?.localParticipant.setMicrophoneEnabled(group.micOn).catch(() => (group.micOn = false));
}

export async function toggleGroupCamera() {
    group.cameraOn = !group.cameraOn;
    await room?.localParticipant.setCameraEnabled(group.cameraOn).catch(() => (group.cameraOn = false));
    showPeople();
}

export const leaveGroupCall = () => finish('The call has ended.', true);

export async function declineGroupCall() {
    const call = group.invitation;
    group.invitation = null;
    if (call) {
        await requestJson(`/group-video/${call.id}/decline`, 'POST', {});
    }
}

async function finish(message: string, tell: boolean): Promise<void> {
    clearInterval(seenTimer);
    const [current, id] = [room, group.callId];
    room = null;
    tiles.value = [];
    Object.assign(group, { phase: 'ended', message, callId: null });
    await current?.disconnect();
    if (tell && id) {
        await requestJson(`/group-video/${id}/leave`, 'POST', {});
    }
    setTimeout(() => {
        if (group.phase === 'ended') {
            group.phase = 'idle';
        }
    }, 3000);
}
