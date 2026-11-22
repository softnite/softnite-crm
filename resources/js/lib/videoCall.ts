/**
 * Video calls, browser to browser (WebRTC). One shared state for the whole app, used by
 * components/VideoCallHost.vue (the ringing pop-up and the call window) and by the chat's video button.
 *
 * How a call works:
 *   caller  : camera on → make an "offer" → POST /video/start/{user} → ask /video/{id} until "answer" comes
 *   callee  : /video/incoming shows the ring → Accept → camera on → make an "answer" → POST /video/{id}/answer
 *   both    : the browsers now talk directly; every 3 s ask /video/{id} to see if the other side hung up
 * The manager's browser records both voices + the other person's video in 5-second pieces and uploads them.
 */
import { reactive } from 'vue';
import { group, inGroupCall } from '@/lib/groupCall';
import { xsrf } from '@/lib/http';

type Phase = 'idle' | 'calling' | 'ringing' | 'connecting' | 'live' | 'ended';

export const video = reactive({
    phase: 'idle' as Phase,
    callId: null as number | null,
    otherName: '',
    message: '',
    muted: false,
    cameraOff: false,
    recording: false,
    startedAt: 0,
    localStream: null as MediaStream | null,
    remoteStream: null as MediaStream | null,
    incoming: null as { id: number; from: string; offer: string; record: boolean } | null,
});

let pc: RTCPeerConnection | null = null;
let poll: ReturnType<typeof setInterval> | undefined;
let recorder: MediaRecorder | null = null;
let audioContext: AudioContext | null = null;
let iceServers: RTCIceServer[] | null = null;
let seq = 0;
let uploadQueue: Promise<void> = Promise.resolve();

async function api<T>(url: string, body?: object | FormData): Promise<T> {
    const isForm = body instanceof FormData;
    const res = await fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrf(),
            ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
        },
        body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
    });
    if (!res.ok) {
        // 402 = video calls off or wallet empty: the server sends the reason to show.
        const reason =
            res.status === 402 ? ((await res.json().catch(() => ({}))) as { message?: string }).message : undefined;
        throw new Error(reason ?? String(res.status));
    }

    return (await res.json()) as T;
}

async function servers(): Promise<RTCIceServer[]> {
    iceServers ??= (await api<{ iceServers: RTCIceServer[] }>('/video/config')).iceServers;

    return iceServers;
}

async function openCamera(): Promise<MediaStream> {
    try {
        return await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480 }, audio: true });
    } catch {
        // No camera (or not allowed): try voice only.
        return await navigator.mediaDevices.getUserMedia({ audio: true });
    }
}

/** Collect all connection routes first, then send the whole note at once (simpler than sending them one by one). */
function waitForIce(conn: RTCPeerConnection): Promise<void> {
    return new Promise((resolve) => {
        if (conn.iceGatheringState === 'complete') {
            return resolve();
        }
        const done = () => conn.iceGatheringState === 'complete' && resolve();
        conn.addEventListener('icegatheringstatechange', done);
        setTimeout(resolve, 4000);
    });
}

async function makeConnection(): Promise<RTCPeerConnection> {
    const conn = new RTCPeerConnection({ iceServers: await servers() });
    video.localStream?.getTracks().forEach((track) => conn.addTrack(track, video.localStream as MediaStream));
    video.remoteStream = new MediaStream();
    conn.ontrack = (e) => e.streams[0]?.getTracks().forEach((t) => video.remoteStream?.addTrack(t));
    conn.onconnectionstatechange = () => {
        if (conn.connectionState === 'connected' && video.phase !== 'live') {
            video.phase = 'live';
            video.startedAt = Date.now();
        }
        if (conn.connectionState === 'failed') {
            void hangUp('The connection failed. Check the internet and try again.');
        }
    };

    return conn;
}

export async function startCall(userId: number, name: string): Promise<void> {
    if ((video.phase !== 'idle' && video.phase !== 'ended') || inGroupCall()) {
        return;
    }
    Object.assign(video, {
        phase: 'calling',
        otherName: name,
        message: '',
        muted: false,
        cameraOff: false,
        callId: null,
    });
    try {
        video.localStream = await openCamera();
        pc = await makeConnection();
        await pc.setLocalDescription(await pc.createOffer());
        await waitForIce(pc);
        const started = await api<{ id: number; record: boolean }>(`/video/start/${userId}`, {
            offer: pc.localDescription?.sdp,
        });
        video.callId = started.id;
        watch(started.record, true);
    } catch (e) {
        // A plain Error with words comes from our server (video off / wallet low); camera problems are DOMExceptions.
        const reason = e instanceof Error && e.name === 'Error' && !/^\d+$/.test(e.message) ? e.message : null;
        await hangUp(reason ?? 'Could not start the call. Allow the camera and microphone and try again.');
    }
}

export async function acceptCall(): Promise<void> {
    const call = video.incoming;
    if (!call) {
        return;
    }
    video.incoming = null;
    Object.assign(video, {
        phase: 'connecting',
        otherName: call.from,
        message: '',
        callId: call.id,
        muted: false,
        cameraOff: false,
    });
    try {
        video.localStream = await openCamera();
        pc = await makeConnection();
        await pc.setRemoteDescription({ type: 'offer', sdp: call.offer });
        await pc.setLocalDescription(await pc.createAnswer());
        await waitForIce(pc);
        await api(`/video/${call.id}/answer`, { answer: pc.localDescription?.sdp });
        watch(call.record, false);
    } catch {
        await hangUp('Could not join the call.');
    }
}

export async function declineCall(): Promise<void> {
    const call = video.incoming;
    video.incoming = null;
    if (call) {
        await api(`/video/${call.id}/end`, {}).catch(() => undefined);
    }
}

/** Ask the server how the call is going: answered? ended by the other side? */
function watch(record: boolean, isCaller: boolean) {
    clearInterval(poll);
    let answered = !isCaller;
    poll = setInterval(
        async () => {
            if (!video.callId) {
                return;
            }
            try {
                const s = await api<{ status: string; reason: string | null; answer: string | null }>(
                    `/video/${video.callId}`,
                );
                if (!answered && s.status === 'active' && s.answer && pc) {
                    answered = true;
                    video.phase = 'connecting';
                    await pc.setRemoteDescription({ type: 'answer', sdp: s.answer });
                }
                if (answered && record && !recorder && video.phase === 'live') {
                    startRecording();
                }
                const why: Record<string, string> = {
                    declined: 'The call was declined.',
                    missed: 'No answer.',
                    ended: 'The call has ended.',
                };
                if (why[s.status]) {
                    await hangUp(
                        s.reason === 'wallet' ? 'The call stopped: the wallet balance is used up.' : why[s.status],
                        false,
                    );
                }
            } catch {
                // a short network problem — try again on the next tick
            }
        },
        isCaller ? 1500 : 3000,
    );
}

/** Record both voices and the other person's video, upload every 5 seconds in order. */
function startRecording() {
    if (!video.remoteStream || typeof MediaRecorder === 'undefined') {
        return;
    }
    audioContext = new AudioContext();
    const mix = audioContext.createMediaStreamDestination();
    for (const stream of [video.localStream, video.remoteStream]) {
        if (stream?.getAudioTracks().length) {
            audioContext.createMediaStreamSource(stream).connect(mix);
        }
    }
    const tracks = [...video.remoteStream.getVideoTracks(), ...mix.stream.getAudioTracks()];
    const type = ['video/webm;codecs=vp8,opus', 'video/webm'].find((t) => MediaRecorder.isTypeSupported(t));
    recorder = new MediaRecorder(new MediaStream(tracks), { mimeType: type, videoBitsPerSecond: 500_000 });
    seq = 0;
    const callId = video.callId;
    recorder.ondataavailable = (e) => {
        if (!e.data.size || !callId) {
            return;
        }
        const form = new FormData();
        form.append('seq', String(seq++));
        form.append('chunk', e.data, 'part.webm');
        uploadQueue = uploadQueue.then(() =>
            api(`/video/${callId}/chunk`, form)
                .then(() => undefined)
                .catch(() => undefined),
        );
    };
    recorder.start(5000);
    video.recording = true;
}

export async function hangUp(message = 'The call has ended.', tellServer = true): Promise<void> {
    clearInterval(poll);
    const id = video.callId;
    if (recorder && recorder.state !== 'inactive') {
        recorder.stop(); // sends the last piece
    }
    recorder = null;
    void audioContext?.close();
    audioContext = null;
    pc?.close();
    pc = null;
    video.localStream?.getTracks().forEach((t) => t.stop());
    Object.assign(video, {
        localStream: null,
        remoteStream: null,
        phase: 'ended',
        message,
        recording: false,
        callId: null,
    });
    if (tellServer && id) {
        await api(`/video/${id}/end`, {}).catch(() => undefined);
    }
    setTimeout(() => {
        if (video.phase === 'ended') {
            video.phase = 'idle';
        }
    }, 3000);
}

export function toggleMute() {
    video.muted = !video.muted;
    video.localStream?.getAudioTracks().forEach((t) => (t.enabled = !video.muted));
}

export function toggleCamera() {
    video.cameraOff = !video.cameraOff;
    video.localStream?.getVideoTracks().forEach((t) => (t.enabled = !video.cameraOff));
}

/** Ask every few seconds whether someone is calling this user (only while not already in a call). */
export function listenForCalls(): () => void {
    const timer = setInterval(async () => {
        if ((video.phase !== 'idle' && video.phase !== 'ended') || inGroupCall()) {
            return;
        }
        try {
            const data = await api<{
                call: { id: number; from: string; offer: string; record: boolean } | null;
                group: { id: number; title: string; from: string } | null;
            }>('/video/incoming');
            video.incoming = data.call;
            group.invitation = data.group;
        } catch {
            // offline for a moment
        }
    }, 4000);

    return () => clearInterval(timer);
}
