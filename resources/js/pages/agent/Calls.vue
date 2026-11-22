<script setup lang="ts">
/** The agent's last 100 calls (numbers masked). */
import { Head, Link } from '@inertiajs/vue3';
import { History, PhoneIncoming, PhoneMissed, PhoneOutgoing } from '@lucide/vue';
import { useT } from '@/lib/i18n';
import { dateTime, duration } from '@/lib/format';
import type { CallRow } from '@/types';

defineProps<{ calls: CallRow[] }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('My calls')" />
    <h1 class="mb-4 text-2xl">{{ t('My calls') }}</h1>

    <div v-if="calls.length" class="divide-y card">
        <component
            :is="c.lead_id ? Link : 'div'"
            v-for="c in calls"
            :key="c.id"
            :href="c.lead_id ? `/agent/leads/${c.lead_id}` : undefined"
            class="flex items-center gap-3 px-4 py-3"
        >
            <span
                class="grid size-10 place-items-center rounded-full"
                :class="c.is_missed ? 'bg-brand-soft text-brand' : 'bg-gray-100 text-body'"
            >
                <PhoneMissed v-if="c.is_missed" class="size-5" />
                <PhoneIncoming v-else-if="c.direction === 'in'" class="size-5" />
                <PhoneOutgoing v-else class="size-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium text-ink">{{ c.customer }}</p>
                <p class="text-xs text-muted tabular-nums">{{ c.phone }} · {{ dateTime(c.started_at) }}</p>
            </div>
            <span class="text-sm tabular-nums" :class="c.is_missed ? 'text-brand' : 'text-ink'">{{
                c.is_missed ? t('Missed') : duration(c.talk_seconds)
            }}</span>
        </component>
    </div>
    <div v-else class="card p-8 text-center">
        <History class="mx-auto size-8 text-brand" />
        <p class="mt-3 text-muted">{{ t('No calls yet.') }}</p>
    </div>
</template>
