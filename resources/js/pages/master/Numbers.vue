<script setup lang="ts">
/**
 * Master Admin → Mobile numbers: every number Softnite owns and which Admin has it.
 * Numbers are given to an Admin on the Admin's form; here they are uploaded, added, edited, switched on / off,
 * released and (only when free) deleted.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CircleCheck,
    FileSpreadsheet,
    PhoneCall,
    PhoneIncoming,
    PhoneOutgoing,
    Pencil,
    Plus,
    Power,
    Smartphone,
    Trash2,
    Undo2,
    Upload,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import StatCard from '@/components/StatCard.vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    number: string;
    direction: 'in' | 'out';
    operator: string | null;
    remark: string | null;
    is_active: boolean;
    tenant_id: string | null;
    admin: string | null;
    assigned_at: string | null;
};
type Filters = { search?: string; direction?: string; state?: string; tenant?: string };
const props = defineProps<{
    numbers: Paginated<Row>;
    totals: { all: number; assigned: number; free: number; off: number };
    admins: { id: string; company_name: string }[];
    filters: Filters;
    uploadProblems: string[];
}>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', direction: '', state: '', tenant: '', ...props.filters });
const usedFilters = () => Object.fromEntries(Object.entries(filter).filter(([, value]) => value));
const apply = () =>
    router.get('/master/numbers', usedFilters(), { preserveState: true, preserveScroll: true, replace: true });
const exportUrl = () => `/master/numbers/export?${new URLSearchParams(usedFilters() as Record<string, string>)}`;

const open = ref(false);
const editing = ref<Row | null>(null);
const form = useForm({ number: '', direction: 'in', operator: '', remark: '' });
const upload = useForm({ file: null as File | null });

function start(row: Row | null) {
    editing.value = row;
    form.defaults({
        number: row?.number ?? '',
        direction: row?.direction ?? 'in',
        operator: row?.operator ?? '',
        remark: row?.remark ?? '',
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(`/master/numbers/${editing.value.id}`, done) : form.post('/master/numbers', done);
}

function sendFile(e: Event) {
    const input = e.target as HTMLInputElement;
    upload.file = input.files?.[0] ?? null;
    upload.post('/master/numbers/import', {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            upload.reset();
            input.value = '';
        },
    });
}

function release(row: Row) {
    if (
        window.confirm(
            t('Take :number back from :admin? Calls on it stop for them.', {
                number: row.number,
                admin: row.admin ?? '',
            }),
        )
    ) {
        router.post(`/master/numbers/${row.id}/release`, {}, { preserveScroll: true });
    }
}

function remove(row: Row) {
    if (window.confirm(t('Delete :number?', { number: row.number }))) {
        router.delete(`/master/numbers/${row.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Mobile numbers')" />
    <PageHeader :title="t('Mobile numbers')" :subtitle="t('All numbers and the Admin each one is given to.')">
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
        <label class="btn-light cursor-pointer"
            ><Upload class="size-4" /> {{ upload.processing ? t('Uploading…') : t('Upload Excel')
            }}<input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="sendFile"
        /></label>
        <button class="btn-primary" @click="start(null)"><Plus class="size-4" /> {{ t('Add number') }}</button>
    </PageHeader>

    <div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard :label="t('All numbers')" :value="totals.all" :icon="Smartphone" />
        <StatCard :label="t('Given to Admins')" :value="totals.assigned" :icon="PhoneCall" tone="blue" />
        <StatCard :label="t('Free')" :value="totals.free" :icon="CircleCheck" tone="green" />
        <StatCard :label="t('Switched off')" :value="totals.off" :icon="Power" tone="amber" />
    </div>

    <p v-if="upload.errors.file" class="mb-3 text-sm text-brand">{{ upload.errors.file }}</p>
    <div v-if="uploadProblems.length" class="mb-5 card p-4 text-sm">
        <p class="font-medium text-ink">{{ t('These rows were skipped:') }}</p>
        <ul class="mt-1 list-inside list-disc text-muted">
            <li v-for="problem in uploadProblems" :key="problem">{{ problem }}</li>
        </ul>
    </div>

    <div class="overflow-hidden card">
        <form class="grid gap-2 border-b p-3 sm:grid-cols-4" @submit.prevent="apply">
            <input
                v-model="filter.search"
                class="input py-2"
                :placeholder="t('Number, operator or Admin')"
                @change="apply"
            />
            <select v-model="filter.direction" class="input py-2" @change="apply">
                <option value="">{{ t('Incoming and outgoing') }}</option>
                <option value="in">{{ t('Incoming') }}</option>
                <option value="out">{{ t('Outgoing') }}</option>
            </select>
            <select v-model="filter.state" class="input py-2" @change="apply">
                <option value="">{{ t('Free and given') }}</option>
                <option value="free">{{ t('Free') }}</option>
                <option value="assigned">{{ t('Given to Admins') }}</option>
                <option value="off">{{ t('Switched off') }}</option>
            </select>
            <select v-model="filter.tenant" class="input py-2" @change="apply">
                <option value="">{{ t('All Admins') }}</option>
                <option v-for="a in admins" :key="a.id" :value="a.id">{{ a.company_name }}</option>
            </select>
        </form>

        <EmptyState
            v-if="!numbers.data.length"
            :title="t('No numbers here')"
            :text="
                t(
                    'Upload an Excel file with the columns number, type (incoming / outgoing), operator, remark — or add one number.',
                )
            "
            :icon="Smartphone"
        >
            <a href="/master/numbers/template" class="btn-light"
                ><FileSpreadsheet class="size-4" /> {{ t('Download the Excel format') }}</a
            >
        </EmptyState>
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead class="max-md:hidden">
                    <tr>
                        <th>{{ t('Number') }}</th>
                        <th>{{ t('Operator') }}</th>
                        <th>{{ t('Given to') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        class="max-md:flex max-md:flex-col max-md:items-start"
                        v-for="n in numbers.data"
                        :key="n.id"
                        :class="!n.is_active && 'opacity-60'"
                    >
                        <td>
                            <p class="font-medium text-ink tabular-nums">{{ n.number }}</p>
                            <p class="flex items-center gap-1 text-xs text-muted">
                                <component
                                    :is="n.direction === 'in' ? PhoneIncoming : PhoneOutgoing"
                                    class="size-3.5"
                                />
                                {{ n.direction === 'in' ? t('Incoming') : t('Outgoing') }}
                            </p>
                        </td>
                        <td>
                            <p>{{ n.operator ?? '—' }}</p>
                            <p class="text-xs text-muted">{{ n.remark }}</p>
                        </td>
                        <td>
                            <template v-if="n.admin"
                                ><p class="font-medium text-ink">{{ n.admin }}</p>
                                <p class="text-xs text-muted">{{ date(n.assigned_at) }}</p></template
                            >
                            <span v-else class="pill-green">{{ t('Free') }}</span>
                        </td>
                        <td>
                            <span :class="n.is_active ? 'pill-green' : 'pill-grey'">{{
                                n.is_active ? t('Active') : t('Off')
                            }}</span>
                        </td>
                        <td>
                            <div class="flex max-w-60 flex-wrap gap-1 md:justify-end">
                                <button class="btn-ghost btn-sm" @click="start(n)">
                                    <Pencil class="size-4" /> {{ t('Edit') }}
                                </button>
                                <button
                                    class="btn-ghost btn-sm"
                                    @click="router.post(`/master/numbers/${n.id}/toggle`, {}, { preserveScroll: true })"
                                >
                                    <Power class="size-4" /> {{ n.is_active ? t('Deactivate') : t('Activate') }}
                                </button>
                                <button v-if="n.admin" class="btn-ghost btn-sm" @click="release(n)">
                                    <Undo2 class="size-4" /> {{ t('Release') }}
                                </button>
                                <button v-else class="btn-ghost btn-sm text-brand" @click="remove(n)">
                                    <Trash2 class="size-4" /> {{ t('Delete') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="numbers" />
    </div>
    <p class="mt-3 text-xs text-muted">
        {{ t('To give numbers to an Admin: Admins → Edit. A number can be deleted only while it is free.') }}
        <a href="/master/numbers/template" class="text-brand">{{ t('Download the Excel format') }}</a>
    </p>

    <Modal
        :open="open"
        :title="editing ? t('Edit :name', { name: editing.number }) : t('Add number')"
        @close="open = false"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field
                :label="t('Number')"
                :hint="editing?.admin ? t('Release it first to change the number or type.') : ''"
                :error="form.errors.number"
                ><input v-model="form.number" class="input" required maxlength="18" :disabled="!!editing?.admin"
            /></Field>
            <Field :label="t('Used for')" :error="form.errors.direction"
                ><select v-model="form.direction" class="input" :disabled="!!editing?.admin">
                    <option value="in">{{ t('Incoming calls') }}</option>
                    <option value="out">{{ t('Outgoing calls') }}</option>
                </select></Field
            >
            <Field :label="t('Operator')" :error="form.errors.operator"
                ><input v-model="form.operator" class="input" maxlength="40" :placeholder="t('e.g. Vodafone Idea')"
            /></Field>
            <Field :label="t('Remark')" :error="form.errors.remark"
                ><input v-model="form.remark" class="input" maxlength="150"
            /></Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
