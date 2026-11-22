<script setup lang="ts">
/** Table of wallet credits and debits, newest first, with the balance after each one. */
import { dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

export type WalletRow = {
    id: number;
    type: 'credit' | 'debit';
    amount: number;
    balance_after: number;
    reason: string;
    note: string | null;
    at: string;
};
defineProps<{ rows: WalletRow[] }>();
const { t } = useT();
const reasons: Record<string, string> = {
    top_up: 'Money added',
    online: 'Paid online',
    adjustment: 'Adjustment',
    video_call: 'Video call',
    group_video: 'Group video call',
    recording_voice: 'Recording in another language',
    plan_renewal: 'Plan renewal',
    call: 'Call',
    recharge: 'Recharge (GST bill)',
    agent_month: 'Agent month',
    agent_refund: 'Agent day(s) back',
};
</script>

<template>
    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ t('Time') }}</th>
                    <th>{{ t('What') }}</th>
                    <th class="text-right">{{ t('Amount') }}</th>
                    <th class="text-right">{{ t('Balance') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in rows" :key="r.id">
                    <td class="text-xs whitespace-nowrap">{{ dateTime(r.at) }}</td>
                    <td>
                        <p class="text-ink">{{ t(reasons[r.reason] ?? r.reason) }}</p>
                        <p v-if="r.note" class="text-xs text-muted">{{ r.note }}</p>
                    </td>
                    <td
                        class="text-right font-medium tabular-nums"
                        :class="r.type === 'credit' ? 'text-ok' : 'text-brand'"
                    >
                        {{ r.type === 'credit' ? '+' : '−' }}₹{{ number(r.amount) }}
                    </td>
                    <td class="text-right tabular-nums">₹{{ number(r.balance_after) }}</td>
                </tr>
                <tr v-if="!rows.length">
                    <td colspan="4" class="py-12 text-center text-muted">{{ t('No wallet entries yet.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
