<script setup lang="ts">
/**
 * All leads: filters, Excel upload, add one, give unassigned leads to agents, transfer selected leads.
 * Numbers are masked here too; open a lead and press "Show number" to see it (that is logged).
 */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Contact, Download, FileSpreadsheet, Plus, Search, Shuffle, Upload, UserRoundCheck } from '@lucide/vue';
import { reactive, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime, number, statusLabel, statusPill } from '@/lib/format';
import type { Language, Paginated } from '@/types';

type Row = { id: number; name: string | null; phone: string; state: string | null; language: string | null; source: string; status: string; campaign: string | null; agent: string | null; is_dnd: boolean; is_invalid: boolean; reschedule_at: string | null; attempts: number; created_at: string };

const props = defineProps<{
    leads: Paginated<Row>;
    filters: Record<string, string | undefined>;
    campaigns: { id: number; name: string }[];
    agents: { id: number; name: string; languages: string[] | null }[];
    languages: Language[];
    imports: { id: number; file_name: string; added: number; duplicates: number; dnd: number; invalid: number; created_at: string; campaign: { name: string } | null }[];
    unassigned: number;
}>();

const filter = reactive({ search: '', campaign_id: '', status: '', agent_id: '', source: '', flag: '', ...props.filters });
const selected = ref<number[]>([]);
const uploadOpen = ref(false);
const addOpen = ref(false);
const transferOpen = ref(false);

const upload = useForm({ file: null as File | null, campaign_id: (props.filters.campaign_id as string) || '', assign_now: true });
const add = useForm({ name: '', phone: '', email: '', state: '', city: '', language: '', campaign_id: '' });
const transfer = useForm({ ids: [] as number[], agent_id: '', note: '' });

const statuses = ['new', 'missed_call', 'reschedule', 'qualified', 'not_interested', 'feedback', 'not_connected', 'not_answered'];

function apply() {
    router.get('/admin/leads', Object.fromEntries(Object.entries(filter).filter(([, v]) => v)), { preserveState: true, replace: true });
}

function sendUpload() {
    upload.post('/admin/leads/upload', { forceFormData: true, onSuccess: () => { uploadOpen.value = false; upload.reset('file'); } });
}

function sendAdd() {
    add.post('/admin/leads', { onSuccess: () => { addOpen.value = false; add.reset(); } });
}

function assignAll() {
    router.post('/admin/leads/assign', selected.value.length ? { ids: selected.value } : {}, { preserveScroll: true, onSuccess: () => (selected.value = []) });
}

function sendTransfer() {
    transfer.ids = selected.value;
    transfer.post('/admin/leads/transfer', { preserveScroll: true, onSuccess: () => { transferOpen.value = false; selected.value = []; transfer.reset(); } });
}

function toggleAll(e: Event) {
    selected.value = (e.target as HTMLInputElement).checked ? props.leads.data.map((l) => l.id) : [];
}
</script>

<template>
    <Head title="Leads" />
    <PageHeader title="Leads" :subtitle="`${number(leads.total)} leads · ${number(unassigned)} waiting for an agent`">
        <button class="btn-light" @click="addOpen = true"><Plus class="size-4" /> Add lead</button>
        <button class="btn-primary" @click="uploadOpen = true"><Upload class="size-4" /> Upload Excel</button>
    </PageHeader>

    <!-- Filters -->
    <form class="card mb-4 grid gap-3 p-4 md:grid-cols-6" @submit.prevent="apply">
        <div class="relative md:col-span-2">
            <Search class="pointer-events-none absolute top-3 left-3 size-4 text-muted" />
            <input v-model="filter.search" class="input pl-9" placeholder="Name or last digits of number" />
        </div>
        <select v-model="filter.campaign_id" class="input" @change="apply"><option value="">All campaigns</option><option v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select>
        <select v-model="filter.status" class="input" @change="apply"><option value="">All statuses</option><option v-for="s in statuses" :key="s" :value="s">{{ statusLabel(s) }}</option></select>
        <select v-model="filter.agent_id" class="input" @change="apply"><option value="">All agents</option><option value="none">Not given yet</option><option v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option></select>
        <select v-model="filter.flag" class="input" @change="apply"><option value="">All numbers</option><option value="dnd">DND only</option><option value="invalid">Invalid only</option></select>
    </form>

    <!-- Bulk actions -->
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <button class="btn-light btn-sm" @click="assignAll"><Shuffle class="size-4" /> {{ selected.length ? `Give ${selected.length} selected to agents` : 'Give all waiting leads to agents' }}</button>
        <button class="btn-light btn-sm" :disabled="!selected.length" @click="transferOpen = true"><UserRoundCheck class="size-4" /> Transfer {{ selected.length || '' }}</button>
        <span class="text-xs text-muted">Leads go to agents who speak the lead's language, fewest open leads first.</span>
    </div>

    <div class="card overflow-hidden">
        <EmptyState v-if="!leads.data.length" title="No leads found" text="Upload an Excel file with name and mobile columns, or connect a Facebook lead form in Settings." :icon="Contact">
            <button class="btn-primary" @click="uploadOpen = true"><Upload class="size-4" /> Upload Excel</button>
        </EmptyState>
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th class="w-10"><input type="checkbox" class="size-4 accent-brand" :checked="selected.length === leads.data.length" @change="toggleAll" /></th>
                        <th>Lead</th><th>Campaign</th><th>Lang</th><th>Agent</th><th>Status</th><th>Added</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in leads.data" :key="l.id">
                        <td><input v-model="selected" type="checkbox" :value="l.id" class="size-4 accent-brand" /></td>
                        <td>
                            <Link :href="`/admin/leads/${l.id}`" class="font-medium text-ink hover:text-brand">{{ l.name || 'Customer' }}</Link>
                            <p class="text-xs text-muted tabular-nums">{{ l.phone }} · {{ l.state ?? '' }}</p>
                        </td>
                        <td class="text-xs">{{ l.campaign ?? '—' }}<br /><span class="text-muted">{{ l.source }}</span></td>
                        <td class="text-xs uppercase">{{ l.language ?? '—' }}</td>
                        <td>{{ l.agent ?? '—' }}</td>
                        <td>
                            <span v-if="l.is_dnd" class="pill-red">DND</span>
                            <span v-else-if="l.is_invalid" class="pill-grey">Invalid</span>
                            <span v-else :class="statusPill(l.status)">{{ statusLabel(l.status) }}</span>
                            <p v-if="l.reschedule_at" class="mt-1 text-[11px] text-muted">{{ dateTime(l.reschedule_at) }}</p>
                        </td>
                        <td class="text-xs whitespace-nowrap">{{ dateTime(l.created_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="leads" />
    </div>

    <!-- Upload -->
    <Modal :open="uploadOpen" title="Upload leads (Excel / CSV)" @close="uploadOpen = false">
        <form class="space-y-4" @submit.prevent="sendUpload">
            <label class="flex cursor-pointer flex-col items-center rounded-2xl border-2 border-dashed px-6 py-8 text-center transition hover:border-brand/50 hover:bg-brand-soft/30">
                <FileSpreadsheet class="mb-2 size-8 text-brand" />
                <span class="font-medium text-ink">{{ upload.file ? upload.file.name : 'Choose file' }}</span>
                <span class="mt-1 text-xs text-muted">Columns: name, mobile, email, state, city, language</span>
                <input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="upload.file = ($event.target as HTMLInputElement).files?.[0] ?? null" />
            </label>
            <p v-if="upload.errors.file" class="text-xs text-brand">{{ upload.errors.file }}</p>
            <a href="/admin/leads/template" class="inline-flex items-center gap-1 text-sm text-brand hover:underline"><Download class="size-4" /> Download sample file</a>
            <Field label="Campaign">
                <select v-model="upload.campaign_id" class="input"><option value="">No campaign</option><option v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select>
            </Field>
            <label class="flex items-center gap-2 text-sm"><input v-model="upload.assign_now" type="checkbox" class="size-4 accent-brand" /> Give the new leads to agents straight away</label>
            <p class="rounded-xl bg-gray-50 p-3 text-xs text-muted">Wrong numbers are marked <b>Invalid</b> and numbers on your DND list are marked <b>DND</b> — they are never given to agents. Same number twice in a campaign is skipped.</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="uploadOpen = false">Cancel</button><button class="btn-primary" :disabled="!upload.file || upload.processing">{{ upload.processing ? 'Uploading…' : 'Upload' }}</button></div>
        </form>
        <div v-if="imports.length" class="mt-6 border-t pt-4">
            <p class="label">Last uploads</p>
            <ul class="space-y-2 text-xs">
                <li v-for="i in imports" :key="i.id" class="flex justify-between gap-2"><span class="truncate">{{ i.file_name }}</span><span class="shrink-0 text-muted">+{{ i.added }} · dup {{ i.duplicates }} · DND {{ i.dnd }} · invalid {{ i.invalid }}</span></li>
            </ul>
        </div>
    </Modal>

    <!-- Add one -->
    <Modal :open="addOpen" title="Add a lead" @close="addOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="sendAdd">
            <Field label="Name"><input v-model="add.name" class="input" /></Field>
            <Field label="Mobile" :error="add.errors.phone"><input v-model="add.phone" class="input" inputmode="numeric" required /></Field>
            <Field label="State"><input v-model="add.state" class="input" /></Field>
            <Field label="City"><input v-model="add.city" class="input" /></Field>
            <Field label="Language" hint="Empty = guessed from state">
                <select v-model="add.language" class="input"><option value="">Auto</option><option v-for="l in languages" :key="l.code" :value="l.code">{{ l.english }}</option></select>
            </Field>
            <Field label="Campaign">
                <select v-model="add.campaign_id" class="input"><option value="">None</option><option v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select>
            </Field>
            <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="btn-light" @click="addOpen = false">Cancel</button><button class="btn-primary" :disabled="add.processing">Add</button></div>
        </form>
    </Modal>

    <!-- Transfer -->
    <Modal :open="transferOpen" :title="`Transfer ${selected.length} leads`" @close="transferOpen = false">
        <form class="space-y-4" @submit.prevent="sendTransfer">
            <Field label="To agent" :error="transfer.errors.agent_id">
                <select v-model="transfer.agent_id" class="input" required><option value="">Choose</option><option v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }} ({{ (a.languages ?? []).join(', ') }})</option></select>
            </Field>
            <Field label="Note (optional)"><input v-model="transfer.note" class="input" /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="transferOpen = false">Cancel</button><button class="btn-primary" :disabled="transfer.processing">Transfer</button></div>
        </form>
    </Modal>
</template>
