<script setup lang="ts">
/** Partner → TDS certificates: upload one for a month; see whether it was accepted. */
import { Head, useForm } from '@inertiajs/vue3';
import { Download, Upload } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { months, years } from '@/lib/months';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    month: number;
    year: number;
    remark: string | null;
    status: string;
    admin_remark: string | null;
    decided_at: string | null;
};
defineProps<{ certificates: Paginated<Row>; statuses: Record<string, string> }>();
const { t } = useT();

const open = ref(false);
const form = useForm({
    month: new Date().getMonth() + 1,
    year: new Date().getFullYear(),
    remark: '',
    file: null as File | null,
});
const pills: Record<string, string> = { open: 'pill-blue', accepted: 'pill-green', rejected: 'pill-red' };

function save() {
    form.post('/partner/tds', {
        forceFormData: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('TDS certificates')" />
    <PageHeader :title="t('TDS certificates')">
        <button class="btn-primary" @click="open = true">
            <Upload class="size-4" /> {{ t('Upload certificate') }}
        </button>
    </PageHeader>

    <div class="overflow-hidden card">
        <ul class="divide-y">
            <li v-for="c in certificates.data" :key="c.id" class="flex flex-wrap items-center gap-3 px-5 py-3">
                <div class="flex-1">
                    <p class="font-medium text-ink">{{ t(months[c.month - 1]) }} {{ c.year }}</p>
                    <p class="text-xs text-muted">{{ c.remark }}</p>
                </div>
                <div class="text-right">
                    <span :class="pills[c.status]">{{ t(statuses[c.status]) }}</span>
                    <p v-if="c.admin_remark" class="text-xs text-muted">
                        {{ c.admin_remark }} · {{ dateTime(c.decided_at) }}
                    </p>
                </div>
                <a :href="`/partner/tds/${c.id}/file`" class="btn-ghost btn-sm"><Download class="size-4" /></a>
            </li>
            <li v-if="!certificates.data.length" class="py-10 text-center text-sm text-muted">
                {{ t('Nothing here.') }}
            </li>
        </ul>
        <Pagination :page="certificates" />
    </div>

    <Modal :open="open" :title="t('Upload certificate')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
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
            <Field :label="t('File (PDF or photo)')" :error="form.errors.file">
                <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    class="input"
                    required
                    @change="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <Field :label="t('Remark')"><input v-model="form.remark" class="input" maxlength="500" /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Upload') }}</button>
            </div>
        </form>
    </Modal>
</template>
