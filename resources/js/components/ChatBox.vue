<script setup lang="ts">
/**
 * Chat screen of the agent app, the Admin panel and the partner portal.
 *   left   people you can chat with, newest conversation first, with unread counts
 *   right  the messages with the chosen person + a box to type
 * Every 4 seconds it asks the server for new messages (no websocket server needed).
 * On a phone only one side shows at a time. The camera button starts a video call (lib/videoCall.ts).
 */
import { ArrowLeft, Send, Video } from '@lucide/vue';
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { dateTime } from '@/lib/format';
import { startGroupCall } from '@/lib/groupCall';
import { xsrf } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { startCall } from '@/lib/videoCall';

export type ChatContact = {
    id: number;
    group: boolean;
    name: string;
    role: string;
    code: string | null;
    status: string | null;
    unread: number;
    last_at: string;
};
type ChatMessage = { id: number; mine: boolean; from?: string; body: string; at: string; read: boolean };

const props = defineProps<{ base: string; contacts: ChatContact[]; openWith: number | null }>();
const { t } = useT();
const videoEnabled = computed(() => Boolean(usePage().props.videoEnabled)); // paid add-on, switched on by Softnite

const canCallGroups = computed(() => usePage().props.auth.user?.role === 'partner');
const callError = ref<string | null>(null);

const people = ref<ChatContact[]>(props.contacts);
/** A person and a group can have the same id, so the open chat is remembered as "u5" or "g5". */
const keyOf = (c: ChatContact) => (c.group ? 'g' : 'u') + c.id;
const activeKey = ref<string | null>(props.openWith ? `u${props.openWith}` : null);
const messages = ref<ChatMessage[]>([]);
const text = ref('');
const sending = ref(false);
const list = ref<HTMLElement | null>(null);
let poll: ReturnType<typeof setInterval> | undefined;

const active = computed(() => people.value.find((p) => keyOf(p) === activeKey.value) ?? null);
/** Address of the open chat's messages. */
const threadUrl = computed(() => {
    const id = activeKey.value?.slice(1);

    return activeKey.value?.startsWith('g') ? `/group-chat/${id}` : `${props.base}/${id}`;
});

async function getJson<T>(url: string): Promise<T | null> {
    try {
        const res = await fetch(url, { headers: { Accept: 'application/json' } });

        return res.ok ? ((await res.json()) as T) : null;
    } catch {
        return null; // offline for a moment — the next tick tries again
    }
}

async function scrollDown() {
    await nextTick();
    list.value?.scrollTo({ top: list.value.scrollHeight });
}

async function open(key: string) {
    activeKey.value = key;
    messages.value = [];
    callError.value = null;
    const data = await getJson<{ messages: ChatMessage[] }>(threadUrl.value);
    messages.value = data?.messages ?? [];
    if (active.value) {
        active.value.unread = 0;
    }
    void scrollDown();
}

async function refresh() {
    const data = await getJson<{ contacts: ChatContact[] }>(`${props.base}/contacts`);
    if (data) {
        people.value = data.contacts.map((c) => (keyOf(c) === activeKey.value ? { ...c, unread: 0 } : c));
    }
    if (activeKey.value) {
        const key = activeKey.value;
        const after = messages.value.at(-1)?.id ?? 0;
        const fresh = await getJson<{ messages: ChatMessage[] }>(`${threadUrl.value}?after=${after}`);
        if (fresh?.messages.length && key === activeKey.value) {
            messages.value.push(...fresh.messages.filter((m) => !messages.value.some((x) => x.id === m.id)));
            void scrollDown();
        }
    }
}

async function send() {
    const body = text.value.trim();
    if (!body || !activeKey.value || sending.value) {
        return;
    }
    sending.value = true;
    try {
        const res = await fetch(threadUrl.value, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() },
            body: JSON.stringify({ body }),
        });
        if (res.ok) {
            const data = await res.json();
            messages.value.push(data.message);
            text.value = '';
            void scrollDown();
        }
    } finally {
        sending.value = false;
    }
}

/** A person is called directly; a group (only by the partner) through a group video call. */
async function callActive() {
    if (!active.value) {
        return;
    }
    callError.value = null;
    if (active.value.group) {
        callError.value = await startGroupCall({ group_id: active.value.id });
    } else {
        void startCall(active.value.id, active.value.name);
    }
}

function roleLabel(c: ChatContact): string {
    const names: Record<string, string> = {
        agent: c.code ?? t('Agent'),
        admin: t('Admin'),
        partner: t('Partner'),
        group: t('Group'),
    };

    return names[c.role] ?? t('Sub-admin');
}

onMounted(() => {
    if (activeKey.value) {
        void open(activeKey.value);
    }
    poll = setInterval(refresh, 4000);
});
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <div class="grid h-[calc(100vh-14rem)] min-h-96 overflow-hidden card md:grid-cols-[16rem_1fr]">
        <!-- People -->
        <aside class="overflow-y-auto border-r" :class="activeKey ? 'hidden md:block' : ''">
            <button
                v-for="c in people"
                :key="keyOf(c)"
                class="flex w-full items-center gap-3 border-b px-4 py-3 text-left transition hover:bg-gray-50"
                :class="keyOf(c) === activeKey && 'bg-brand-soft'"
                @click="open(keyOf(c))"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-gray-100 text-sm font-medium text-ink"
                    >{{ c.name.charAt(0) }}</span
                >
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium text-ink">{{ c.name }}</span>
                    <span class="block text-xs text-muted">{{ roleLabel(c) }}</span>
                </span>
                <span v-if="c.unread" class="rounded-full bg-brand px-2 text-xs text-white">{{ c.unread }}</span>
            </button>
            <p v-if="!people.length" class="p-6 text-center text-sm text-muted">{{ t('Nobody to chat with yet.') }}</p>
        </aside>

        <!-- Messages -->
        <section class="flex min-h-0 flex-col" :class="activeKey ? '' : 'hidden md:flex'">
            <template v-if="active">
                <header class="flex items-center gap-3 border-b px-4 py-3">
                    <button class="btn-ghost btn-sm md:hidden" :aria-label="t('Back')" @click="activeKey = null">
                        <ArrowLeft class="size-4" />
                    </button>
                    <div class="flex-1">
                        <p class="font-medium text-ink">{{ active.name }}</p>
                        <p class="text-xs text-muted">{{ roleLabel(active) }}</p>
                    </div>
                    <button
                        v-if="videoEnabled && (!active.group || canCallGroups)"
                        class="btn-light btn-sm"
                        :title="t('Video call')"
                        @click="callActive"
                    >
                        <Video class="size-4" /> {{ t('Video call') }}
                    </button>
                </header>
                <p v-if="callError" class="bg-brand-soft px-4 py-2 text-sm text-brand">{{ t(callError) }}</p>
                <div ref="list" class="flex-1 space-y-2 overflow-y-auto bg-gray-50/60 p-4">
                    <div
                        v-for="m in messages"
                        :key="m.id"
                        class="flex"
                        :class="m.mine ? 'justify-end' : 'justify-start'"
                    >
                        <div
                            class="max-w-[80%] rounded-2xl px-3 py-2 text-sm whitespace-pre-line"
                            :class="m.mine ? 'bg-brand text-white' : 'border bg-white text-ink'"
                        >
                            <p v-if="m.from && !m.mine" class="text-xs font-medium text-brand">{{ m.from }}</p>
                            {{ m.body }}
                            <p class="mt-1 text-[10px] opacity-70">
                                {{ dateTime(m.at) }}<span v-if="m.mine && m.read"> · {{ t('Seen') }}</span>
                            </p>
                        </div>
                    </div>
                    <p v-if="!messages.length" class="py-10 text-center text-sm text-muted">
                        {{ t('No messages yet. Say hello.') }}
                    </p>
                </div>
                <form class="flex gap-2 border-t p-3" @submit.prevent="send">
                    <input v-model="text" class="input flex-1" maxlength="2000" :placeholder="t('Type a message')" />
                    <button class="btn-primary" :disabled="sending || !text.trim()" :aria-label="t('Send')">
                        <Send class="size-4" />
                    </button>
                </form>
            </template>
            <p v-else class="m-auto p-6 text-sm text-muted">{{ t('Choose a person to start chatting.') }}</p>
        </section>
    </div>
</template>
