<script setup lang="ts">
/** Master Admin → Billing → Settings: Softnite's seller details, Razorpay and Zoho Books. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Copy, PlugZap } from '@lucide/vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Settings = {
    seller_name: string;
    seller_gstin: string | null;
    seller_address: string | null;
    seller_state: string | null;
    seller_email: string | null;
    seller_phone: string | null;
    invoice_prefix: string;
    sac_code: string;
    gst_rate: number;
    due_days: number;
    min: number;
    max: number;
    razorpay_key_id: string | null;
    razorpay_secret_saved: boolean;
    webhook_secret_saved: boolean;
    mode: string | null;
    zoho: {
        enabled: boolean;
        data_center: string;
        organization_id: string;
        client_id: string;
        secret_saved: boolean;
        connected: boolean;
    };
};
const props = defineProps<{ settings: Settings; webhookUrl: string; states: string[] }>();
const { t } = useT();
const s = props.settings;

const form = useForm({
    seller_name: s.seller_name,
    seller_gstin: s.seller_gstin ?? '',
    seller_address: s.seller_address ?? '',
    seller_state: s.seller_state ?? '',
    seller_email: s.seller_email ?? '',
    seller_phone: s.seller_phone ?? '',
    invoice_prefix: s.invoice_prefix,
    sac_code: s.sac_code,
    gst_rate: s.gst_rate,
    due_days: s.due_days,
    recharge_min: s.min,
    recharge_max: s.max,
    razorpay_key_id: s.razorpay_key_id ?? '',
    razorpay_key_secret: '',
    razorpay_webhook_secret: '',
    zoho_enabled: s.zoho.enabled,
    zoho_data_center: s.zoho.data_center || 'in',
    zoho_organization_id: s.zoho.organization_id,
    zoho_client_id: s.zoho.client_id,
    zoho_client_secret: '',
    zoho_refresh_token: '',
    zoho_grant_code: '',
});

function copy(text: string) {
    void navigator.clipboard?.writeText(text);
}
</script>

<template>
    <Head :title="t('Billing settings')" />
    <PageHeader :title="t('Billing settings')" :subtitle="t('Printed on every bill, and how payments come in.')">
        <Link href="/master/billing" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Billing') }}</Link>
    </PageHeader>
    <form
        class="max-w-2xl space-y-3 card p-5"
        @submit.prevent="
            form.put('/master/billing/settings', {
                preserveScroll: true,
                onSuccess: () =>
                    form.reset(
                        'razorpay_key_secret',
                        'razorpay_webhook_secret',
                        'zoho_client_secret',
                        'zoho_refresh_token',
                        'zoho_grant_code',
                    ),
            })
        "
    >
        <p class="font-medium text-ink">{{ t('Seller details (on every bill)') }}</p>
        <Field :label="t('Legal name')" :error="form.errors.seller_name"
            ><input v-model="form.seller_name" class="input" required
        /></Field>
        <div class="grid grid-cols-2 gap-3">
            <Field label="GSTIN" :error="form.errors.seller_gstin"
                ><input v-model="form.seller_gstin" class="input uppercase" maxlength="15"
            /></Field>
            <Field :label="t('State')" :error="form.errors.seller_state"
                ><select v-model="form.seller_state" class="input" required>
                    <option v-for="st in states" :key="st" :value="st">{{ st }}</option>
                </select></Field
            >
        </div>
        <Field :label="t('Address')"><textarea v-model="form.seller_address" rows="2" class="input" /></Field>
        <div class="grid grid-cols-2 gap-3">
            <Field :label="t('Email')" :error="form.errors.seller_email"
                ><input v-model="form.seller_email" type="email" class="input"
            /></Field>
            <Field :label="t('Phone')"><input v-model="form.seller_phone" class="input" /></Field>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <Field :label="t('Bill prefix')" :error="form.errors.invoice_prefix"
                ><input v-model="form.invoice_prefix" class="input uppercase" maxlength="8"
            /></Field>
            <Field label="SAC" :error="form.errors.sac_code"><input v-model="form.sac_code" class="input" /></Field>
            <Field :label="t('GST %')" :error="form.errors.gst_rate"
                ><input v-model.number="form.gst_rate" type="number" step="0.01" class="input"
            /></Field>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <Field :label="t('Pay within (days)')" :error="form.errors.due_days"
                ><input v-model.number="form.due_days" type="number" min="0" max="90" class="input"
            /></Field>
            <Field :label="t('Min recharge (₹)')" :error="form.errors.recharge_min"
                ><input v-model.number="form.recharge_min" type="number" class="input"
            /></Field>
            <Field :label="t('Max recharge (₹)')" :error="form.errors.recharge_max"
                ><input v-model.number="form.recharge_max" type="number" class="input"
            /></Field>
        </div>

        <p class="border-t pt-3 font-medium text-ink">
            {{ t("Softnite's Razorpay") }}
            <span v-if="s.mode" :class="s.mode === 'live' ? 'pill-green' : 'pill-amber'">{{
                s.mode.toUpperCase()
            }}</span>
        </p>
        <Field label="Key ID" :error="form.errors.razorpay_key_id"
            ><input v-model="form.razorpay_key_id" class="input" placeholder="rzp_test_… / rzp_live_…"
        /></Field>
        <Field :label="s.razorpay_secret_saved ? t('Key secret (saved — paste only to change)') : t('Key secret')"
            ><input v-model="form.razorpay_key_secret" type="password" class="input" autocomplete="off"
        /></Field>
        <Field
            :label="s.webhook_secret_saved ? t('Webhook secret (saved — paste only to change)') : t('Webhook secret')"
            ><input v-model="form.razorpay_webhook_secret" type="password" class="input" autocomplete="off"
        /></Field>
        <div class="rounded-xl bg-gray-50 p-3 text-xs">
            <p class="text-muted">
                {{ t('Razorpay → Webhooks → add this address with the event payment_link.paid:') }}
            </p>
            <div class="mt-1 flex items-center gap-2">
                <code class="flex-1 truncate">{{ webhookUrl }}</code
                ><button type="button" class="btn-ghost btn-sm" @click="copy(webhookUrl)">
                    <Copy class="size-4" />
                </button>
            </div>
        </div>
        <p class="border-t pt-3 font-medium text-ink">
            {{ t("Softnite's Zoho Books") }}
            <span v-if="s.zoho.connected" class="pill-green">{{ t('Connected') }}</span>
        </p>
        <p class="text-xs text-muted">
            {{
                t(
                    'Every GST bill (recharge / renewal) is copied to Zoho Books with the same number, and its payment when paid. Wallet deductions are not bills.',
                )
            }}
        </p>
        <label class="flex items-center gap-2 text-sm"
            ><input v-model="form.zoho_enabled" type="checkbox" class="size-4 accent-brand" />
            {{ t('Send bills to Zoho Books') }}</label
        >
        <div class="grid grid-cols-2 gap-3">
            <Field :label="t('Data centre')"
                ><select v-model="form.zoho_data_center" class="input">
                    <option value="in">India (.in)</option>
                    <option value="com">US (.com)</option>
                    <option value="eu">EU</option>
                    <option value="au">Australia</option>
                </select></Field
            >
            <Field label="Organization ID" :error="form.errors.zoho_organization_id"
                ><input v-model="form.zoho_organization_id" class="input"
            /></Field>
        </div>
        <Field label="Client ID" :error="form.errors.zoho_client_id"
            ><input v-model="form.zoho_client_id" class="input"
        /></Field>
        <Field :label="s.zoho.secret_saved ? t('Client secret (saved — paste only to change)') : t('Client secret')"
            ><input v-model="form.zoho_client_secret" type="password" class="input" autocomplete="off"
        /></Field>
        <Field
            :label="t('Grant code (from api-console.zoho.in → Self Client, scope ZohoBooks.fullaccess.all)')"
            :hint="t('Paste and Save at once — it is changed into a lasting refresh token.')"
            ><input v-model="form.zoho_grant_code" type="password" class="input" autocomplete="off"
        /></Field>
        <div class="flex gap-2">
            <button
                type="button"
                class="btn-light btn-sm"
                :disabled="!s.zoho.secret_saved"
                @click="router.post('/master/billing/test-zoho', {}, { preserveScroll: true })"
            >
                <PlugZap class="size-4" /> {{ t('Test Zoho') }}
            </button>
            <button
                type="button"
                class="btn-light btn-sm"
                :disabled="!s.zoho.connected"
                @click="router.post('/master/billing/sync-zoho', {}, { preserveScroll: true })"
            >
                {{ t('Send to Zoho now') }}
            </button>
        </div>
        <div class="flex gap-2">
            <button class="btn-primary flex-1" :disabled="form.processing">{{ t('Save') }}</button>
            <button
                type="button"
                class="btn-light"
                :disabled="!s.razorpay_secret_saved"
                @click="router.post('/master/billing/test-razorpay', {}, { preserveScroll: true })"
            >
                <PlugZap class="size-4" /> {{ t('Test') }}
            </button>
        </div>
    </form>
</template>
