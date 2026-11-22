<script setup lang="ts">
/**
 * Master Admin → Billing → New bill: type the Admin's name, choose it, and its details, package and price fill in.
 * The lines, GST and dates come from the server (BillingController::quote), so the bill is exactly what is shown.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Receipt } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Admin = {
    id: string;
    company_name: string;
    contact_person: string;
    email: string;
    mobile: string;
    package_id: number | null;
    package: string | null;
    status: string;
    billing_mode: string;
    address: string | null;
    pincode: string | null;
    state: string | null;
    gstin: string | null;
    valid_till: string | null;
    balance: number;
    partner: string | null;
    human_agents: number;
    ai_agents: number;
    incoming_numbers: number;
    outgoing_numbers: number;
    unpaid: { id: number; no: string; total: number }[];
};
type Quote = {
    lines: { label: string; detail: string; amount: number }[];
    taxable: number;
    gst_rate: number;
    cgst: number;
    sgst: number;
    igst: number;
    total: number;
    from?: string;
    to?: string;
};
const props = defineProps<{
    admins: { id: string; name: string; hint: string }[];
    packages: { id: number; name: string }[];
    preselect: string | null;
    razorpay: { configured: boolean; mode: string | null };
    dueDate: string;
}>();
const { t } = useT();

const form = useForm({
    tenant_id: null as string | null,
    kind: 'renewal',
    package_id: null as number | null,
    months: 12,
    seats: null as number | null,
    ai_seats: null as number | null,
    amount: '' as number | string,
    due_date: props.dueDate,
    notes: '',
    with_link: props.razorpay.configured,
    send_email: true,
});
const admin = ref<Admin | null>(null);
const quote = ref<Quote | null>(null);
const problem = ref('');
const numberOrEmpty = (value: unknown) => (value === null || value === '' ? '' : String(value));

async function getJson<T>(url: string): Promise<T> {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const body = await res.json();
    if (!res.ok) {
        throw new Error(body.message ?? '');
    }

    return body;
}

async function loadAdmin(id: string | null) {
    admin.value = null;
    quote.value = null;
    if (!id) {
        return;
    }
    const found = await getJson<Admin>(`/master/billing/admin/${id}`);
    admin.value = found;
    form.package_id = props.packages.some((p) => p.id === found.package_id) ? found.package_id : null;
    form.seats = Math.max(1, found.human_agents);
    form.ai_seats = found.ai_agents;
    form.amount = '';
}

// The newest question wins: an older, slower answer is ignored.
let asked = 0;
async function loadQuote() {
    const mine = ++asked;
    const ready = admin.value && (form.kind === 'renewal' ? form.package_id && form.months : Number(form.amount) > 0);
    if (!ready) {
        quote.value = null;

        return;
    }
    const params = new URLSearchParams({ kind: form.kind, amount: numberOrEmpty(form.amount) });
    if (form.kind === 'renewal') {
        params.set('package_id', String(form.package_id));
        params.set('months', String(form.months));
        params.set('seats', numberOrEmpty(form.seats));
        params.set('ai_seats', numberOrEmpty(form.ai_seats));
    }
    try {
        const answer = await getJson<Quote>(`/master/billing/quote/${admin.value?.id}?${params}`);
        if (mine === asked) {
            quote.value = answer;
            problem.value = '';
        }
    } catch (e) {
        if (mine === asked) {
            quote.value = null;
            problem.value = (e as Error).message;
        }
    }
}

watch(() => form.tenant_id, loadAdmin);
watch(
    () => [admin.value?.id, form.kind, form.package_id, form.months, form.seats, form.ai_seats, form.amount],
    loadQuote,
);
onMounted(() => {
    if (props.preselect && props.admins.some((a) => a.id === props.preselect)) {
        form.tenant_id = props.preselect;
    }
});

const details = computed<[string, string][]>(() => {
    const a = admin.value;

    return !a
        ? []
        : [
              [t('Contact'), `${a.contact_person} · ${a.mobile}`],
              [t('Email'), a.email],
              [t('Address'), [a.address, a.pincode, a.state].filter(Boolean).join(', ') || '—'],
              ['GSTIN', a.gstin ?? '—'],
              [t('Package'), a.package ?? '—'],
              [t('Valid till'), a.valid_till ? date(a.valid_till) : '—'],
              [t('Agents'), t(':human human · :ai AI', { human: a.human_agents, ai: a.ai_agents })],
              [t('Numbers'), t(':in incoming · :out outgoing', { in: a.incoming_numbers, out: a.outgoing_numbers })],
              [t('Wallet'), `₹${number(a.balance)}`],
              [t('Partner'), a.partner ?? '—'],
          ];
});
</script>

<template>
    <Head :title="t('New bill')" />
    <PageHeader
        :title="t('New bill')"
        :subtitle="t('Choose the Admin; package, price and details fill in. Paid → renewed by itself.')"
    >
        <Link href="/master/billing" class="btn-light"><ArrowLeft class="size-4" /> {{ t('Billing') }}</Link>
    </PageHeader>

    <form class="grid gap-5 lg:grid-cols-[1fr_20rem]" @submit.prevent="form.post('/master/billing')">
        <div class="grid h-fit gap-4 card p-5 sm:grid-cols-2">
            <Field class="sm:col-span-2" :label="t('Admin')" :error="form.errors.tenant_id">
                <SearchSelect v-model="form.tenant_id" :options="admins" :placeholder="t('Type the Admin\'s name')" />
            </Field>
            <dl
                v-if="admin"
                class="grid gap-x-4 gap-y-1 rounded-2xl bg-wash/60 p-4 text-sm sm:col-span-2 xl:grid-cols-2"
            >
                <div v-for="[name, value] in details" :key="name" class="flex gap-2">
                    <dt class="w-20 shrink-0 text-muted">{{ name }}</dt>
                    <dd class="min-w-0 break-words text-ink">{{ value }}</dd>
                </div>
            </dl>
            <p v-if="admin?.unpaid.length" class="rounded-xl bg-warn-soft p-3 text-sm text-warn sm:col-span-2">
                {{ t('Not paid yet:') }}
                <Link v-for="u in admin.unpaid" :key="u.id" :href="`/master/billing/${u.id}`" class="mr-2 underline"
                    >{{ u.no }} ₹{{ number(u.total) }}</Link
                >
            </p>

            <div class="flex gap-2 sm:col-span-2">
                <button
                    v-for="[kind, label] in [
                        ['renewal', 'Package renewal'],
                        ['wallet', 'Wallet recharge'],
                    ]"
                    :key="kind"
                    type="button"
                    class="btn-light"
                    :class="form.kind === kind && 'border-brand text-brand'"
                    @click="
                        form.kind = kind;
                        form.amount = '';
                    "
                >
                    {{ t(label) }}
                </button>
            </div>
            <p
                v-if="admin && form.kind === 'renewal' && admin.billing_mode !== 'invoice'"
                class="rounded-xl bg-warn-soft p-3 text-sm text-warn sm:col-span-2"
            >
                {{
                    t(
                        'This Admin now pays agents from the wallet. When this bill is paid, the Admin moves to renewal billing and agents are no longer taken from the wallet.',
                    )
                }}
            </p>

            <template v-if="form.kind === 'renewal'">
                <Field :label="t('Package')" :error="form.errors.package_id"
                    ><select v-model="form.package_id" class="input" required>
                        <option :value="null" disabled>{{ t('Choose…') }}</option>
                        <option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select></Field
                >
                <Field :label="t('Months')" :error="form.errors.months"
                    ><input v-model.number="form.months" type="number" min="1" max="36" class="input" required
                /></Field>
                <Field :label="t('Human agents')" :error="form.errors.seats"
                    ><input v-model.number="form.seats" type="number" min="0" class="input"
                /></Field>
                <Field :label="t('AI agents')" :error="form.errors.ai_seats"
                    ><input v-model.number="form.ai_seats" type="number" min="0" class="input"
                /></Field>
                <Field
                    :label="t('Own plan price (₹, before GST)')"
                    :hint="t('Empty = the package price. Extra numbers are added to it.')"
                    :error="form.errors.amount"
                    ><input v-model="form.amount" type="number" min="1" step="0.01" class="input"
                /></Field>
            </template>
            <Field v-else :label="t('Wallet amount (₹, before GST)')" :error="form.errors.amount"
                ><input v-model="form.amount" type="number" min="1" step="0.01" class="input" required
            /></Field>

            <Field :label="t('Pay by')" :error="form.errors.due_date"
                ><input v-model="form.due_date" type="date" class="input" required
            /></Field>
            <Field class="sm:col-span-2" :label="t('Note on the bill (optional)')" :error="form.errors.notes">
                <textarea v-model="form.notes" rows="2" class="input" maxlength="300" />
            </Field>
            <label class="flex items-center gap-2 text-sm" :class="!razorpay.configured && 'opacity-50'"
                ><input
                    v-model="form.with_link"
                    type="checkbox"
                    class="size-4 accent-brand"
                    :disabled="!razorpay.configured"
                />
                {{ t('Make a Razorpay payment link') }}
                <span v-if="razorpay.mode" class="pill-grey">{{ razorpay.mode }}</span></label
            >
            <label class="flex items-center gap-2 text-sm"
                ><input v-model="form.send_email" type="checkbox" class="size-4 accent-brand" />
                {{ t('Email the bill and link to the Admin') }}</label
            >
        </div>

        <div class="h-fit space-y-2 card p-5 text-sm">
            <p class="flex items-center gap-2 font-medium text-ink">
                <Receipt class="size-4 text-brand" /> {{ t('Summary') }}
            </p>
            <p v-if="!quote" class="text-muted">{{ problem || t('Choose the Admin and the package.') }}</p>
            <template v-else>
                <div v-for="line in quote.lines" :key="line.label" class="flex justify-between gap-3">
                    <span
                        ><span class="text-ink">{{ line.label }}</span
                        ><br /><span class="text-xs text-muted">{{ line.detail }}</span></span
                    ><span class="tabular-nums">₹{{ number(line.amount) }}</span>
                </div>
                <div class="flex justify-between border-t pt-2">
                    <span class="text-muted">{{ t('Taxable') }}</span
                    ><span class="tabular-nums">₹{{ number(quote.taxable) }}</span>
                </div>
                <div v-if="quote.igst" class="flex justify-between">
                    <span class="text-muted">IGST {{ quote.gst_rate }}%</span
                    ><span class="tabular-nums">₹{{ number(quote.igst) }}</span>
                </div>
                <template v-else>
                    <div class="flex justify-between">
                        <span class="text-muted">CGST {{ quote.gst_rate / 2 }}%</span
                        ><span class="tabular-nums">₹{{ number(quote.cgst) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted">SGST {{ quote.gst_rate / 2 }}%</span
                        ><span class="tabular-nums">₹{{ number(quote.sgst) }}</span>
                    </div>
                </template>
                <div class="flex justify-between border-t pt-2 text-base font-medium text-ink">
                    <span>{{ t('Total') }}</span
                    ><span class="tabular-nums">₹{{ number(quote.total) }}</span>
                </div>
                <p v-if="quote.from && quote.to" class="text-xs text-muted">
                    {{
                        t('Valid :from to :to, fixed when the payment arrives.', {
                            from: date(quote.from),
                            to: date(quote.to),
                        })
                    }}
                </p>
            </template>
            <button class="mt-2 btn-primary w-full" :disabled="form.processing || !quote">
                {{ form.processing ? t('Making the bill…') : t('Make bill') }}
            </button>
        </div>
    </form>
</template>
