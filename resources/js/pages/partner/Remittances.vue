<script setup lang="ts">
/** Partner → Bank remittance: tell the call center about a payment; see whether it was received. */
import { Head, useForm } from '@inertiajs/vue3';
import { FileText, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date, dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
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
defineProps<{ remittances: Paginated<Row>; modes: Record<string, string>; statuses: Record<string, string> }>();
const { t } = useT();

const open = ref(false);
const form = useForm({
    amount: '' as number | string,
    transaction_id: '',
    mode: 'neft',
    paid_on: '',
    remark: '',
    slip: null as File | null,
});
const pills: Record<string, string> = { open: 'pill-blue', received: 'pill-green', not_received: 'pill-red' };

function save() {
    form.post('/partner/remittances', {
        forceFormData: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('Bank remittance')" />
    <PageHeader :title="t('Bank remittance')" :subtitle="t('Payments you made to the call center.')">
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('Add payment') }}</button>
    </PageHeader>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Payment') }}</th>
                        <th class="text-right">{{ t('Amount') }}</th>
                        <th>{{ t('Remark') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in remittances.data" :key="r.id">
                        <td>
                            <p class="font-medium text-ink">{{ r.transaction_id }}</p>
                            <p class="text-xs text-muted">{{ r.mode }} · {{ date(r.paid_on) }}</p>
                            <a v-if="r.has_slip" :href="`/partner/remittances/${r.id}/slip`" class="text-xs text-brand">
                                <FileText class="inline size-3" /> {{ t('Payment slip') }}
                            </a>
                        </td>
                        <td class="text-right tabular-nums">₹{{ number(r.amount) }}</td>
                        <td>{{ r.remark ?? '—' }}</td>
                        <td>
                            <span :class="pills[r.status]">{{ t(statuses[r.status]) }}</span>
                            <p v-if="r.admin_remark" class="mt-1 text-xs text-muted">
                                {{ r.admin_remark }} · {{ dateTime(r.decided_at) }}
                            </p>
                        </td>
                    </tr>
                    <tr v-if="!remittances.data.length">
                        <td colspan="4" class="py-10 text-center text-muted">{{ t('Nothing here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="remittances" />
    </div>

    <Modal :open="open" :title="t('Add payment')" @close="open = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('Amount (₹)')" :error="form.errors.amount">
                <input v-model="form.amount" type="number" min="1" step="0.01" class="input" required />
            </Field>
            <Field :label="t('Transaction ID')" :error="form.errors.transaction_id">
                <input v-model="form.transaction_id" class="input" required maxlength="60" />
            </Field>
            <Field :label="t('Payment mode')">
                <select v-model="form.mode" class="input">
                    <option v-for="(label, key) in modes" :key="key" :value="key">{{ t(label) }}</option>
                </select>
            </Field>
            <Field :label="t('Payment date')" :error="form.errors.paid_on">
                <input v-model="form.paid_on" type="date" class="input" required />
            </Field>
            <Field class="sm:col-span-2" :label="t('Payment slip (PDF or photo)')" :error="form.errors.slip">
                <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    class="input"
                    @change="form.slip = ($event.target as HTMLInputElement).files?.[0] ?? null"
                />
            </Field>
            <Field class="sm:col-span-2" :label="t('Remark')" :error="form.errors.remark">
                <textarea v-model="form.remark" class="input" rows="2" maxlength="500" />
            </Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Send') }}</button>
            </div>
        </form>
    </Modal>
</template>
