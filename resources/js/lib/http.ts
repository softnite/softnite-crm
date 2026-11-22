/** Small JSON requests from a screen (chat, live calls, recordings): the answer, or the server's message. */

export function xsrf(): string {
    const cookie = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));

    return decodeURIComponent(cookie?.split('=')[1] ?? '');
}

export type Answer<T> = { ok: true; data: T } | { ok: false; message: string | null };

export async function requestJson<T>(
    url: string,
    method: 'GET' | 'POST' | 'DELETE' = 'GET',
    body?: unknown,
): Promise<Answer<T>> {
    try {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const data = await response.json().catch(() => null);

        return response.ok ? { ok: true, data: data as T } : { ok: false, message: data?.message ?? null };
    } catch {
        return { ok: false, message: null }; // no internet for a moment
    }
}
