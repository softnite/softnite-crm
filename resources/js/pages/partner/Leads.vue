<script setup lang="ts">
/** Partner → Leads: upload an Excel into a campaign, see the leads (numbers masked), transfer them to another agent. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowRightLeft, FileSpreadsheet, Upload } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { statusLabel, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    name: string | null;
    phone: string;
    state: string | null;
    campaign: string | null;
    agent: string | null;
    status: string;
    is_dnd: boolean;
    is_invalid: boolean;
};
type Filters = { search?: string; campaign_id?: string; agent_id?: string; flag?: string };
const props = defineProps<{
    leads: Paginated<Row>;
    campaigns: { id: number; name: string }[];
    agents: { id: number; name: string; agent_code: string }[];
    filters: Filters;
}>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', campaign_id: '', agent_id: '', flag: '', ...props.filters });
const apply = () =>
    router.get('/partner/leads', Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), {
        preserveState: true,
        replace: true,
    });

const uploadOpen = ref(false);
const upload = useForm({ campaign_id: null as number | null, file: null as File | null });
const transferOpen = ref(false);
const transfer = useForm({ lead_ids: [] as number[], agent_id: null as number | null });
const allChosen = computed(
    () => props.leads.data.length > 0 && props.leads.data.every((lead) => transfer.lead_ids.includes(lead.id)),
);

function toggleAll() {
    transfer.lead_ids = allChosen.value ? [] : props.leads.data.map((lead) => lead.id);
}

function sendFile() {
    upload.post('/partner/leads/upload', {
        forceFormData: true,
        onSuccess: () => {
            uploadOpen.value = false;
            upload.reset();
        },
    });
}

function sendTransfer() {
    transfer.post('/partner/leads/transfer', {
        preserveScroll: true,
        onSuccess: () => {
            transferOpen.value = false;
            transfer.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('Leads')" />
    <PageHeader :title="t('Leads')" :subtitle="t('Customer numbers stay hidden.')">
        <button class="btn-light" :disabled="!transfer.lead_ids.length" @click="transferOpen = true">
            <ArrowRightLeft class="size-4" /> {{ t('Transfer') }}
            <template v-if="transfer.lead_ids.length">({{ transfer.lead_ids.length }})</template>
        </button>
        <button class="btn-primary" @click="uploadOpen = true">
            <Upload class="size-4" /> {{ t('Upload leads') }}
        </button>
    </PageHeader>

    <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
        <input v-model="filter.search" class="input" :placeholder="t('Name')" @change="apply" />
        <select v-model="filter.campaign_id" class="input" @change="apply">
            <option value="">{{ t('All campaigns') }}</option>
            <option v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
        </select>
        <select v-model="filter.agent_id" class="input" @change="apply">
            <option value="">{{ t('All agents') }}</option>
            <option v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
        </select>
        <select v-model="filter.flag" class="input" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option value="ok">{{ t('Can be called') }}</option>
            <option value="dnd">{{ t('DND only') }}</option>
            <option value="invalid">{{ t('Invalid') }}</option>
        </select>
    </form>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>
                            <input
                                type="checkbox"
                                class="size-4 accent-brand"
                                :checked="allChosen"
                                @change="toggleAll"
                            />
                        </th>
                        <th>{{ t('Customer') }}</th>
                        <th>{{ t('Campaign') }}</th>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lead in leads.data" :key="lead.id">
                        <td>
                            <input
                                v-model="transfer.lead_ids"
                                type="checkbox"
                                :value="lead.id"
                                class="size-4 accent-brand"
                                :disabled="lead.is_dnd || lead.is_invalid"
                            />
                        </td>
                        <td>
                            <p class="font-medium text-ink">{{ lead.name ?? t('Customer') }}</p>
                            <p class="text-xs text-muted tabular-nums">{{ lead.phone }} · {{ lead.state ?? '—' }}</p>
                        </td>
                        <td>{{ lead.campaign ?? '—' }}</td>
                        <td>{{ lead.agent ?? '—' }}</td>
                        <td>
                            <span v-if="lead.is_dnd" class="pill-red">DND</span>
                            <span v-else-if="lead.is_invalid" class="pill-red">{{ t('Invalid') }}</span>
                            <span v-else :class="statusPill(lead.status)">{{ t(statusLabel(lead.status)) }}</span>
                        </td>
                    </tr>
                    <tr v-if="!leads.data.length">
                        <td colspan="5" class="py-10 text-center text-muted">{{ t('Nothing here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="leads" />
    </div>

    <Modal :open="uploadOpen" :title="t('Upload leads')" @close="uploadOpen = false">
        <form class="space-y-4" @submit.prevent="sendFile">
            <Field :label="t('Campaign')" :error="upload.errors.campaign_id">
                <select v-model="upload.campaign_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </Field>
            <Field :label="t('Excel file')" :error="upload.errors.file">
                <input
                    type="file"
                    accept=".xlsx,.xls,.csv"
                    class="input"
                    required
                    @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <p class="text-xs text-muted">
                {{ t('Columns: name, mobile, email, state, agent_id (empty = shared out).') }}
                <a href="/partner/leads/template" class="text-brand">
                    <FileSpreadsheet class="inline size-3" /> {{ t('Download the Excel format') }}
                </a>
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="uploadOpen = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="upload.processing">{{ t('Upload') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="transferOpen"
        :title="t('Transfer :count leads', { count: transfer.lead_ids.length })"
        @close="transferOpen = false"
    >
        <form class="space-y-4" @submit.prevent="sendTransfer">
            <Field :label="t('To agent')" :error="transfer.errors.agent_id">
                <select v-model="transfer.agent_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }} ({{ a.agent_code }})</option>
                </select>
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="transferOpen = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="transfer.processing">{{ t('Transfer') }}</button>
            </div>
        </form>
    </Modal>
</template>
