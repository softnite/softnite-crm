<script setup lang="ts">
/** One lead for Admin: details, history, calls; "Show number" (logged) and transfer. */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Eye, PhoneIncoming, PhoneOutgoing } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { dateTime, duration, statusLabel, statusPill } from '@/lib/format';
import type { AgentLead, CallRow } from '@/types';
import { useT } from '@/lib/i18n';

const { t } = useT();

const props = defineProps<{
    lead: AgentLead & { agent: string | null; is_dnd: boolean; is_invalid: boolean };
    activities: { type: string; outcome: string | null; note: string | null; user: string | null; at: string }[];
    calls: CallRow[];
    agents: { id: number; name: string }[];
}>();

const revealed = ref<{ phone: string; email: string | null } | null>(null);
const transfer = useForm({ ids: [props.lead.id], agent_id: '', note: '' });

async function reveal() {
    const token = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
    const res = await fetch(`/admin/leads/${props.lead.id}/reveal`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
    });
    if (res.ok) {
        revealed.value = await res.json();
    }
}
</script>

<template>
    <Head :title="lead.name" />
    <Link href="/admin/leads" class="mb-3 inline-flex items-center gap-1 text-sm text-muted hover:text-brand"
        ><ArrowLeft class="size-4" /> {{ t('Leads') }}</Link
    >
    <PageHeader :title="lead.name" :subtitle="[lead.city, lead.state].filter(Boolean).join(', ')">
        <span v-if="lead.is_dnd" class="pill-red">{{ t('DND') }}</span>
        <span v-if="lead.is_invalid" class="pill-grey">{{ t('Invalid number') }}</span>
        <span :class="statusPill(lead.status)">{{ t(statusLabel(lead.status)) }}</span>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <div class="card p-5">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-muted">{{ t('Mobile') }}</dt>
                        <dd class="flex items-center gap-2 font-medium text-ink tabular-nums">
                            {{ revealed?.phone ?? lead.phone }}
                            <button
                                v-if="!revealed"
                                class="btn-ghost btn-sm"
                                :title="t('Every view is logged')"
                                @click="reveal"
                            >
                                <Eye class="size-4" /> {{ t('Show') }}
                            </button>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Email') }}</dt>
                        <dd class="text-ink">{{ revealed?.email ?? lead.email ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Language') }}</dt>
                        <dd class="text-ink uppercase">{{ lead.language ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Campaign') }}</dt>
                        <dd class="text-ink">{{ lead.campaign ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Source') }}</dt>
                        <dd class="text-ink">{{ lead.source }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Agent') }}</dt>
                        <dd class="text-ink">{{ lead.agent ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Attempts') }}</dt>
                        <dd class="text-ink">{{ lead.attempts }}</dd>
                    </div>
                    <div v-if="lead.reschedule_at" class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t('Call back') }}</dt>
                        <dd class="text-ink">{{ dateTime(lead.reschedule_at) }}</dd>
                    </div>
                    <div v-for="(v, k) in lead.extra ?? {}" :key="k" class="flex justify-between gap-2">
                        <dt class="text-muted">{{ t(statusLabel(String(k))) }}</dt>
                        <dd class="text-right text-ink">{{ v }}</dd>
                    </div>
                </dl>
            </div>

            <form
                class="space-y-3 card p-5"
                @submit.prevent="transfer.post('/admin/leads/transfer', { preserveScroll: true })"
            >
                <h2 class="text-lg">{{ t('Transfer') }}</h2>
                <select v-model="transfer.agent_id" class="input" required>
                    <option value="">{{ t('Choose agent') }}</option>
                    <option v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                </select>
                <input v-model="transfer.note" class="input" :placeholder="t('Note (optional)')" />
                <button class="btn-primary w-full" :disabled="transfer.processing">{{ t('Transfer') }}</button>
            </form>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="overflow-hidden card">
                <div class="border-b px-5 py-4">
                    <h2 class="text-lg">{{ t('Calls') }}</h2>
                </div>
                <ul class="divide-y">
                    <li v-for="c in calls" :key="c.id" class="flex items-center gap-3 px-5 py-3 text-sm">
                        <PhoneIncoming v-if="c.direction === 'in'" class="size-4 text-info" /><PhoneOutgoing
                            v-else
                            class="size-4 text-ok"
                        />
                        <span class="flex-1">{{ c.agent ?? '—' }} · {{ dateTime(c.started_at) }}</span>
                        <span :class="c.is_missed ? 'pill-red' : statusPill(c.status)">{{
                            c.is_missed ? t('Missed') : c.status
                        }}</span>
                        <span class="w-16 text-right tabular-nums">{{ duration(c.talk_seconds) }}</span>
                        <audio
                            v-if="c.has_recording"
                            :src="`/admin/calls/${c.id}/recording`"
                            controls
                            preload="none"
                            class="h-8 w-48"
                        />
                    </li>
                    <li v-if="!calls.length" class="px-5 py-8 text-center text-sm text-muted">
                        {{ t('No calls yet.') }}
                    </li>
                </ul>
            </div>

            <div class="card p-5">
                <h2 class="mb-4 text-lg">{{ t('History') }}</h2>
                <ol class="relative space-y-4 border-l pl-5">
                    <li v-for="(a, i) in activities" :key="i">
                        <span class="absolute -left-[5px] mt-1.5 size-2.5 rounded-full bg-brand" />
                        <p class="text-sm text-ink">
                            <span class="font-medium">{{ t(statusLabel(a.type)) }}</span>
                            <span v-if="a.outcome" :class="statusPill(a.outcome)" class="ml-2">{{
                                t(statusLabel(a.outcome))
                            }}</span>
                        </p>
                        <p v-if="a.note" class="text-sm">{{ a.note }}</p>
                        <p class="text-xs text-muted">{{ a.user ?? t('System') }} · {{ dateTime(a.at) }}</p>
                    </li>
                    <li v-if="!activities.length" class="text-sm text-muted">{{ t('Nothing yet.') }}</li>
                </ol>
            </div>
        </div>
    </div>
</template>
