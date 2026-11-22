<script setup lang="ts">
/** Leave requests from agents: approve or reject with a short note. Approved leave shows in attendance and payroll. */
import { Head, router } from '@inertiajs/vue3';
import { Check, X } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type LeaveRow = {
    id: number;
    agent: string;
    from: string;
    to: string;
    days: number;
    kind: string;
    reason: string;
    status: string;
    note: string | null;
    decided_by: string | null;
};
const props = defineProps<{
    base: string; // Admin panel or partner portal
    leaves: Paginated<LeaveRow>;
    kinds: Record<string, string>;
    filters: { status?: string };
    pendingCount: number;
}>();
const { t } = useT();
const notes = ref<Record<number, string>>({});
const pills: Record<string, string> = {
    pending: 'pill-amber',
    approved: 'pill-green',
    rejected: 'pill-red',
    cancelled: 'pill-grey',
};

function filter(status: string) {
    router.get(props.base, status ? { status } : {}, { preserveState: true, replace: true });
}

function decide(l: LeaveRow, status: 'approved' | 'rejected') {
    router.put(`${props.base}/${l.id}`, { status, note: notes.value[l.id] ?? '' }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Leave')" />
    <PageHeader :title="t('Leave')" :subtitle="t(':count requests waiting for you', { count: pendingCount })" />

    <div class="mb-4 flex flex-wrap gap-2">
        <button
            v-for="s in ['', 'pending', 'approved', 'rejected']"
            :key="s"
            class="btn-light btn-sm"
            :class="(filters.status ?? '') === s && 'border-brand text-brand'"
            @click="filter(s)"
        >
            {{ s ? t(s.charAt(0).toUpperCase() + s.slice(1)) : t('All') }}
        </button>
    </div>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Dates') }}</th>
                        <th>{{ t('Type') }}</th>
                        <th>{{ t('Reason') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in leaves.data" :key="l.id">
                        <td class="font-medium text-ink">{{ l.agent }}</td>
                        <td class="text-sm whitespace-nowrap">
                            {{ date(l.from) }} – {{ date(l.to) }}
                            <p class="text-xs text-muted">{{ t(':count days', { count: l.days }) }}</p>
                        </td>
                        <td>
                            <span :class="l.kind === 'paid' ? 'pill-blue' : 'pill-grey'">{{
                                t(kinds[l.kind] ?? l.kind)
                            }}</span>
                        </td>
                        <td class="max-w-72 text-sm">
                            {{ l.reason }}
                            <p v-if="l.note" class="text-xs text-muted">{{ t('Reply') }}: {{ l.note }}</p>
                        </td>
                        <td>
                            <span :class="pills[l.status]">{{
                                t(l.status.charAt(0).toUpperCase() + l.status.slice(1))
                            }}</span>
                            <p v-if="l.decided_by" class="text-xs text-muted">{{ l.decided_by }}</p>
                        </td>
                        <td class="whitespace-nowrap">
                            <div v-if="l.status === 'pending'" class="flex items-center gap-2">
                                <input
                                    v-model="notes[l.id]"
                                    class="input w-40 py-1.5 text-sm"
                                    :placeholder="t('Note (optional)')"
                                />
                                <button class="btn-primary btn-sm" @click="decide(l, 'approved')">
                                    <Check class="size-4" /> {{ t('Approve') }}
                                </button>
                                <button class="btn-light btn-sm" @click="decide(l, 'rejected')">
                                    <X class="size-4" /> {{ t('Reject') }}
                                </button>
                            </div>
                            <button
                                v-else-if="l.status === 'approved'"
                                class="btn-ghost btn-sm"
                                @click="decide(l, 'rejected')"
                            >
                                {{ t('Cancel approval') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!leaves.data.length">
                        <td colspan="6" class="py-12 text-center text-muted">{{ t('No leave requests.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="leaves" />
    </div>
</template>
