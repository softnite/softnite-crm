import { createInertiaApp, router } from '@inertiajs/vue3';
import AgentLayout from '@/layouts/AgentLayout.vue';
import ShellLayout from '@/layouts/ShellLayout.vue';

/*
 * Which frame each screen uses:
 *   auth/*, site/*, accounts/*   no frame (login, public website, printable slip / invoice)
 *   agent/*           phone app frame (top bar, bottom tabs, incoming-call pop-up)
 *   master/*, admin/*, partner/*  sidebar frame
 */
void createInertiaApp({
    title: (title) => (title ? `${title} · Softnite CRM` : 'Softnite CRM'),
    layout: (name) => {
        if (name.startsWith('auth/') || name.startsWith('site/') || name.startsWith('accounts/')) {
            return null;
        }

        return name.startsWith('agent/') ? AgentLayout : ShellLayout;
    },
    progress: { color: '#F23E31' },
});

// Makes the agent app installable on the phone (it does not cache anything).
if ('serviceWorker' in navigator && window.isSecureContext) {
    void navigator.serviceWorker.register('/sw.js');
}

/** Browser tab icon after moving between pages (the first page gets it from app.blade.php). */
function setTabIcon(logo: unknown) {
    const href = typeof logo === 'string' && logo ? logo : '/brand/softnite-favicon.png';
    let link = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
    if (!link) {
        link = document.createElement('link');
        link.rel = 'icon';
        document.head.appendChild(link);
    }
    if (link.getAttribute('href') !== href) {
        link.href = href;
    }
}
router.on('navigate', (event) => setTabIcon(event.detail.page.props.brandLogo));
