<script setup lang="ts">
/** Admin → Agent and partner documents by month and year (payment slips, statements, invoices, credit notes, receipts). */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, Trash2, Upload } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { months, years } from '@/lib/months';
import type { Paginated } from '@/types';

type Paper = {
    id: number;
    type: string;
    month: number;
    year: number;
    owner_name: string;
    owner_code: string | null;
    created_at: string;
};
type Filters = { search?: string; type?: string; month?: string; year?: string };
const props = defineProps<{
    who: 'user' | 'partner';
    papers: Paginated<Paper>;
    types: Record<string, string>;
    owners: { id: number; name: string; code: string | null }[];
    filters: Filters;
}>();
const { t } = useT();

const filter = reactive<Filters>({ search: '', type: '', month: '', year: '', ...props.filters });
const used = () =>
    Object.fromEntries(Object.entries({ who: props.who, ...filter }).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get('/admin/papers', used(), { preserveState: true, replace: true });
const exportUrl = () => `/admin/papers/export?${new URLSearchParams(used())}`;

const open = ref(false);
const form = useForm({
    who: props.who,
    owner_id: null as number | null,
    type: Object.keys(props.types)[0],
    month: new Date().getMonth() + 1,
    year: new Date().getFullYear(),
    file: null as File | null,
});
const ownerOptions = computed(() => props.owners.map((o) => ({ id: o.id, name: o.name, hint: o.code })));

function start() {
    form.who = props.who;
    form.type = Object.keys(props.types)[0];
    form.owner_id = null;
    form.clearErrors();
    open.value = true;
}

function save() {
    form.post('/admin/papers', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset('owner_id', 'file');
        },
    });
}

function remove(paper: Paper) {
    if (window.confirm(t('Remove this document?'))) {
        router.delete(`/admin/documents/${paper.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Agent and partner documents')" />
    <PageHeader
        :title="t('Agent and partner documents')"
        :subtitle="t('Agents see theirs in the app, partners in their portal.')"
    >
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
        <button class="btn-primary" @click="start"><Upload class="size-4" /> {{ t('Upload') }}</button>
    </PageHeader>

    <div class="mb-4 flex flex-wrap gap-2">
        <Link
            v-for="[key, label] in [
                ['user', 'Agent account'],
                ['partner', 'Partner accounts'],
            ]"
            :key="key"
            :href="`/admin/papers?who=${key}`"
            class="btn-light"
            :class="who === key && 'border-brand text-brand'"
        >
            {{ t(label) }}
        </Link>
    </div>
    <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
        <input v-model="filter.search" class="input" :placeholder="t('Name or ID')" @change="apply" />
        <select v-model="filter.type" class="input" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option v-for="(label, key) in types" :key="key" :value="key">{{ t(label) }}</option>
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
                        <th>{{ t('Name') }}</th>
                        <th>{{ t('Document') }}</th>
                        <th>{{ t('Month') }}</th>
                        <th>{{ t('Uploaded on') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in papers.data" :key="p.id">
                        <td>
                            <p class="font-medium text-ink">{{ p.owner_name }}</p>
                            <p class="text-xs text-muted">{{ p.owner_code }}</p>
                        </td>
                        <td>{{ t(types[p.type] ?? p.type) }}</td>
                        <td>{{ t(months[p.month - 1]) }} {{ p.year }}</td>
                        <td class="text-xs">{{ dateTime(p.created_at) }}</td>
                        <td class="text-right whitespace-nowrap">
                            <a :href="`/documents/${p.id}`" class="btn-ghost btn-sm">
                                <Download class="size-4" /> {{ t('View') }}
                            </a>
                            <button class="btn-ghost btn-sm text-brand" @click="remove(p)">
                                <Trash2 class="size-4" /> {{ t('Remove') }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!papers.data.length">
                        <td colspan="5" class="py-10 text-center text-muted">{{ t('Nothing here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="papers" />
    </div>

    <Modal :open="open" :title="t('Upload document')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="who === 'user' ? t('Agent') : t('Partner')" :error="form.errors.owner_id">
                <SearchSelect v-model="form.owner_id" :options="ownerOptions" />
            </Field>
            <Field :label="t('Document')" :error="form.errors.type">
                <select v-model="form.type" class="input">
                    <option v-for="(label, key) in types" :key="key" :value="key">{{ t(label) }}</option>
                </select>
            </Field>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Month')">
                    <select v-model="form.month" class="input">
                        <option v-for="(name, i) in months" :key="name" :value="i + 1">{{ t(name) }}</option>
                    </select>
                </Field>
                <Field :label="t('Year')">
                    <select v-model="form.year" class="input">
                        <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                    </select>
                </Field>
            </div>
            <Field :label="t('File (PDF, photo or Excel)')" :error="form.errors.file">
                <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls"
                    class="input"
                    required
                    @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing || !form.owner_id">{{ t('Upload') }}</button>
            </div>
        </form>
    </Modal>
</template>
