<script setup lang="ts">
/** Partner: calls made for my campaigns, with recordings and quality score. Numbers stay masked. */
import { Head } from '@inertiajs/vue3';
import { PhoneIncoming, PhoneMissed, PhoneOutgoing } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime, duration, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { CallRow, Paginated } from '@/types';

defineProps<{ calls: Paginated<CallRow>; qualityPoints: Record<string, string> }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Calls')" />
    <PageHeader :title="t('Calls')" :subtitle="t('Every call made for your campaigns, with its recording.')" />
    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th></th>
                        <th>{{ t('Customer') }}</th>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th class="text-right">{{ t('Talk') }}</th>
                        <th>{{ t('Recording') }}</th>
                        <th>{{ t('Quality') }}</th>
                        <th>{{ t('Time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in calls.data" :key="c.id">
                        <td>
                            <PhoneMissed v-if="c.is_missed" class="size-4 text-brand" /><PhoneIncoming
                                v-else-if="c.direction === 'in'"
                                class="size-4 text-info"
                            /><PhoneOutgoing v-else class="size-4 text-ok" />
                        </td>
                        <td>
                            <p class="text-ink">{{ c.customer }}</p>
                            <p class="text-xs text-muted tabular-nums">{{ c.phone }}</p>
                        </td>
                        <td>{{ c.agent ?? '—' }}</td>
                        <td>
                            <span :class="c.is_missed ? 'pill-red' : statusPill(c.status)">{{
                                c.is_missed ? t('Missed') : c.status
                            }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ duration(c.talk_seconds) }}</td>
                        <td>
                            <audio
                                v-if="c.has_recording"
                                :src="`/partner/calls/${c.id}/recording`"
                                controls
                                preload="none"
                                class="h-8 w-44"
                            /><span v-else class="text-xs text-muted">—</span>
                        </td>
                        <td>{{ c.quality ?? '—' }}</td>
                        <td class="text-xs whitespace-nowrap">{{ dateTime(c.started_at) }}</td>
                    </tr>
                    <tr v-if="!calls.data.length">
                        <td colspan="8" class="py-12 text-center text-muted">{{ t('No calls yet.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="calls" />
    </div>
</template>
