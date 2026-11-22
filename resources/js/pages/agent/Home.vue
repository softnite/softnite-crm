<script setup lang="ts">
/** Agent home: today's numbers, call-backs due now, new leads, and later call-backs. */
import { Head, Link } from '@inertiajs/vue3';
import { BellRing, ChevronRight, Clock, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import { useT } from '@/lib/i18n';
import { duration, relative, statusLabel, statusPill } from '@/lib/format';
import type { AgentLead } from '@/types';

const props = defineProps<{
    due: AgentLead[];
    fresh: AgentLead[];
    later: AgentLead[];
    today: { calls: number; talk_seconds: number; done: number };
}>();

const { t } = useT();
const hour = new Date().getHours();
const greeting = computed(() => (hour < 12 ? t('Good morning') : hour < 17 ? t('Good afternoon') : t('Good evening')));
const sections = computed(() => [
    { key: 'due', title: t('Call back now'), icon: BellRing, leads: props.due, accent: true },
    { key: 'fresh', title: t('New leads'), icon: Sparkles, leads: props.fresh, accent: false },
    { key: 'later', title: t('Call back later'), icon: Clock, leads: props.later, accent: false },
]);
</script>

<template>
    <Head :title="t('My leads')" />

    <h1 class="text-2xl">{{ greeting }} 👋</h1>
    <p class="text-muted">{{ t('Here is your work for today.') }}</p>

    <div class="mt-5 grid grid-cols-3 gap-3">
        <div class="card p-3 text-center">
            <p class="text-2xl font-medium text-ink tabular-nums">{{ today.calls }}</p>
            <p class="text-[11px] text-muted">{{ t('Calls today') }}</p>
        </div>
        <div class="card p-3 text-center">
            <p class="py-1 text-lg font-medium whitespace-nowrap text-ink tabular-nums">
                {{ duration(today.talk_seconds) }}
            </p>
            <p class="text-[11px] text-muted">{{ t('Talk time') }}</p>
        </div>
        <div class="card p-3 text-center">
            <p class="text-2xl font-medium text-ok tabular-nums">{{ today.done }}</p>
            <p class="text-[11px] text-muted">{{ t('Leads done') }}</p>
        </div>
    </div>

    <template v-for="s in sections" :key="s.key">
        <section v-if="s.leads.length" class="mt-7">
            <h2 class="mb-3 flex items-center gap-2 text-base" :class="s.accent && 'text-brand'">
                <component :is="s.icon" class="size-4" /> {{ s.title }}
                <span :class="s.accent ? 'pill-red' : 'pill-grey'">{{ s.leads.length }}</span>
            </h2>
            <div class="space-y-2.5">
                <Link
                    v-for="lead in s.leads"
                    :key="lead.id"
                    :href="`/agent/leads/${lead.id}`"
                    class="flex items-center gap-3 card p-4 transition active:scale-[0.99]"
                    :class="s.accent && 'border-brand/30'"
                >
                    <span
                        class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-base font-medium text-brand"
                        >{{ lead.name.charAt(0) }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-ink">{{ lead.name }}</p>
                        <p class="truncate text-xs text-muted tabular-nums">
                            {{ lead.phone }} · {{ lead.city ?? lead.state ?? lead.campaign ?? '' }}
                        </p>
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            <span :class="statusPill(lead.status)">{{ t(statusLabel(lead.status)) }}</span>
                            <span v-if="lead.reschedule_at" class="pill-amber">{{ relative(lead.reschedule_at) }}</span>
                            <span v-if="lead.language" class="pill-grey uppercase">{{ lead.language }}</span>
                        </div>
                    </div>
                    <ChevronRight class="size-5 text-muted" />
                </Link>
            </div>
        </section>
    </template>

    <div v-if="!due.length && !fresh.length && !later.length" class="mt-8 card p-8 text-center">
        <Sparkles class="mx-auto size-8 text-brand" />
        <p class="mt-3 font-medium text-ink">{{ t('No leads right now') }}</p>
        <p class="mt-1 text-sm text-muted">{{ t('Stay Available — incoming calls will pop up here.') }}</p>
    </div>
</template>
