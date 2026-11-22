<script setup lang="ts">
/** Video calls between agents and managers: minutes charged to the wallet, and recordings (kept for keepDays days). */
import { Head } from '@inertiajs/vue3';
import { Video } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime, duration, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    caller: string;
    callee: string;
    status: string;
    at: string;
    seconds: number;
    has_recording: boolean;
    size_mb: number;
    minutes: number;
    amount: number;
};
type GroupRow = {
    id: number;
    title: string;
    starter: string | null;
    people: number;
    open: boolean;
    at: string;
    minutes: number;
    amount: number;
};
defineProps<{
    calls: Paginated<Row>;
    groupCalls: GroupRow[];
    keepDays: number;
    rate: number;
    balance: number;
    enabled: boolean;
}>();
const { t } = useT();
const pills: Record<string, string> = {
    ended: 'pill-green',
    active: 'pill-blue',
    ringing: 'pill-amber',
    missed: 'pill-red',
    declined: 'pill-grey',
};
const labels: Record<string, string> = {
    ended: 'Ended',
    active: 'Live now',
    ringing: 'Ringing',
    missed: 'Missed',
    declined: 'Declined',
};
</script>

<template>
    <Head :title="t('Video calls')" />
    <PageHeader
        :title="t('Video calls')"
        :subtitle="t('Start a video call from Chat. Recordings are kept for :days days.', { days: keepDays })"
    />

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        <span :class="enabled ? 'pill-green' : 'pill-grey'">{{
            enabled ? t('On · ₹:rate per minute', { rate }) : t('Not switched on. Ask Softnite to switch it on.')
        }}</span>
        <span class="pill-blue">{{ t('Wallet') }} ₹{{ number(balance) }}</span>
    </div>

    <div class="overflow-hidden card">
        <EmptyState
            v-if="!calls.data.length"
            :title="t('No video calls yet')"
            :text="t('Open Chat, choose an agent and press Video call.')"
            :icon="Video"
        />
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('From') }}</th>
                        <th>{{ t('To') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th class="text-right">{{ t('Talk') }}</th>
                        <th class="text-right">{{ t('Charged') }}</th>
                        <th>{{ t('Recording') }}</th>
                        <th>{{ t('Time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in calls.data" :key="c.id">
                        <td class="font-medium text-ink">{{ c.caller }}</td>
                        <td>{{ c.callee }}</td>
                        <td>
                            <span :class="pills[c.status]">{{ t(labels[c.status] ?? c.status) }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ duration(c.seconds) }}</td>
                        <td class="text-right tabular-nums">
                            {{ c.amount ? `₹${number(c.amount)} · ${c.minutes} ${t('min')}` : '—' }}
                        </td>
                        <td>
                            <video
                                v-if="c.has_recording"
                                :src="`/admin/video-calls/${c.id}/recording`"
                                controls
                                preload="none"
                                class="h-24 w-40 rounded-lg bg-black"
                            />
                            <span v-else class="text-xs text-muted">—</span>
                            <p v-if="c.has_recording" class="text-xs text-muted">{{ c.size_mb }} MB</p>
                        </td>
                        <td class="text-xs whitespace-nowrap">{{ dateTime(c.at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="calls" />
    </div>

    <div v-if="groupCalls.length" class="mt-6 overflow-hidden card">
        <h2 class="border-b px-5 py-4 text-lg">{{ t('Group video calls') }}</h2>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Call') }}</th>
                        <th>{{ t('Time') }}</th>
                        <th class="text-right">{{ t('People') }}</th>
                        <th class="text-right">{{ t('Minutes') }}</th>
                        <th class="text-right">{{ t('Amount') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="call in groupCalls" :key="call.id">
                        <td>
                            <p class="font-medium text-ink">{{ call.title }}</p>
                            <p class="text-xs text-muted">{{ call.starter }}</p>
                        </td>
                        <td class="text-xs">{{ dateTime(call.at) }}</td>
                        <td class="text-right tabular-nums">{{ call.people }}</td>
                        <td class="text-right tabular-nums">{{ call.minutes }}</td>
                        <td class="text-right tabular-nums">₹{{ number(call.amount) }}</td>
                        <td>
                            <span :class="call.open ? 'pill-blue' : 'pill-green'">
                                {{ call.open ? t('Live now') : t('Ended') }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
