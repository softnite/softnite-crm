<script setup lang="ts">
/** Admin home: who is on duty right now, today's calls, missed calls and leads waiting. */
import { Head, Link } from '@inertiajs/vue3';
import { BellRing, Bot, Contact, Headphones, PhoneCall, PhoneMissed, Timer, Users } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { dateTime, duration, number, relative, statusPill } from '@/lib/format';
import type { CallRow } from '@/types';

defineProps<{
    stats: Record<string, number>;
    agents: { id: number; name: string; agent_code: string; agent_kind: string; status: string; status_changed_at: string | null; last_seen_at: string | null; languages: string[] | null }[];
    recentCalls: CallRow[];
}>();
</script>

<template>
    <Head title="Dashboard" />
    <PageHeader title="Today" :subtitle="new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })">
        <Link href="/admin/leads" class="btn-light"><Contact class="size-4" /> Leads</Link>
        <Link href="/admin/calls" class="btn-primary"><PhoneCall class="size-4" /> Calls</Link>
    </PageHeader>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label="Agents available" :value="`${stats.agents_available} / ${stats.agents_total}`" :hint="`${stats.agents_break} on break`" :icon="Headphones" tone="green" />
        <StatCard label="Calls today" :value="number(stats.calls_today)" :hint="`${stats.talk_minutes_today} min talk time`" :icon="PhoneCall" />
        <StatCard label="Missed today" :value="number(stats.missed_today)" :hint="`${stats.missed_pct}% of calls`" :icon="PhoneMissed" tone="amber" />
        <StatCard label="Call-backs due" :value="number(stats.callbacks_due)" :hint="`${number(stats.leads_open)} open leads · ${number(stats.leads_unassigned)} not given`" :icon="BellRing" tone="blue" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-5">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="flex items-center justify-between border-b px-5 py-4">
                <h2 class="text-lg">Agents now</h2>
                <Link href="/admin/agents" class="text-sm text-brand hover:underline">Manage</Link>
            </div>
            <ul class="divide-y">
                <li v-for="a in agents" :key="a.id" class="flex items-center gap-3 px-5 py-3">
                    <span class="relative grid size-10 place-items-center rounded-full bg-gray-100 text-sm font-medium text-ink">
                        <Bot v-if="a.agent_kind === 'ai'" class="size-5 text-info" />
                        <template v-else>{{ a.name.charAt(0) }}</template>
                        <span class="absolute right-0 bottom-0 size-3 rounded-full ring-2 ring-white" :class="a.status === 'available' ? 'bg-ok' : a.status === 'break' ? 'bg-warn' : 'bg-gray-300'" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-ink">{{ a.name }}</p>
                        <p class="text-xs text-muted">{{ a.agent_code }} · {{ (a.languages ?? []).join(', ') }}</p>
                    </div>
                    <div class="text-right">
                        <span :class="statusPill(a.status)">{{ a.status }}</span>
                        <p class="mt-1 text-[11px] text-muted">{{ relative(a.status_changed_at) }}</p>
                    </div>
                </li>
                <li v-if="!agents.length" class="px-5 py-10 text-center text-sm text-muted">
                    <Users class="mx-auto mb-2 size-6 text-brand" /> No agents yet. <Link href="/admin/agents" class="text-brand">Add agents</Link>
                </li>
            </ul>
        </div>

        <div class="card overflow-hidden lg:col-span-3">
            <div class="flex items-center justify-between border-b px-5 py-4">
                <h2 class="text-lg">Latest calls</h2>
                <Link href="/admin/calls" class="text-sm text-brand hover:underline">All calls</Link>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Customer</th><th>Agent</th><th>Status</th><th class="text-right">Talk</th><th>Time</th></tr></thead>
                    <tbody>
                        <tr v-for="c in recentCalls" :key="c.id">
                            <td><p class="text-ink">{{ c.customer }}</p><p class="text-xs text-muted tabular-nums">{{ c.phone }}</p></td>
                            <td>{{ c.agent ?? '—' }}</td>
                            <td><span :class="c.is_missed ? 'pill-red' : statusPill(c.status)">{{ c.is_missed ? 'Missed' : c.status }}</span></td>
                            <td class="text-right tabular-nums">{{ duration(c.talk_seconds) }}</td>
                            <td class="whitespace-nowrap">{{ dateTime(c.started_at) }}</td>
                        </tr>
                        <tr v-if="!recentCalls.length"><td colspan="5" class="py-10 text-center text-muted"><Timer class="mx-auto mb-2 size-6 text-brand" />No calls yet. Calls appear here as soon as the operator sends them.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
