/**
 * Notifications on this phone / browser when the app is closed (Web Push).
 *   syncPush()   after login: this device belongs to the person who is logged in now
 *   forgetPush() before log out: the next person must not get these notifications
 * On an iPhone it works only when the app was added to the home screen.
 */
import { requestJson } from '@/lib/http';

export type PushState = 'on' | 'off' | 'blocked' | 'unsupported';

const supported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

async function subscription(): Promise<PushSubscription | null> {
    const worker = supported() ? await navigator.serviceWorker.getRegistration() : undefined;

    return (await worker?.pushManager.getSubscription()) ?? null;
}

export async function pushState(): Promise<PushState> {
    if (!supported()) {
        return 'unsupported';
    }
    if (Notification.permission === 'denied') {
        return 'blocked';
    }

    return Notification.permission === 'granted' && (await subscription()) ? 'on' : 'off';
}

/** The server's public key as bytes, the form the browser wants. */
function bytes(key: string): Uint8Array<ArrayBuffer> {
    const text = atob(key.replace(/-/g, '+').replace(/_/g, '/'));
    const result = new Uint8Array(text.length);
    for (let i = 0; i < text.length; i++) {
        result[i] = text.charCodeAt(i);
    }

    return result;
}

/** Must be called from a button press (the browser asks the person). */
export async function turnPushOn(): Promise<PushState> {
    if (!supported()) {
        return 'unsupported';
    }
    if ((await Notification.requestPermission()) !== 'granted') {
        return pushState();
    }
    const key = await requestJson<{ key: string }>('/push/key');
    if (!key.ok) {
        return 'off';
    }
    try {
        const worker = await navigator.serviceWorker.ready;
        await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key.data.key) });
    } catch {
        return 'off';
    }
    await syncPush();

    return pushState();
}

export async function turnPushOff(): Promise<PushState> {
    const current = await subscription();
    if (current) {
        await requestJson('/push', 'DELETE', { endpoint: current.endpoint });
        await current.unsubscribe();
    }

    return pushState();
}

export async function syncPush(): Promise<void> {
    const current = await subscription();
    if (current) {
        await requestJson('/push', 'POST', current.toJSON());
    }
}

export async function forgetPush(): Promise<void> {
    const current = await subscription();
    if (current) {
        await requestJson('/push', 'DELETE', { endpoint: current.endpoint });
    }
}
