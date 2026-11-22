<script setup lang="ts">
/** Admin → Bank remittance: payments partners entered; answer Received or Not received with a remark. */
import { Head, router } from '@inertiajs/vue3';
import { FileSpreadsheet, FileText } from '@lucide/vue';
import { reactive, ref } from 'vue';
import DecideModal from '@/components/DecideModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date, dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    partner: string;
    partner_code: string;
    amount: number;
    transaction_id: string;
    mode: string;
    paid_on: string;
    has_slip: boolean;
    remark: string | null;
    status: string;
    admin_remark: string | null;
    decided_at: string | null;
};
type Filters = { search?: string; status?: string; from?: string; to?: string };
const props = defineProps<{ remittances: Paginated<Row>; statuses: Record<string, string>; filters: Filters }>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', status: '', from: '', to: '', ...props.filters });
const used = () => Object.fromEntries(Object.entries(filter).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get('/admin/remittances', used(), { preserveState: true, replace: true });
const exportUrl = () => `/admin/remittances/export?${new URLSearchParams(used())}`;
const deciding = ref<{ row: Row; status: string } | null>(null);
const pills: Record<string, string> = { open: 'pill-blue', received: 'pill-green', not_received: 'pill-red' };
</script>

<template>
    <Head :title="t('Bank remittance')" />
    <PageHeader :title="t('Bank remittance')" :subtitle="t('Payments your partners entered.')">
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
    </PageHeader>

    <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
        <input v-model="filter.search" class="input" :placeholder="t('Partner, transaction ID')" @change="apply" />
        <select v-model="filter.status" class="input" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
        </select>
        <input v-model="filter.from" type="date" class="input" :aria-label="t('From')" @change="apply" />
        <input v-model="filter.to" type="date" class="input" :aria-label="t('To')" @change="apply" />
    </form>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Partner') }}</th>
                        <th class="text-right">{{ t('Amount') }}</th>
                        <th>{{ t('Payment') }}</th>
                        <th>{{ t('Remark') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in remittances.data" :key="r.id">
                        <td>
                            <p class="font-medium text-ink">{{ r.partner }}</p>
                            <p class="text-xs text-muted">{{ r.partner_code }}</p>
                        </td>
                        <td class="text-right font-medium tabular-nums">₹{{ number(r.amount) }}</td>
                        <td>
                            <p class="text-xs">{{ r.mode }} · {{ date(r.paid_on) }}</p>
                            <p class="text-xs text-muted">{{ r.transaction_id }}</p>
                            <a v-if="r.has_slip" :href="`/admin/remittances/${r.id}/slip`" class="text-xs text-brand">
                                <FileText class="inline size-3" /> {{ t('Payment slip') }}
                            </a>
                        </td>
                        <td class="text-sm">{{ r.remark ?? '—' }}</td>
                        <td>
                            <span :class="pills[r.status]">{{ t(statuses[r.status]) }}</span>
                            <p v-if="r.admin_remark" class="mt-1 text-xs text-muted">
                                {{ r.admin_remark }} · {{ dateTime(r.decided_at) }}
                            </p>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <button class="btn-ghost btn-sm" @click="deciding = { row: r, status: 'received' }">
                                {{ t('Received') }}
                            </button>
                            <button class="btn-ghost btn-sm" @click="deciding = { row: r, status: 'not_received' }">
                                {{ t('Not received') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!remittances.data.length">
                        <td colspan="6" class="py-10 text-center text-muted">{{ t('Nothing here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="remittances" />
    </div>

    <DecideModal
        :url="deciding ? `/admin/remittances/${deciding.row.id}` : null"
        :status="deciding?.status ?? ''"
        :status-label="statuses[deciding?.status ?? ''] ?? ''"
        :title="deciding ? `${deciding.row.partner} ₹${number(deciding.row.amount)}` : ''"
        @close="deciding = null"
    />
</template>
