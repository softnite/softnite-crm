<script setup lang="ts">
/** Admin → TDS certificates partners uploaded: view, accept or reject with a remark. */
import { Head, router } from '@inertiajs/vue3';
import { Download, FileSpreadsheet } from '@lucide/vue';
import { reactive, ref } from 'vue';
import DecideModal from '@/components/DecideModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { months, years } from '@/lib/months';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    partner: string;
    partner_code: string;
    month: number;
    year: number;
    remark: string | null;
    status: string;
    admin_remark: string | null;
    decided_at: string | null;
    created_at: string;
};
type Filters = { search?: string; status?: string; month?: string; year?: string };
const props = defineProps<{ certificates: Paginated<Row>; statuses: Record<string, string>; filters: Filters }>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', status: '', month: '', year: '', ...props.filters });
const used = () => Object.fromEntries(Object.entries(filter).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get('/admin/tds', used(), { preserveState: true, replace: true });
const exportUrl = () => `/admin/tds/export?${new URLSearchParams(used())}`;
const deciding = ref<{ row: Row; status: string } | null>(null);
const pills: Record<string, string> = { open: 'pill-blue', accepted: 'pill-green', rejected: 'pill-red' };
</script>

<template>
    <Head :title="t('TDS certificates')" />
    <PageHeader :title="t('TDS certificates')" :subtitle="t('Uploaded by your partners.')">
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
    </PageHeader>

    <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
        <input v-model="filter.search" class="input" :placeholder="t('Partner')" @change="apply" />
        <select v-model="filter.status" class="input" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
        </select>
        <select v-model="filter.month" class="input" @change="apply">
            <option value="">{{ t('All months') }}</option>
            <option v-for="(name, i) in months" :key="name" :value="String(i + 1)">{{ t(name) }}</option>
        </select>
        <select v-model="filter.year" class="input" @change="apply">
            <option value="">{{ t('All years') }}</option>
            <option v-for="year in years" :key="year" :value="String(year)">{{ year }}</option>
        </select>
    </form>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Partner') }}</th>
                        <th>{{ t('Month') }}</th>
                        <th>{{ t('Remark') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in certificates.data" :key="c.id">
                        <td>
                            <p class="font-medium text-ink">{{ c.partner }}</p>
                            <p class="text-xs text-muted">{{ c.partner_code }}</p>
                        </td>
                        <td>
                            {{ t(months[c.month - 1]) }} {{ c.year }}
                            <p class="text-xs text-muted">{{ dateTime(c.created_at) }}</p>
                        </td>
                        <td>{{ c.remark ?? '—' }}</td>
                        <td>
                            <span :class="pills[c.status]">{{ t(statuses[c.status]) }}</span>
                            <p v-if="c.admin_remark" class="mt-1 text-xs text-muted">
                                {{ c.admin_remark }} · {{ dateTime(c.decided_at) }}
                            </p>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <a :href="`/admin/tds/${c.id}/file`" class="btn-ghost btn-sm">
                                <Download class="size-4" /> {{ t('View') }}
                            </a>
                            <button class="btn-ghost btn-sm" @click="deciding = { row: c, status: 'accepted' }">
                                {{ t('Accept') }}
                            </button>
                            <button class="btn-ghost btn-sm" @click="deciding = { row: c, status: 'rejected' }">
                                {{ t('Reject') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!certificates.data.length">
                        <td colspan="5" class="py-10 text-center text-muted">{{ t('Nothing here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="certificates" />
    </div>

    <DecideModal
        :url="deciding ? `/admin/tds/${deciding.row.id}` : null"
        :status="deciding?.status ?? ''"
        :status-label="statuses[deciding?.status ?? ''] ?? ''"
        :title="deciding?.row.partner ?? ''"
        @close="deciding = null"
    />
</template>
