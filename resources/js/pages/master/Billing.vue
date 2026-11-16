<script setup lang="ts">
/**
 * Master Admin → Billing:
 *   left   Softnite's seller details (printed on every GST bill) and Softnite's Razorpay keys
 *   right  every wallet recharge bill; one paid by bank / UPI / cash is marked paid here (money goes into that wallet)
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Copy, FileText, PlugZap } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Bill = { zoho: string | null; zoho_error: string | null; id: number; no: string; date: string; what: string; amount: number; total: number; status: string; method: string | null; reference: string | null; admin: string; tenant_id: string };
type Settings = {
    seller_name: string; seller_gstin: string | null; seller_address: string | null; seller_state: string | null; seller_email: string | null; seller_phone: string | null;
    invoice_prefix: string; sac_code: string; gst_rate: number; min: number; max: number;
    razorpay_key_id: string | null; razorpay_secret_saved: boolean; webhook_secret_saved: boolean; mode: string | null;
    zoho: { enabled: boolean; data_center: string; organization_id: string; client_id: string; secret_saved: boolean; connected: boolean };
};
const props = defineProps<{ settings: Settings; webhookUrl: string; states: string[]; bills: Paginated<Bill>; filters: { status?: string }; methods: Record<string, string> }>();
const { t } = useT();
const s = props.settings;

const form = useForm({
    seller_name: s.seller_name, seller_gstin: s.seller_gstin ?? '', seller_address: s.seller_address ?? '', seller_state: s.seller_state ?? '',
    seller_email: s.seller_email ?? '', seller_phone: s.seller_phone ?? '', invoice_prefix: s.invoice_prefix, sac_code: s.sac_code,
    gst_rate: s.gst_rate, recharge_min: s.min, recharge_max: s.max,
    razorpay_key_id: s.razorpay_key_id ?? '', razorpay_key_secret: '', razorpay_webhook_secret: '',
    zoho_enabled: s.zoho.enabled, zoho_data_center: s.zoho.data_center || 'in', zoho_organization_id: s.zoho.organization_id, zoho_client_id: s.zoho.client_id,
    zoho_client_secret: '', zoho_refresh_token: '', zoho_grant_code: '',
});
const paying = ref<Bill | null>(null);
const paid = useForm({ method: 'bank', reference: '' });
const pills: Record<string, string> = { paid: 'pill-green', unpaid: 'pill-amber', cancelled: 'pill-grey' };
const labels: Record<string, string> = { paid: 'Paid', unpaid: 'Not paid', cancelled: 'Cancelled' };

function copy(text: string) {
    void navigator.clipboard?.writeText(text);
}

function markPaid() {
    paid.post(`/master/billing/bills/${paying.value?.id}/paid`, { preserveScroll: true, onSuccess: () => { paying.value = null; paid.reset(); } });
}

function cancel(b: Bill) {
    if (confirm(t('Cancel bill :no?', { no: b.no }))) {
        router.post(`/master/billing/bills/${b.id}/cancel`, { reason: 'Cancelled by Master Admin' }, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Billing')" />
    <PageHeader :title="t('Billing')" :subtitle="t('Softnite\'s GST bills for wallet recharges.')" />

    <div class="grid gap-5 xl:grid-cols-[26rem_1fr]">
        <form class="card h-fit space-y-3 p-5" @submit.prevent="form.put('/master/billing/settings', { preserveScroll: true, onSuccess: () => form.reset('razorpay_key_secret', 'razorpay_webhook_secret', 'zoho_client_secret', 'zoho_refresh_token', 'zoho_grant_code') })">
            <p class="font-medium text-ink">{{ t('Seller details (on every bill)') }}</p>
            <Field :label="t('Legal name')" :error="form.errors.seller_name"><input v-model="form.seller_name" class="input" required /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field label="GSTIN" :error="form.errors.seller_gstin"><input v-model="form.seller_gstin" class="input uppercase" maxlength="15" /></Field>
                <Field :label="t('State')" :error="form.errors.seller_state"><select v-model="form.seller_state" class="input" required><option v-for="st in states" :key="st" :value="st">{{ st }}</option></select></Field>
            </div>
            <Field :label="t('Address')"><textarea v-model="form.seller_address" rows="2" class="input" /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Email')" :error="form.errors.seller_email"><input v-model="form.seller_email" type="email" class="input" /></Field>
                <Field :label="t('Phone')"><input v-model="form.seller_phone" class="input" /></Field>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <Field :label="t('Bill prefix')" :error="form.errors.invoice_prefix"><input v-model="form.invoice_prefix" class="input uppercase" maxlength="8" /></Field>
                <Field label="SAC" :error="form.errors.sac_code"><input v-model="form.sac_code" class="input" /></Field>
                <Field :label="t('GST %')" :error="form.errors.gst_rate"><input v-model.number="form.gst_rate" type="number" step="0.01" class="input" /></Field>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Min recharge (₹)')" :error="form.errors.recharge_min"><input v-model.number="form.recharge_min" type="number" class="input" /></Field>
                <Field :label="t('Max recharge (₹)')" :error="form.errors.recharge_max"><input v-model.number="form.recharge_max" type="number" class="input" /></Field>
            </div>

            <p class="border-t pt-3 font-medium text-ink">{{ t('Softnite\'s Razorpay') }} <span v-if="s.mode" :class="s.mode === 'live' ? 'pill-green' : 'pill-amber'">{{ s.mode.toUpperCase() }}</span></p>
            <Field label="Key ID" :error="form.errors.razorpay_key_id"><input v-model="form.razorpay_key_id" class="input" placeholder="rzp_test_… / rzp_live_…" /></Field>
            <Field :label="s.razorpay_secret_saved ? t('Key secret (saved — paste only to change)') : t('Key secret')"><input v-model="form.razorpay_key_secret" type="password" class="input" autocomplete="off" /></Field>
            <Field :label="s.webhook_secret_saved ? t('Webhook secret (saved — paste only to change)') : t('Webhook secret')"><input v-model="form.razorpay_webhook_secret" type="password" class="input" autocomplete="off" /></Field>
            <div class="rounded-xl bg-gray-50 p-3 text-xs">
                <p class="text-muted">{{ t('Razorpay → Webhooks → add this address with the event payment_link.paid:') }}</p>
                <div class="mt-1 flex items-center gap-2"><code class="flex-1 truncate">{{ webhookUrl }}</code><button type="button" class="btn-ghost btn-sm" @click="copy(webhookUrl)"><Copy class="size-4" /></button></div>
            </div>
            <p class="border-t pt-3 font-medium text-ink">{{ t('Softnite\'s Zoho Books') }} <span v-if="s.zoho.connected" class="pill-green">{{ t('Connected') }}</span></p>
            <p class="text-xs text-muted">{{ t('Every GST bill (recharge / renewal) is copied to Zoho Books with the same number, and its payment when paid. Wallet deductions are not bills.') }}</p>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.zoho_enabled" type="checkbox" class="size-4 accent-brand" /> {{ t('Send bills to Zoho Books') }}</label>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Data centre')"><select v-model="form.zoho_data_center" class="input"><option value="in">India (.in)</option><option value="com">US (.com)</option><option value="eu">EU</option><option value="au">Australia</option></select></Field>
                <Field label="Organization ID" :error="form.errors.zoho_organization_id"><input v-model="form.zoho_organization_id" class="input" /></Field>
            </div>
            <Field label="Client ID" :error="form.errors.zoho_client_id"><input v-model="form.zoho_client_id" class="input" /></Field>
            <Field :label="s.zoho.secret_saved ? t('Client secret (saved — paste only to change)') : t('Client secret')"><input v-model="form.zoho_client_secret" type="password" class="input" autocomplete="off" /></Field>
            <Field :label="t('Grant code (from api-console.zoho.in → Self Client, scope ZohoBooks.fullaccess.all)')" :hint="t('Paste and Save at once — it is changed into a lasting refresh token.')"><input v-model="form.zoho_grant_code" type="password" class="input" autocomplete="off" /></Field>
            <div class="flex gap-2">
                <button type="button" class="btn-light btn-sm" :disabled="!s.zoho.secret_saved" @click="router.post('/master/billing/test-zoho', {}, { preserveScroll: true })"><PlugZap class="size-4" /> {{ t('Test Zoho') }}</button>
                <button type="button" class="btn-light btn-sm" :disabled="!s.zoho.connected" @click="router.post('/master/billing/sync-zoho', {}, { preserveScroll: true })">{{ t('Send to Zoho now') }}</button>
            </div>            <div class="flex gap-2">
                <button class="btn-primary flex-1" :disabled="form.processing">{{ t('Save') }}</button>
                <button type="button" class="btn-light" :disabled="!s.razorpay_secret_saved" @click="router.post('/master/billing/test-razorpay', {}, { preserveScroll: true })"><PlugZap class="size-4" /> {{ t('Test') }}</button>
            </div>
        </form>

        <div class="card overflow-hidden">
            <div class="flex flex-wrap gap-2 border-b p-3">
                <button v-for="st in ['', 'unpaid', 'paid', 'cancelled']" :key="st" class="btn-light btn-sm" :class="(filters.status ?? '') === st && 'border-brand text-brand'" @click="router.get('/master/billing', st ? { status: st } : {}, { preserveState: true })">
                    {{ st ? t(labels[st]) : t('All') }}
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ t('Bill') }}</th><th>{{ t('Admin') }}</th><th class="text-right">{{ t('Taxable') }}</th><th class="text-right">{{ t('Total') }}</th><th>{{ t('Status') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="b in bills.data" :key="b.id">
                            <td><p class="font-medium text-ink">{{ b.no }}</p><p class="text-xs text-muted">{{ date(b.date) }} · {{ b.what }}</p></td>
                            <td>{{ b.admin }}</td>
                            <td class="text-right tabular-nums">₹{{ number(b.amount) }}</td>
                            <td class="text-right tabular-nums">₹{{ number(b.total) }}</td>
                            <td><span :class="pills[b.status]">{{ t(labels[b.status] ?? b.status) }}</span><p v-if="b.method" class="text-xs text-muted">{{ b.method }} {{ b.reference }}</p><p v-if="b.zoho" class="text-xs" :class="b.zoho === 'failed' ? 'text-brand' : 'text-muted'" :title="b.zoho_error ?? ''">Zoho: {{ b.zoho }}</p></td>
                            <td class="text-right whitespace-nowrap">
                                <a :href="`/master/billing/bills/${b.id}/pdf`" target="_blank" class="btn-ghost btn-sm"><FileText class="size-4" /> PDF</a>
                                <template v-if="b.status === 'unpaid'">
                                    <button class="btn-ghost btn-sm" @click="paying = b">{{ t('Mark paid') }}</button>
                                    <button class="btn-ghost btn-sm" @click="cancel(b)">{{ t('Cancel') }}</button>
                                </template>
                            </td>
                        </tr>
                        <tr v-if="!bills.data.length"><td colspan="6" class="py-12 text-center text-muted">{{ t('No bills yet.') }}</td></tr>
                    </tbody>
                </table>
            </div>
            <Pagination :page="bills" />
        </div>
    </div>

    <Modal :open="!!paying" :title="t('Mark :no paid', { no: paying?.no ?? '' })" @close="paying = null">
        <form class="space-y-3" @submit.prevent="markPaid">
            <p class="text-sm text-body">{{ paying?.what === 'Wallet recharge' ? t('₹:amount goes into the wallet of :admin.', { amount: number(paying?.amount ?? 0), admin: paying?.admin ?? '' }) : t('The plan of :admin is renewed: :what.', { admin: paying?.admin ?? '', what: paying?.what ?? '' }) }}</p>
            <Field :label="t('Paid by')"><select v-model="paid.method" class="input"><option v-for="(label, key) in methods" :key="key" :value="key">{{ t(label) }}</option></select></Field>
            <Field :label="t('Reference (UTR / cheque no.)')" :error="paid.errors.reference"><input v-model="paid.reference" class="input" required maxlength="100" /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="paying = null">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="paid.processing">{{ t('Mark paid') }}</button></div>
        </form>
    </Modal>
</template>
