<script setup lang="ts">
/**
 * The agent's phone app frame:
 *   top     greeting + the big Available / Break switch
 *   middle  the screen
 *   bottom  tabs: My leads · My calls · Chat · Salary · More (notifications, incoming leads,
 *           campaigns, attendance, videos, profile, notices, leave, language, password, log out)
 * Every 5 seconds it asks the server if a call is ringing for this agent; if yes, the caller's
 * lead (masked number) pops up so the agent knows who is calling before picking up.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    BellRing,
    CalendarCheck,
    CalendarOff,
    Coffee,
    Contact,
    Globe,
    GraduationCap,
    History,
    KeyRound,
    LogOut,
    Megaphone,
    Menu,
    MessageCircle,
    PhoneIncoming,
    UserRound,
    Video,
    Wallet,
    Zap,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import LiveCallBar from '@/components/LiveCallBar.vue';
import type { LiveCall } from '@/components/LiveCallBar.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import TrustComputerDialog from '@/components/TrustComputerDialog.vue';
import Logo from '@/components/Logo.vue';
import Modal from '@/components/Modal.vue';
import GroupCallHost from '@/components/GroupCallHost.vue';
import VideoCallHost from '@/components/VideoCallHost.vue';
import { useT } from '@/lib/i18n';
import { forgetPush, syncPush } from '@/lib/push';
import type { AgentLead } from '@/types';

const { t } = useT();
const page = usePage();
const user = computed(() => page.props.auth.user);
const status = ref(user.value?.status ?? 'offline');
const ringing = ref<{ call_id: number; event: string; lead: AgentLead | null; dtmf: string | null } | null>(null);
const call = ref<LiveCall | null>(null);
const dismissedCall = ref<number | null>(null);
const dueCount = ref(0);
const chatUnread = ref(0);
const noticeUnread = ref(0);
const alertUnread = ref(0);
const moreOpen = ref(false);
const languageOpen = ref(false);
let poll: ReturnType<typeof setInterval> | undefined;

async function checkLive() {
    try {
        const res = await fetch('/agent/live', { headers: { Accept: 'application/json' } });
        if (!res.ok) {
            return;
        }
        const data = await res.json();
        status.value = data.status;
        call.value = data.call ?? null;
        dueCount.value = data.dueCount;
        chatUnread.value = data.chatUnread ?? 0;
        noticeUnread.value = data.noticeUnread ?? 0;
        alertUnread.value = data.alertUnread ?? 0;
        ringing.value = data.ringing && data.ringing.call_id !== dismissedCall.value ? data.ringing : null;
    } catch {
        // offline for a moment — try again on the next tick
    }
}

const moreItems = computed(() => [
    { label: 'Notifications', href: '/agent/alerts', icon: BellRing, badge: alertUnread.value },
    { label: 'Incoming leads', href: '/agent/incoming', icon: PhoneIncoming },
    { label: 'Campaigns', href: '/agent/campaigns', icon: Megaphone },
    { label: 'Attendance', href: '/agent/attendance', icon: CalendarCheck },
    { label: 'Training', href: '/agent/training', icon: GraduationCap },
    { label: 'Videos', href: '/agent/videos', icon: Video },
    { label: 'Profile', href: '/agent/profile', icon: UserRound },
]);

function setStatus(next: 'available' | 'break') {
    status.value = next;
    router.post('/agent/status', { status: next }, { preserveScroll: true, preserveState: true });
}

function setLanguage(code: string) {
    languageOpen.value = false;
    router.post('/agent/language', { locale: code });
}

async function logout() {
    await forgetPush();
    router.post('/logout');
}

function closePopup() {
    dismissedCall.value = ringing.value?.call_id ?? null;
    ringing.value = null;
}

function isActive(href: string): boolean {
    return page.url.split('?')[0] === href;
}

onMounted(() => {
    void syncPush();
    void checkLive();
    poll = setInterval(checkLive, 5000);
});
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <div class="min-h-screen pb-24 wash">
        <!-- Top bar -->
        <header
            class="sticky top-0 z-20 border-b border-white/60 bg-white/85 backdrop-blur"
            style="padding-top: env(safe-area-inset-top)"
        >
            <div class="mx-auto flex max-w-xl items-center justify-between gap-3 px-4 py-3">
                <div class="flex min-w-0 items-center gap-3">
                    <Link href="/agent/profile" :aria-label="t('Profile')">
                        <img v-if="user?.photo" :src="user.photo" alt="" class="size-9 rounded-full object-cover" />
                        <Logo v-else compact />
                    </Link>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-ink">{{ user?.name }}</p>
                        <p class="text-xs text-muted">{{ user?.agent_code }}</p>
                    </div>
                </div>

                <!-- Available / Break switch -->
                <div class="flex rounded-full border bg-gray-50 p-1 text-sm">
                    <button
                        class="flex items-center gap-1.5 rounded-full px-3 py-1.5 transition"
                        :class="status === 'available' ? 'bg-ok text-white shadow' : 'text-muted'"
                        @click="setStatus('available')"
                    >
                        <Zap class="size-4" /> {{ t('Available') }}
                    </button>
                    <button
                        class="flex items-center gap-1.5 rounded-full px-3 py-1.5 transition"
                        :class="status === 'break' ? 'bg-warn text-white shadow' : 'text-muted'"
                        @click="setStatus('break')"
                    >
                        <Coffee class="size-4" /> {{ t('Break') }}
                    </button>
                </div>
            </div>
            <Link
                v-if="dueCount > 0 && !isActive('/agent')"
                href="/agent"
                class="flex items-center justify-center gap-2 bg-brand px-4 py-2 text-sm text-white"
            >
                <BellRing class="size-4" /> {{ t(':count call-backs are due now', { count: dueCount }) }}
            </Link>
            <div v-if="status !== 'available'" class="bg-warn-soft px-4 py-2 text-center text-xs text-warn">
                {{ t('You are not available. Press Available to get calls.') }}
            </div>
        </header>

        <main class="mx-auto max-w-xl px-4 py-5">
            <slot />
        </main>

        <LiveCallBar v-if="call" :call="call" @changed="checkLive" />

        <!-- Bottom tabs -->
        <nav
            class="fixed inset-x-0 bottom-0 z-20 border-t bg-white/95 backdrop-blur"
            style="padding-bottom: env(safe-area-inset-bottom)"
        >
            <div class="mx-auto grid max-w-xl grid-cols-5 text-[11px]">
                <Link
                    href="/agent"
                    class="flex flex-col items-center gap-1 py-2.5"
                    :class="isActive('/agent') ? 'text-brand' : 'text-muted'"
                >
                    <span class="relative">
                        <Contact class="size-5" />
                        <span
                            v-if="dueCount"
                            class="absolute -top-1.5 -right-2.5 rounded-full bg-brand px-1.5 text-[10px] text-white"
                            >{{ dueCount }}</span
                        >
                    </span>
                    {{ t('My leads') }}
                </Link>
                <Link
                    href="/agent/calls"
                    class="flex flex-col items-center gap-1 py-2.5"
                    :class="isActive('/agent/calls') ? 'text-brand' : 'text-muted'"
                >
                    <History class="size-5" /> {{ t('My calls') }}
                </Link>
                <Link
                    href="/agent/chat"
                    class="flex flex-col items-center gap-1 py-2.5"
                    :class="isActive('/agent/chat') ? 'text-brand' : 'text-muted'"
                >
                    <span class="relative">
                        <MessageCircle class="size-5" />
                        <span
                            v-if="chatUnread"
                            class="absolute -top-1.5 -right-2.5 rounded-full bg-brand px-1.5 text-[10px] text-white"
                            >{{ chatUnread }}</span
                        >
                    </span>
                    {{ t('Chat') }}
                </Link>
                <Link
                    href="/agent/salary"
                    class="flex flex-col items-center gap-1 py-2.5"
                    :class="isActive('/agent/salary') ? 'text-brand' : 'text-muted'"
                >
                    <Wallet class="size-5" /> {{ t('Salary') }}
                </Link>
                <button class="flex flex-col items-center gap-1 py-2.5 text-muted" @click="moreOpen = true">
                    <span class="relative">
                        <Menu class="size-5" />
                        <span
                            v-if="noticeUnread + alertUnread"
                            class="absolute -top-1.5 -right-2.5 rounded-full bg-brand px-1.5 text-[10px] text-white"
                            >{{ noticeUnread + alertUnread }}</span
                        >
                    </span>
                    {{ t('More') }}
                </button>
            </div>
        </nav>

        <!-- Incoming call pop-up -->
        <Modal :open="!!ringing" :title="t('Incoming call')" @close="closePopup">
            <div v-if="ringing" class="text-center">
                <span
                    class="mx-auto mb-4 grid size-16 animate-pulse place-items-center rounded-full bg-brand text-white"
                >
                    <PhoneIncoming class="size-8" />
                </span>
                <p class="text-xl font-medium text-ink">{{ ringing.lead?.name ?? t('New caller') }}</p>
                <p class="mt-1 text-muted tabular-nums">{{ ringing.lead?.phone }}</p>
                <div class="mt-3 flex flex-wrap justify-center gap-2">
                    <span v-if="ringing.lead?.campaign" class="pill-blue">{{ ringing.lead.campaign }}</span>
                    <span v-if="ringing.lead?.city" class="pill-grey">{{ ringing.lead.city }}</span>
                    <span v-if="ringing.dtmf" class="pill-red">IVR {{ ringing.dtmf }}</span>
                </div>
                <p class="mt-4 text-sm text-muted">{{ t('Pick up the call on your phone.') }}</p>
                <Link
                    v-if="ringing.lead"
                    :href="`/agent/leads/${ringing.lead.id}`"
                    class="mt-5 btn-primary w-full"
                    @click="closePopup"
                >
                    {{ t('Open lead') }}
                </Link>
            </div>
        </Modal>

        <!-- More -->
        <Modal :open="moreOpen" :title="t('More')" @close="moreOpen = false">
            <div class="divide-y">
                <Link
                    v-for="item in moreItems"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-3 py-3"
                    @click="moreOpen = false"
                >
                    <component :is="item.icon" class="size-5 text-brand" />
                    <span class="flex-1">{{ t(item.label) }}</span>
                    <span v-if="item.badge" class="rounded-full bg-brand px-2 text-xs text-white">{{
                        item.badge
                    }}</span>
                </Link>
                <Link href="/agent/notices" class="flex items-center gap-3 py-3" @click="moreOpen = false">
                    <Bell class="size-5 text-brand" /> <span class="flex-1">{{ t('Notices') }}</span>
                    <span v-if="noticeUnread" class="rounded-full bg-brand px-2 text-xs text-white">{{
                        noticeUnread
                    }}</span>
                </Link>
                <Link href="/agent/leave" class="flex items-center gap-3 py-3" @click="moreOpen = false"
                    ><CalendarOff class="size-5 text-brand" /> {{ t('Leave') }}</Link
                >
                <button
                    class="flex w-full items-center gap-3 py-3"
                    @click="
                        moreOpen = false;
                        languageOpen = true;
                    "
                >
                    <Globe class="size-5 text-brand" /> {{ t('Language') }}
                </button>
                <Link href="/account" class="flex items-center gap-3 py-3" @click="moreOpen = false"
                    ><KeyRound class="size-5 text-brand" /> {{ t('My account') }}</Link
                >
                <button class="flex w-full items-center gap-3 py-3 text-brand" @click="logout">
                    <LogOut class="size-5" /> {{ t('Log out') }}
                </button>
            </div>
        </Modal>

        <!-- Language -->
        <Modal :open="languageOpen" :title="t('App language')" @close="languageOpen = false">
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="lang in page.props.languages"
                    :key="lang.code"
                    class="rounded-2xl border px-4 py-3 text-left transition"
                    :class="
                        lang.code === page.props.locale
                            ? 'border-brand bg-brand-soft text-brand'
                            : 'hover:border-brand/40'
                    "
                    @click="setLanguage(lang.code)"
                >
                    <p class="font-medium">{{ lang.name }}</p>
                    <p class="text-xs text-muted">{{ lang.english }}</p>
                </button>
            </div>
        </Modal>

        <VideoCallHost />
        <GroupCallHost />
        <TrustComputerDialog />
        <FlashMessages />
    </div>
</template>
