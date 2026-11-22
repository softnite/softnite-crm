<script setup lang="ts">
/** One bill: what it is for, collect the payment (link / received), email it, Zoho, history, cancel. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, BadgeCheck, Ban, Copy, FileDown, Link2, Mail, RefreshCw } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { billPill, billStatus } from '@/lib/bills';
import { date, dateTime, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Bill = {
    id: number;
    no: string;
    kind: string;
    what: string;
    date: string;
    due_date: string | null;
    period_from: string | null;
    period_to: string | null;
    status: string;
    shown_status: string;
    admin: string;
    tenant_id: string;
    gstin: string | null;
    address: string | null;
    state: string | null;
    email: string | null;
    mobile: string | null;
    notes: string | null;
    lines: { label: string; detail: string; amount: number }[];
    taxable: number;
    gst_rate: number;
    cgst: number;
    sgst: number;
    igst: number;
    total: number;
    method: string | null;
    payment_reference: string | null;
    razorpay_link_url: string | null;
    paid_at: string | null;
    emailed_at: string | null;
    zoho_status: string | null;
    zoho_error: string | null;
    asked_by: string | null;
};
const props = defineProps<{
    bill: Bill;
    admin: { package: string | null; valid_till: string | null; balance: number; status: string } | null;
    methods: Record<string, string>;
    razorpay: { configured: boolean; mode: string | null };
    zohoOn: boolean;
    history: { at: string | null; text: string }[];
    today: string;
}>();
const { t } = useT();

const base = computed(() => `/master/billing/${props.bill.id}`);
const unpaid = computed(() => props.bill.status === 'unpaid');
const busy = ref(false);
const copied = ref(false);
const payOpen = ref(false);
const cancelOpen = ref(false);
const pay = useForm({ method: 'upi', reference: '', paid_on: props.today });
const mail = useForm({ to: props.bill.email ?? '' });
const cancel = useForm({ reason: '' });

function act(what: string) {
    busy.value = true;
    router.post(`${base.value}/${what}`, {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

async function copyLink() {
    await navigator.clipboard?.writeText(props.bill.razorpay_link_url ?? '');
    copied.value = true;
}
</script>

<template>
    <Head :title="bill.no" />
    <PageHeader :title="t('Bill :no', { no: bill.no })" :subtitle="`${bill.admin} · ${bill.what}`">
        <Link href="/master/billing" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Billing') }}</Link>
        <a :href="`/master/billing/bills/${bill.id}/pdf`" target="_blank" class="btn-light"
            ><FileDown class="size-4" /> PDF</a
        >
    </PageHeader>

    <div class="grid gap-5 lg:grid-cols-[1fr_21rem]">
        <div class="space-y-5">
            <div class="space-y-4 card p-5">
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <span :class="billPill[bill.shown_status]">{{ t(billStatus[bill.shown_status]) }}</span
                    ><span class="text-muted"
                        >{{ date(bill.date)
                        }}<template v-if="bill.due_date">
                            · {{ t('due :date', { date: date(bill.due_date) }) }}</template
                        ></span
                    >
                </div>
                <div class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <p class="text-xs text-muted">{{ t('Bill to') }}</p>
                        <p class="font-medium text-ink">
                            {{ bill.admin }} <span class="text-xs text-muted">({{ bill.tenant_id }})</span>
                        </p>
                        <p v-if="bill.gstin">GSTIN {{ bill.gstin }}</p>
                        <p class="text-muted">{{ [bill.address, bill.state].filter(Boolean).join(', ') }}</p>
                        <p class="break-words text-muted">
                            {{ [bill.email, bill.mobile].filter(Boolean).join(' · ') }}
                        </p>
                    </div>
                    <div v-if="bill.kind === 'renewal'">
                        <p class="text-xs text-muted">{{ t('Period') }}</p>
                        <p class="font-medium text-ink">{{ date(bill.period_from) }} – {{ date(bill.period_to) }}</p>
                        <p v-if="unpaid" class="text-xs text-muted">{{ t('Fixed when the payment arrives.') }}</p>
                    </div>
                </div>
                <div class="space-y-2 border-t pt-3 text-sm">
                    <div v-for="line in bill.lines" :key="line.label" class="flex justify-between gap-3">
                        <span
                            ><span class="text-ink">{{ line.label }}</span
                            ><br /><span class="text-xs text-muted">{{ line.detail }}</span></span
                        ><span class="tabular-nums">₹{{ number(line.amount) }}</span>
                    </div>
                </div>
                <div class="ml-auto max-w-xs space-y-1 text-sm">
                    <div class="flex justify-between">
                        <span class="text-muted">{{ t('Taxable') }}</span
                        ><span class="tabular-nums">₹{{ number(bill.taxable) }}</span>
                    </div>
                    <div v-if="bill.igst" class="flex justify-between">
                        <span class="text-muted">IGST {{ bill.gst_rate }}%</span
                        ><span class="tabular-nums">₹{{ number(bill.igst) }}</span>
                    </div>
                    <template v-else
                        ><div class="flex justify-between">
                            <span class="text-muted">CGST {{ bill.gst_rate / 2 }}%</span
                            ><span class="tabular-nums">₹{{ number(bill.cgst) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted">SGST {{ bill.gst_rate / 2 }}%</span
                            ><span class="tabular-nums">₹{{ number(bill.sgst) }}</span>
                        </div></template
                    >
                    <div class="flex justify-between border-t pt-1 text-base font-medium text-ink">
                        <span>{{ t('Total') }}</span
                        ><span class="tabular-nums">₹{{ number(bill.total) }}</span>
                    </div>
                </div>
                <p v-if="bill.notes" class="text-sm whitespace-pre-line text-muted">{{ bill.notes }}</p>
            </div>

            <div v-if="bill.status === 'paid'" class="card p-5 text-sm">
                <p class="flex items-center gap-2 font-medium text-ok">
                    <BadgeCheck class="size-4" /> {{ t('Paid :date', { date: dateTime(bill.paid_at) }) }}
                </p>
                <p class="text-muted">{{ [bill.method, bill.payment_reference].filter(Boolean).join(' · ') }}</p>
            </div>
            <div
                v-if="zohoOn || bill.zoho_status"
                class="flex flex-wrap items-center justify-between gap-3 card p-5 text-sm"
            >
                <div>
                    <p class="font-medium text-ink">Zoho Books</p>
                    <p :class="bill.zoho_status === 'failed' ? 'text-brand' : 'text-muted'">
                        {{ bill.zoho_status ?? t('Not sent yet') }} {{ bill.zoho_error }}
                    </p>
                </div>
                <button v-if="zohoOn" class="btn-light btn-sm" :disabled="busy" @click="act('zoho')">
                    {{ t('Send to Zoho now') }}
                </button>
            </div>
            <div v-if="history.length" class="card p-5 text-sm">
                <p class="mb-2 font-medium text-ink">{{ t('History') }}</p>
                <p v-for="(h, i) in history" :key="i" class="py-0.5">
                    <span class="text-xs text-muted">{{ dateTime(h.at) }}</span> {{ h.text }}
                </p>
            </div>
        </div>

        <div class="space-y-5">
            <div v-if="unpaid" class="space-y-3 card p-5">
                <p class="font-medium text-ink">{{ t('Collect the payment') }}</p>
                <template v-if="razorpay.configured">
                    <template v-if="bill.razorpay_link_url">
                        <div class="flex gap-2">
                            <input :value="bill.razorpay_link_url" readonly class="input py-2 text-xs" /><button
                                class="btn-light px-3"
                                :title="t('Copy')"
                                @click="copyLink"
                            >
                                <Copy class="size-4" />
                            </button>
                        </div>
                        <p v-if="copied" class="text-xs text-ok">{{ t('Link copied.') }}</p>
                        <div class="flex flex-wrap gap-2">
                            <button class="btn-light btn-sm" :disabled="busy" @click="act('check')">
                                <RefreshCw class="size-4" /> {{ t('Check payment') }}</button
                            ><button class="btn-ghost btn-sm" :disabled="busy" @click="act('link')">
                                <Link2 class="size-4" /> {{ t('New link') }}
                            </button>
                        </div>
                    </template>
                    <button v-else class="btn-primary w-full" :disabled="busy" @click="act('link')">
                        <Link2 class="size-4" /> {{ t('Make payment link') }}
                    </button>
                </template>
                <p v-else class="text-sm text-muted">
                    {{ t('For a payment link, add Razorpay keys in Settings.') }}
                    <Link href="/master/billing/settings" class="text-brand">{{ t('Settings') }}</Link>
                </p>
                <button class="btn-light w-full" @click="payOpen = true">
                    <BadgeCheck class="size-4" /> {{ t('Record payment received') }}
                </button>
            </div>
            <form class="space-y-3 card p-5" @submit.prevent="mail.post(`${base}/email`, { preserveScroll: true })">
                <p class="font-medium text-ink">{{ t('Email to the Admin') }}</p>
                <Field :label="t('Email')" :error="mail.errors.to"
                    ><input v-model="mail.to" type="email" class="input" required
                /></Field>
                <button class="btn-light w-full" :disabled="mail.processing">
                    <Mail class="size-4" /> {{ t('Send bill') }}
                </button>
                <p class="text-xs text-muted">
                    {{ t('PDF, and the Pay button while not paid.') }}
                    <template v-if="bill.emailed_at">{{
                        t('Last sent :date.', { date: dateTime(bill.emailed_at) })
                    }}</template>
                </p>
            </form>
            <div v-if="admin" class="space-y-1 card p-5 text-sm">
                <p class="font-medium text-ink">{{ t('Admin now') }}</p>
                <p class="text-muted">
                    {{ admin.package ?? '—' }} · {{ t('Valid till') }} {{ date(admin.valid_till) }}
                </p>
                <p class="text-muted">{{ t('Wallet') }} ₹{{ number(admin.balance) }}</p>
                <Link :href="`/master/billing/create?admin=${bill.tenant_id}`" class="text-brand"
                    >{{ t('New bill for this Admin') }} →</Link
                >
            </div>
            <button v-if="unpaid" class="btn-ghost w-full text-brand" @click="cancelOpen = true">
                <Ban class="size-4" /> {{ t('Cancel bill') }}
            </button>
        </div>
    </div>

    <Modal :open="payOpen" :title="t('Payment received')" @close="payOpen = false">
        <form
            class="space-y-3"
            @submit.prevent="pay.post(`${base}/paid`, { preserveScroll: true, onSuccess: () => (payOpen = false) })"
        >
            <p class="text-sm text-body">
                {{
                    bill.kind === 'renewal'
                        ? t('The Admin is renewed at once. This cannot be undone here.')
                        : t('₹:amount goes into the wallet at once. This cannot be undone here.', {
                              amount: number(bill.taxable),
                          })
                }}
            </p>
            <Field :label="t('Paid by')"
                ><select v-model="pay.method" class="input">
                    <option v-for="(label, key) in methods" :key="key" :value="key">{{ t(label) }}</option>
                </select></Field
            >
            <Field :label="t('Reference (UTR / cheque no.)')" :error="pay.errors.reference"
                ><input v-model="pay.reference" class="input" required maxlength="100"
            /></Field>
            <Field :label="t('Paid on')" :error="pay.errors.paid_on"
                ><input v-model="pay.paid_on" type="date" :max="today" class="input" required
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="payOpen = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="pay.processing">
                    {{ bill.kind === 'renewal' ? t('Mark paid and renew') : t('Mark paid') }}
                </button>
            </div>
        </form>
    </Modal>
    <Modal :open="cancelOpen" :title="t('Cancel bill :no?', { no: bill.no })" @close="cancelOpen = false">
        <form
            class="space-y-3"
            @submit.prevent="
                cancel.post(`${base}/cancel`, { preserveScroll: true, onSuccess: () => (cancelOpen = false) })
            "
        >
            <p class="text-sm text-body">
                {{ t('The bill stays in the list but cannot be paid any more. Its payment link stops.') }}
            </p>
            <Field :label="t('Reason (optional)')"
                ><input v-model="cancel.reason" class="input" maxlength="200"
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="cancelOpen = false">{{ t('Back') }}</button
                ><button class="btn-primary" :disabled="cancel.processing">{{ t('Cancel bill') }}</button>
            </div>
        </form>
    </Modal>
</template>
