<script setup lang="ts">
/** Master Admin: leave requests of agents on Softnite's payroll, from every Admin account. Approve or reject here. */
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Check, X } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Leave = {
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
    tenant_id: string;
    admin: string;
};
defineProps<{ leaves: Leave[]; kinds: Record<string, string>; status: string }>();
const { t } = useT();
const notes = ref<Record<string, string>>({});
const pills: Record<string, string> = {
    pending: 'pill-amber',
    approved: 'pill-green',
    rejected: 'pill-red',
    cancelled: 'pill-grey',
};
const key = (l: Leave) => `${l.tenant_id}-${l.id}`;

function decide(l: Leave, status: 'approved' | 'rejected') {
    router.put(
        `/master/staff/${l.tenant_id}/leaves/${l.id}`,
        { status, note: notes.value[key(l)] ?? '' },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('Leave requests')" />
    <PageHeader :title="t('Leave requests')" :subtitle="t('Agents on Softnite\'s payroll, from every Admin.')">
        <Link href="/master/staff" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Softnite staff') }}</Link>
    </PageHeader>

    <div class="mb-4 flex flex-wrap gap-2">
        <button
            v-for="s in ['pending', 'approved', 'rejected', 'all']"
            :key="s"
            class="btn-light btn-sm"
            :class="status === s && 'border-brand text-brand'"
            @click="router.get('/master/staff/leaves', { status: s }, { preserveState: true })"
        >
            {{ t(s.charAt(0).toUpperCase() + s.slice(1)) }}
        </button>
    </div>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Admin') }}</th>
                        <th>{{ t('Dates') }}</th>
                        <th>{{ t('Type') }}</th>
                        <th>{{ t('Reason') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in leaves" :key="key(l)">
                        <td class="font-medium text-ink">{{ l.agent }}</td>
                        <td class="text-sm">{{ l.admin }}</td>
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
                                    v-model="notes[key(l)]"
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
                    <tr v-if="!leaves.length">
                        <td colspan="7" class="py-12 text-center text-muted">{{ t('No leave requests.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
