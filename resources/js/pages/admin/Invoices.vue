<script setup lang="ts">
/** Bills to partners: list, make a new invoice (lines × rate + GST), mark paid. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Receipt, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Invoice = {
    id: number;
    number: string;
    date: string;
    period: string | null;
    total: string;
    status: string;
    partner: { name: string };
};
const props = defineProps<{
    invoices: Paginated<Invoice>;
    partners: { id: number; name: string }[];
    gstPercent: number;
}>();
const { t } = useT();

const open = ref(false);
const form = useForm({
    partner_id: '' as string | number,
    date: new Date().toISOString().slice(0, 10),
    period: new Date().toLocaleDateString('en-IN', { month: 'long', year: 'numeric' }),
    gst_percent: props.gstPercent,
    items: [{ description: 'Telecalling service — qualified leads', qty: 1, rate: 0 }],
});
const subtotal = computed(() => form.items.reduce((s, i) => s + Number(i.qty) * Number(i.rate), 0));
const total = computed(() => subtotal.value * (1 + Number(form.gst_percent) / 100));
const rupees = (v: string | number) => `₹${number(Math.round(Number(v)))}`;

function save() {
    form.post('/admin/invoices');
}
</script>

<template>
    <Head :title="t('Invoices')" />
    <PageHeader :title="t('Invoices')" :subtitle="t('Bills to your partners, with GST.')">
        <button class="btn-primary" :disabled="!partners.length" @click="open = true">
            <Plus class="size-4" /> {{ t('New invoice') }}
        </button>
    </PageHeader>

    <div class="overflow-hidden card">
        <EmptyState
            v-if="!invoices.data.length"
            :title="t('No invoices yet')"
            :text="partners.length ? '' : t('Add a partner first.')"
            :icon="Receipt"
        />
        <table v-else class="table">
            <thead>
                <tr>
                    <th>{{ t('Number') }}</th>
                    <th>{{ t('Partner') }}</th>
                    <th>{{ t('Date') }}</th>
                    <th>{{ t('Period') }}</th>
                    <th class="text-right">{{ t('Total') }}</th>
                    <th>{{ t('Status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="i in invoices.data" :key="i.id">
                    <td>
                        <Link :href="`/admin/invoices/${i.id}`" class="font-medium text-ink hover:text-brand">{{
                            i.number
                        }}</Link>
                    </td>
                    <td>{{ i.partner.name }}</td>
                    <td>{{ date(i.date) }}</td>
                    <td>{{ i.period ?? '—' }}</td>
                    <td class="text-right font-medium tabular-nums">{{ rupees(i.total) }}</td>
                    <td>
                        <span :class="i.status === 'paid' ? 'pill-green' : 'pill-amber'">{{
                            i.status === 'paid' ? t('Paid') : t('Not paid')
                        }}</span>
                    </td>
                    <td class="text-right">
                        <button
                            v-if="i.status !== 'paid'"
                            class="btn-ghost btn-sm"
                            @click="router.post(`/admin/invoices/${i.id}/paid`, {}, { preserveScroll: true })"
                        >
                            {{ t('Mark paid') }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
        <Pagination :page="invoices" />
    </div>

    <Modal :open="open" :title="t('New invoice')" wide @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-3">
                <Field :label="t('Partner')" :error="form.errors.partner_id">
                    <select v-model="form.partner_id" class="input" required>
                        <option value="">{{ t('Choose') }}</option>
                        <option v-for="p in partners" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </Field>
                <Field :label="t('Date')"><input v-model="form.date" type="date" class="input" required /></Field>
                <Field :label="t('Period')"><input v-model="form.period" class="input" /></Field>
            </div>
            <div>
                <div class="mb-2 grid grid-cols-12 gap-2 text-xs font-medium text-muted">
                    <span class="col-span-7">{{ t('Description') }}</span
                    ><span class="col-span-2">{{ t('Qty') }}</span
                    ><span class="col-span-2">{{ t('Rate (₹)') }}</span>
                </div>
                <div v-for="(item, i) in form.items" :key="i" class="mb-2 grid grid-cols-12 gap-2">
                    <input v-model="item.description" class="col-span-7 input" required />
                    <input
                        v-model.number="item.qty"
                        type="number"
                        min="0"
                        step="0.01"
                        class="col-span-2 input"
                        required
                    />
                    <input
                        v-model.number="item.rate"
                        type="number"
                        min="0"
                        step="0.01"
                        class="col-span-2 input"
                        required
                    />
                    <button
                        type="button"
                        class="col-span-1 btn-ghost p-2"
                        :disabled="form.items.length === 1"
                        :aria-label="t('Remove')"
                        @click="form.items.splice(i, 1)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
                <button
                    type="button"
                    class="btn-ghost btn-sm"
                    @click="form.items.push({ description: '', qty: 1, rate: 0 })"
                >
                    <Plus class="size-4" /> {{ t('Add line') }}
                </button>
            </div>
            <div class="flex flex-wrap items-end justify-between gap-4 border-t pt-4">
                <Field :label="t('GST %')"
                    ><input v-model.number="form.gst_percent" type="number" min="0" max="28" class="input w-28"
                /></Field>
                <div class="text-right text-sm">
                    <p>
                        {{ t('Subtotal') }} <b class="font-medium text-ink">{{ rupees(subtotal) }}</b>
                    </p>
                    <p class="text-xl font-medium text-ink">{{ t('Total') }} {{ rupees(total) }}</p>
                </div>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Make invoice') }}</button>
            </div>
        </form>
    </Modal>
</template>
