<script setup lang="ts">
/** Notifications of an agent or a partner, newest first. */
import { Link } from '@inertiajs/vue3';
import { Bell, CalendarOff, Clock, Contact, GraduationCap, PhoneMissed, Timer, Wallet } from '@lucide/vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';

export type AlertRow = { id: number; kind: string; text: string; url: string | null; new: boolean; at: string };
defineProps<{ alerts: AlertRow[] }>();
const { t } = useT();
const icons: Record<string, unknown> = {
    leads: Contact,
    payslip: Wallet,
    training: GraduationCap,
    leave: CalendarOff,
    idle: Timer,
    missed_call: PhoneMissed,
    missed_callback: Clock,
    callback_due: Clock,
};
</script>

<template>
    <div class="divide-y overflow-hidden card">
        <component
            :is="alert.url ? Link : 'div'"
            v-for="alert in alerts"
            :key="alert.id"
            :href="alert.url ?? undefined"
            class="flex items-start gap-3 px-4 py-3"
            :class="alert.new && 'bg-brand-soft/40'"
        >
            <component :is="icons[alert.kind] ?? Bell" class="mt-0.5 size-5 shrink-0 text-brand" />
            <div class="min-w-0 flex-1">
                <p class="text-sm text-ink">{{ alert.text }}</p>
                <p class="text-xs text-muted">{{ dateTime(alert.at) }}</p>
            </div>
        </component>
        <p v-if="!alerts.length" class="px-4 py-8 text-center text-sm text-muted">{{ t('No notifications yet.') }}</p>
    </div>
</template>
