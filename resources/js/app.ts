import { createInertiaApp } from '@inertiajs/vue3';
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
