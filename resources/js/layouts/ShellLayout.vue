<script setup lang="ts">
/**
 * Frame for Master Admin and Admin screens: white sidebar with the Softnite logo,
 * red highlight on the open menu, lavender wash at the top of the page. On phones the
 * sidebar becomes a slide-in menu.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    Building2,
    Contact,
    Gauge,
    Headphones,
    LogOut,
    Megaphone,
    Menu,
    Package,
    PhoneCall,
    Settings,
    ShieldCheck,
    Star,
    Timer,
    CalendarCheck,
    Languages,
    UsersRound,
    X,
    FileBadge,
    FolderOpen,
    Globe,
    GraduationCap,
    Image,
    Landmark,
    Handshake,
    KeyRound,
    LifeBuoy,
    Video,
    CalendarOff,
    Bell,
    MessageCircle,
    MessageCircleMore,
    Receipt,
    Smartphone,
    UserPlus,
    Wallet,
    Workflow,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import FlashMessages from '@/components/FlashMessages.vue';
import TrustComputerDialog from '@/components/TrustComputerDialog.vue';
import GroupCallHost from '@/components/GroupCallHost.vue';
import VideoCallHost from '@/components/VideoCallHost.vue';
import Logo from '@/components/Logo.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { forgetPush, syncPush } from '@/lib/push';

const { t } = useT();
const page = usePage();

/** English by default; anyone can switch the app language here. */
function setLanguage(e: Event) {
    router.post('/language', { locale: (e.target as HTMLSelectElement).value }, { preserveScroll: true });
}
const user = computed(() => page.props.auth.user);
const menuOpen = ref(false);

type Item = { label: string; href: string; icon: unknown; badge?: number };
type Section = { title?: string; items: Item[] };

const sections = computed<Section[]>(() => {
    if (user.value?.role === 'master') {
        return [
            {
                items: [
                    { label: 'Dashboard', href: '/master', icon: Gauge },
                    { label: 'Admins', href: '/master/admins', icon: Building2 },
                    { label: 'Partners', href: '/master/partners', icon: Handshake },
                    { label: 'Mobile numbers', href: '/master/numbers', icon: Smartphone },
                    { label: 'Packages', href: '/master/packages', icon: Package },
                    { label: 'Billing', href: '/master/billing', icon: Receipt },
                    { label: 'Softnite staff', href: '/master/staff', icon: Headphones },
                    { label: 'Paid services', href: '/master/paid-services', icon: Video },
                ],
            },
            { items: [{ label: 'My account', href: '/account', icon: KeyRound }] },
        ];
    }

    if (user.value?.role === 'partner') {
        return [
            {
                items: [
                    { label: 'Dashboard', href: '/partner', icon: Gauge },
                    { label: 'Notifications', href: '/partner/alerts', icon: Bell, badge: page.props.unread?.alerts },
                    { label: 'Campaigns', href: '/partner/campaigns', icon: Megaphone },
                    { label: 'Leads', href: '/partner/leads', icon: Contact },
                    { label: 'Calls', href: '/partner/calls', icon: PhoneCall },
                    { label: 'Service requests', href: '/partner/tickets', icon: LifeBuoy },
                    { label: 'Leave requests', href: '/partner/leaves', icon: CalendarOff },
                    { label: 'Bills & documents', href: '/partner/billing', icon: Receipt },
                    { label: 'Bank remittance', href: '/partner/remittances', icon: Landmark },
                    { label: 'TDS certificates', href: '/partner/tds', icon: FileBadge },
                ],
            },
            {
                title: 'Reports',
                items: [
                    { label: 'Outgoing leads', href: '/partner/reports/leads/out', icon: BarChart3 },
                    { label: 'Incoming leads', href: '/partner/reports/leads/in', icon: BarChart3 },
                    { label: 'Quality', href: '/partner/reports/quality', icon: Star },
                    { label: 'Productivity', href: '/partner/reports/productivity', icon: Timer },
                    { label: 'Attendance', href: '/partner/reports/attendance', icon: CalendarCheck },
                ],
            },
            {
                title: 'Connect',
                items: [
                    { label: 'Chat', href: '/partner/chat', icon: MessageCircle, badge: page.props.unread?.chat },
                    { label: 'Videos', href: '/partner/videos', icon: Video },
                ],
            },
            { items: [{ label: 'My account', href: '/account', icon: KeyRound }] },
        ];
    }

    if (page.props.planExpired) {
        return [
            {
                items: [
                    { label: 'Renew', href: '/admin/plan', icon: CalendarCheck },
                    { label: 'Wallet', href: '/admin/wallet', icon: Wallet },
                    { label: 'My account', href: '/account', icon: KeyRound },
                ],
            },
        ];
    }

    // Admin and sub-admins: the same menu; a sub-admin sees only what was given (page.props.auth.menus, keys of App\Support\Menus).
    const item = (menu: string, label: string, href: string, icon: unknown) => ({ menu, label, href, icon });
    const all: { title?: string; items: (Item & { menu: string })[] }[] = [
        {
            items: [
                item('', 'Dashboard', '/admin', Gauge),
                item('leads', 'Leads', '/admin/leads', Contact),
                item('calls', 'Calls', '/admin/calls', PhoneCall),
                item('campaigns', 'Campaigns', '/admin/campaigns', Megaphone),
                item('tickets', 'Service requests', '/admin/tickets', LifeBuoy),
                item('chat', 'Chat', '/admin/chat', MessageCircle),
                item('leaves', 'Leave', '/admin/leaves', CalendarOff),
                item('notices', 'Notices', '/admin/notices', Bell),
                item('training', 'Training', '/admin/training', GraduationCap),
                item('video', 'Video calls', '/admin/video-calls', Video),
            ],
        },
        {
            title: 'Services',
            items: [
                item('call_flows', 'Incoming calls', '/admin/call-flows', Workflow),
                item('departments', 'Departments', '/admin/groups', UsersRound),
                item('numbers', 'Virtual numbers', '/admin/numbers', PhoneCall),
                item('services', 'Services and prices', '/admin/services', Package),
                item('requests', 'New registrations', '/admin/requests', UserPlus),
            ],
        },
        {
            title: 'ID creation',
            items: [
                item('agents', 'Agents and sub-admins', '/admin/agents', Headphones),
                item('partners', 'Partners', '/admin/partners', Handshake),
            ],
        },
        {
            title: 'Reports',
            items: [
                item('report_calls', 'Call summary', '/admin/reports/calls', BarChart3),
                item('report_quality', 'Quality', '/admin/reports/quality', Star),
                item('report_productivity', 'Productivity', '/admin/reports/productivity', Timer),
                item('report_attendance', 'Attendance', '/admin/reports/attendance', CalendarCheck),
            ],
        },
        {
            title: 'Accounts',
            items: [
                item('holidays', 'Assign holiday', '/admin/holidays', CalendarOff),
                item('payroll', 'Payroll', '/admin/payroll', Wallet),
                item('remittances', 'Bank remittance', '/admin/remittances', Landmark),
                item('tds', 'TDS certificates', '/admin/tds', FileBadge),
                item('documents', 'Agent and partner documents', '/admin/papers', FolderOpen),
                item('invoices', 'Invoices', '/admin/invoices', Receipt),
            ],
        },
        {
            title: 'Business',
            items: [
                item('adverts', 'App banners', '/admin/adverts', Image),
                item('website', 'Website', '/admin/website', Globe),
                item('admin', 'WhatsApp', '/admin/whatsapp', MessageCircleMore),
                item('admin', 'Plan', '/admin/plan', CalendarCheck),
                item('admin', 'Wallet', '/admin/wallet', Wallet),
                item('admin', 'Settings', '/admin/settings', Settings),
            ],
        },
    ];
    const given = page.props.auth.menus as string[] | null;
    const sections: Section[] = all
        .map((section) => ({
            title: section.title,
            items: section.items.filter((i) => given === null || i.menu === '' || given.includes(i.menu)),
        }))
        .filter((section) => section.items.length);
    sections.push({ items: [{ label: 'My account', href: '/account', icon: KeyRound }] });
    return sections;
});

function isActive(href: string): boolean {
    const url = page.url.split('?')[0];

    return ['/admin', '/master', '/partner'].includes(href) ? url === href : url.startsWith(href);
}

async function logout() {
    await forgetPush();
    router.post('/logout');
}

function stopLoginAs() {
    router.post('/stop-login-as');
}

router.on('navigate', () => (menuOpen.value = false));
onMounted(() => {
    if (user.value && user.value.role !== 'master' && !page.props.planExpired) {
        void syncPush();
    }
});
</script>

<template>
    <div class="min-h-screen md:flex">
        <!-- Sidebar (computer) / slide-in menu (phone) -->
        <div v-if="menuOpen" class="fixed inset-0 z-30 bg-ink/30 md:hidden" @click="menuOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r bg-white transition-transform md:sticky md:top-0 md:h-screen md:translate-x-0"
            :class="menuOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex h-16 items-center justify-between px-5">
                <Logo />
                <button class="btn-ghost p-2 md:hidden" :aria-label="t('Close menu')" @click="menuOpen = false">
                    <X class="size-5" />
                </button>
            </div>

            <div class="mx-4 mb-2 rounded-2xl bg-wash/70 px-4 py-3">
                <p class="text-xs text-muted">
                    {{
                        user?.role === 'master'
                            ? t('Master Admin')
                            : user?.role === 'partner'
                              ? t('Partner portal')
                              : t('Call center')
                    }}
                </p>
                <p class="truncate font-medium text-ink">{{ page.props.company }}</p>
            </div>

            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-3">
                <div v-for="(section, i) in sections" :key="i">
                    <p
                        v-if="section.title"
                        class="mb-1 px-3 text-[11px] font-medium tracking-wider text-muted/80 uppercase"
                    >
                        {{ t(section.title ?? '') }}
                    </p>
                    <Link
                        v-for="item in section.items"
                        :key="item.href"
                        :href="item.href"
                        class="mb-0.5 flex items-center gap-3 rounded-xl px-3 py-2.5 text-[14px] transition"
                        :class="
                            isActive(item.href)
                                ? 'bg-brand-soft font-medium text-brand'
                                : 'text-body hover:bg-gray-50 hover:text-ink'
                        "
                    >
                        <component :is="item.icon" class="size-[18px]" />
                        <span class="flex-1">{{ t(item.label) }}</span>
                        <span v-if="item.badge" class="rounded-full bg-brand px-2 text-xs text-white">
                            {{ item.badge }}
                        </span>
                    </Link>
                </div>
            </nav>

            <div class="border-t p-3">
                <label class="mb-1 flex items-center gap-2 rounded-xl px-3 py-2 text-sm text-muted hover:bg-gray-50">
                    <Languages class="size-4 shrink-0" />
                    <select
                        class="w-full cursor-pointer bg-transparent text-ink outline-none"
                        :value="page.props.locale"
                        :aria-label="t('Language')"
                        @change="setLanguage"
                    >
                        <option v-for="lang in page.props.languages" :key="lang.code" :value="lang.code">
                            {{ lang.name }} · {{ lang.english }}
                        </option>
                    </select>
                </label>
                <div class="flex items-center gap-3 rounded-xl px-3 py-2">
                    <span class="grid size-9 place-items-center rounded-full bg-brand text-sm font-medium text-white">
                        {{ user?.name?.charAt(0) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-ink">{{ user?.name }}</p>
                        <p class="truncate text-xs text-muted">{{ user?.email }}</p>
                    </div>
                    <button class="btn-ghost p-2" :title="t('Log out')" :aria-label="t('Log out')" @click="logout">
                        <LogOut class="size-4" />
                    </button>
                </div>
            </div>
        </aside>

        <!-- Page -->
        <div class="min-w-0 flex-1 wash">
            <div
                v-if="page.props.auth.loginAs"
                class="flex items-center justify-center gap-3 bg-ink px-4 py-2 text-sm text-white"
            >
                <ShieldCheck class="size-4 text-brand" />
                {{
                    t('You are inside :company as Master Admin (support). Everything is logged.', {
                        company: page.props.company,
                    })
                }}
                <button class="rounded-full bg-white/15 px-3 py-0.5 hover:bg-white/25" @click="stopLoginAs">
                    {{ t('Back to Master') }}
                </button>
            </div>

            <header
                class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b bg-white/80 px-4 backdrop-blur md:hidden"
            >
                <button class="btn-ghost p-2" :aria-label="t('Open menu')" @click="menuOpen = true">
                    <Menu class="size-5" />
                </button>
                <Logo />
            </header>

            <main class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
                <!-- Plan ends within 10 days -->
                <Link
                    v-if="
                        page.props.planEndsIn !== null && page.props.planEndsIn !== undefined && !page.props.planExpired
                    "
                    href="/admin/plan"
                    class="mb-3 flex items-center justify-between gap-3 rounded-2xl bg-brand-soft px-4 py-3 text-sm text-brand"
                >
                    <span>{{
                        Number(page.props.planEndsIn) === 0
                            ? t('Your plan ends today. Renew now so calls keep working.')
                            : t('Your plan ends in :count days. Renew now so calls keep working.', {
                                  count: Number(page.props.planEndsIn),
                              })
                    }}</span>
                    <span class="font-medium">{{ t('Renew') }} →</span>
                </Link>
                <!-- Wallet below the Admin's alert amount (only while a paid service like video calls is on) -->
                <Link
                    v-if="page.props.walletLow !== null && page.props.walletLow !== undefined"
                    href="/admin/wallet"
                    class="mb-5 flex items-center justify-between gap-3 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn"
                >
                    <span>{{
                        t('Wallet balance is low: ₹:amount. Recharge to keep calls and video calls working.', {
                            amount: number(Number(page.props.walletLow)),
                        })
                    }}</span>
                    <span class="font-medium">{{ t('Recharge') }} →</span>
                </Link>
                <slot />
            </main>
        </div>

        <template v-if="user && user.role !== 'master' && !page.props.planExpired">
            <VideoCallHost />
            <GroupCallHost />
        </template>
        <TrustComputerDialog />
        <FlashMessages />
    </div>
</template>
