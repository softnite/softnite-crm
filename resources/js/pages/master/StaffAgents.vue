<script setup lang="ts">
/**
 * Master Admin → Softnite staff: every agent of every Admin. Choose who runs each agent's payroll:
 *   Admin     the Admin pays and approves leave (normal)
 *   Softnite  on Softnite's own payroll — leave and salary come to the Master Admin; the Admin still sees the work
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarOff, Users, Wallet } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Agent = { id: number; name: string; agent_code: string | null; is_active: boolean; payroll_by: string };
defineProps<{ admins: { id: string; company_name: string; agents: Agent[]; pending_leave: number }[] }>();
const { t } = useT();

function setPayroll(tenant: string, a: Agent, value: string) {
    router.put(`/master/staff/${tenant}/agents/${a.id}`, { payroll_by: value }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Softnite staff')" />
    <PageHeader
        :title="t('Softnite staff')"
        :subtitle="
            t(
                'Choose which agents are on Softnite\'s own payroll. Their leave and salary are handled here, not by the Admin.',
            )
        "
    >
        <Link href="/master/staff/leaves" class="btn-light"
            ><CalendarOff class="size-4" /> {{ t('Leave requests') }}</Link
        >
    </PageHeader>

    <div class="space-y-5">
        <div v-for="admin in admins" :key="admin.id" class="overflow-hidden card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3">
                <p class="font-medium text-ink">
                    {{ admin.company_name }} <span class="text-xs text-muted">· {{ admin.id }}</span>
                </p>
                <div class="flex gap-2">
                    <span v-if="admin.pending_leave" class="pill-amber">{{
                        t(':count leave requests waiting', { count: admin.pending_leave })
                    }}</span>
                    <Link :href="`/master/staff/${admin.id}/payroll`" class="btn-ghost btn-sm"
                        ><Wallet class="size-4" /> {{ t('Softnite payroll') }}</Link
                    >
                </div>
            </div>
            <EmptyState v-if="!admin.agents.length" :title="t('No agents yet')" :icon="Users" />
            <table v-else class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th>{{ t('Payroll by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in admin.agents" :key="a.id" :class="!a.is_active && 'opacity-50'">
                        <td>
                            <p class="font-medium text-ink">{{ a.name }}</p>
                            <p class="text-xs text-muted">{{ a.agent_code }}</p>
                        </td>
                        <td>
                            <span :class="a.is_active ? 'pill-green' : 'pill-grey'">{{
                                a.is_active ? t('Active') : t('Off')
                            }}</span>
                        </td>
                        <td>
                            <div class="inline-flex rounded-full border bg-gray-50 p-1 text-sm">
                                <button
                                    class="rounded-full px-3 py-1"
                                    :class="a.payroll_by === 'admin' ? 'bg-white text-ink shadow' : 'text-muted'"
                                    @click="setPayroll(admin.id, a, 'admin')"
                                >
                                    {{ t('Admin') }}
                                </button>
                                <button
                                    class="rounded-full px-3 py-1"
                                    :class="a.payroll_by === 'softnite' ? 'bg-brand text-white shadow' : 'text-muted'"
                                    @click="setPayroll(admin.id, a, 'softnite')"
                                >
                                    Softnite
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
