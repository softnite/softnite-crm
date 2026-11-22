<script setup lang="ts">
/**
 * Salaries: each agent's salary setup (PF / ESI / PT / TDS, bank), advances, the month's salary slips,
 * "mark paid", and the bank file (CSV) to upload in net banking.
 */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, FileSpreadsheet, FileText, HandCoins, Pencil, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Profile = {
    monthly_salary: string;
    pf: boolean;
    esi: boolean;
    pt: boolean;
    tds_percent: string;
    pan: string | null;
    bank_name: string | null;
    ifsc: string | null;
    account_masked: string | null;
};
type Agent = {
    id: number;
    name: string;
    agent_code: string;
    is_active: boolean;
    profile: Profile | null;
    open_advance: number;
};
type Slip = {
    id: number;
    user_id: number;
    user: { name: string; agent_code: string };
    payable_days: string;
    days_in_month: number;
    gross: string;
    pf: string;
    esi: string;
    pt: string;
    tds: string;
    advance: string;
    net: string;
    status: string;
};

// Also used by the Master Admin for agents on Softnite's payroll: base / slipBase point to the master routes.
const props = defineProps<{
    month: string;
    agents: Agent[];
    payslips: Slip[];
    base: string;
    slipBase: string;
    showYear: boolean;
    heading?: string;
}>();
const { t } = useT();

const editing = ref<Agent | null>(null);
const profile = useForm({
    monthly_salary: 0,
    pf: false,
    esi: false,
    pt: false,
    tds_percent: 0,
    pan: '',
    bank_name: '',
    account_number: '',
    ifsc: '',
});
const advanceFor = ref<Agent | null>(null);
const advance = useForm({ date: new Date().toISOString().slice(0, 10), amount: 0, note: '' });

// Deductions typed by hand (only in the Admin's own payroll)
const deducting = ref<Slip | null>(null);
const deductions = useForm({ pf: 0, esi: 0, pt: 0, tds: 0, advance: 0 });
const deductionNames: [keyof Pick<Slip, 'pf' | 'esi' | 'pt' | 'tds' | 'advance'>, string][] = [
    ['esi', 'ESI'],
    ['pf', 'PF'],
    ['pt', 'Professional tax'],
    ['advance', 'Advance'],
    ['tds', 'TDS'],
];
const net = computed(
    () => Number(deducting.value?.gross ?? 0) - deductionNames.reduce((sum, [key]) => sum + Number(deductions[key]), 0),
);

function openDeductions(slip: Slip) {
    deducting.value = slip;
    deductionNames.forEach(([key]) => (deductions[key] = Number(slip[key])));
    deductions.clearErrors();
}

function saveDeductions() {
    deductions.put(`/admin/payroll/payslips/${deducting.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (deducting.value = null),
    });
}

const rupees = (v: string | number) => `₹${number(Math.round(Number(v)))}`;

function edit(a: Agent) {
    editing.value = a;
    const p = a.profile;
    profile.defaults({
        monthly_salary: Number(p?.monthly_salary ?? 0),
        pf: p?.pf ?? false,
        esi: p?.esi ?? false,
        pt: p?.pt ?? false,
        tds_percent: Number(p?.tds_percent ?? 0),
        pan: p?.pan ?? '',
        bank_name: p?.bank_name ?? '',
        account_number: '',
        ifsc: p?.ifsc ?? '',
    });
    profile.reset();
    profile.clearErrors();
}

function saveProfile() {
    profile.put(`${props.base}/profiles/${editing.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function saveAdvance() {
    advance.post(`${props.base}/advances/${advanceFor.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            advanceFor.value = null;
            advance.reset('amount', 'note');
        },
    });
}

function pickMonth(e: Event) {
    router.get(props.base, { month: (e.target as HTMLInputElement).value }, { preserveState: true });
}

function generate() {
    router.post(`${props.base}/generate`, { month: props.month }, { preserveScroll: true });
}

function markPaid(s: Slip) {
    const ref = window.prompt(t('Payment reference (UTR), optional')) ?? '';
    router.post(`${props.base}/payslips/${s.id}/paid`, { payment_ref: ref }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Payroll')" />
    <PageHeader
        :title="heading ?? t('Payroll')"
        :subtitle="t('Salary from attendance, with PF, ESI, PT, TDS and advances.')"
    >
        <a v-if="showYear" :href="`/admin/payroll/export?month=${month}`" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <input :value="month" type="month" class="input w-auto py-2" @change="pickMonth" />
        <button class="btn-primary" @click="generate"><FileText class="size-4" /> {{ t('Make salary slips') }}</button>
    </PageHeader>

    <!-- Salary slips of the month -->
    <div class="mb-6 overflow-hidden card">
        <div class="flex items-center justify-between border-b px-5 py-4">
            <h2 class="text-lg">{{ t('Salary slips') }}</h2>
            <a v-if="payslips.length" :href="`${base}/remittance?month=${month}`" class="btn-light btn-sm"
                ><Download class="size-4" /> {{ t('Bank file (CSV)') }}</a
            >
        </div>
        <EmptyState
            v-if="!payslips.length"
            :title="t('No salary slips for this month')"
            :text="t('Set each agent\'s salary below, then press Make salary slips.')"
            :icon="Wallet"
        />
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th class="text-right">{{ t('Days') }}</th>
                        <th class="text-right">{{ t('Gross') }}</th>
                        <th class="text-right">PF</th>
                        <th class="text-right">ESI</th>
                        <th class="text-right">PT</th>
                        <th class="text-right">TDS</th>
                        <th class="text-right">{{ t('Advance') }}</th>
                        <th class="text-right">{{ t('Net pay') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in payslips" :key="s.id">
                        <td class="font-medium text-ink">{{ s.user.name }}</td>
                        <td class="text-right tabular-nums">{{ s.payable_days }} / {{ s.days_in_month }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.gross) }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.pf) }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.esi) }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.pt) }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.tds) }}</td>
                        <td class="text-right tabular-nums">{{ rupees(s.advance) }}</td>
                        <td class="text-right font-medium text-ink tabular-nums">{{ rupees(s.net) }}</td>
                        <td>
                            <span :class="s.status === 'paid' ? 'pill-green' : 'pill-amber'">{{
                                s.status === 'paid' ? t('Paid') : t('Not paid')
                            }}</span>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <a :href="`${slipBase}/${s.id}`" target="_blank" class="btn-ghost btn-sm">{{
                                t('Slip')
                            }}</a>
                            <a v-if="showYear" :href="`/salary-statement/${s.user_id}`" class="btn-ghost btn-sm">{{
                                t('Year')
                            }}</a>
                            <button
                                v-if="showYear && s.status !== 'paid'"
                                class="btn-ghost btn-sm"
                                @click="openDeductions(s)"
                            >
                                {{ t('Deductions') }}
                            </button>
                            <button v-if="s.status !== 'paid'" class="btn-ghost btn-sm" @click="markPaid(s)">
                                {{ t('Mark paid') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Salary setup per agent -->
    <div class="overflow-hidden card">
        <div class="border-b px-5 py-4">
            <h2 class="text-lg">{{ t('Salary setup') }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Agent') }}</th>
                        <th class="text-right">{{ t('Monthly salary') }}</th>
                        <th>{{ t('Deductions') }}</th>
                        <th>{{ t('Bank') }}</th>
                        <th class="text-right">{{ t('Advance to recover') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in agents" :key="a.id" :class="!a.is_active && 'opacity-50'">
                        <td>
                            <p class="font-medium text-ink">{{ a.name }}</p>
                            <p class="text-xs text-muted">{{ a.agent_code }}</p>
                        </td>
                        <td class="text-right tabular-nums">
                            {{ a.profile ? rupees(a.profile.monthly_salary) : '—' }}
                        </td>
                        <td class="text-xs">
                            <template v-if="a.profile">{{
                                [
                                    a.profile.pf && 'PF',
                                    a.profile.esi && 'ESI',
                                    a.profile.pt && 'PT',
                                    Number(a.profile.tds_percent) > 0 && `TDS ${a.profile.tds_percent}%`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ') || '—'
                            }}</template>
                        </td>
                        <td class="text-xs">
                            {{ a.profile?.bank_name ?? '—' }}
                            <span class="text-muted">{{ a.profile?.account_masked }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ a.open_advance ? rupees(a.open_advance) : '—' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <button class="btn-ghost btn-sm" @click="edit(a)">
                                <Pencil class="size-4" /> {{ t('Salary') }}
                            </button>
                            <button class="btn-ghost btn-sm" @click="advanceFor = a">
                                <HandCoins class="size-4" /> {{ t('Advance') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="!!editing" :title="t('Salary — :name', { name: editing?.name ?? '' })" @close="editing = null">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="saveProfile">
            <Field :label="t('Monthly salary (₹)')" :error="profile.errors.monthly_salary"
                ><input v-model.number="profile.monthly_salary" type="number" min="0" class="input" required
            /></Field>
            <Field :label="t('TDS %')" :error="profile.errors.tds_percent"
                ><input v-model.number="profile.tds_percent" type="number" min="0" max="30" step="0.5" class="input"
            /></Field>
            <div class="flex flex-wrap gap-4 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="profile.pf" type="checkbox" class="size-4 accent-brand" /> PF (12%)</label
                >
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="profile.esi" type="checkbox" class="size-4 accent-brand" /> ESI (0.75%)</label
                >
                <label class="flex items-center gap-2 text-sm"
                    ><input v-model="profile.pt" type="checkbox" class="size-4 accent-brand" />
                    {{ t('Professional tax') }}</label
                >
            </div>
            <Field label="PAN" :error="profile.errors.pan"
                ><input v-model="profile.pan" class="input uppercase" maxlength="10"
            /></Field>
            <Field :label="t('Bank name')"><input v-model="profile.bank_name" class="input" /></Field>
            <Field
                :label="
                    editing?.profile?.account_masked
                        ? t('Account number (saved :masked — type only to change)', {
                              masked: editing.profile.account_masked,
                          })
                        : t('Account number')
                "
                :error="profile.errors.account_number"
            >
                <input v-model="profile.account_number" class="input" inputmode="numeric" autocomplete="off" />
            </Field>
            <Field label="IFSC" :error="profile.errors.ifsc"
                ><input v-model="profile.ifsc" class="input uppercase" maxlength="11"
            /></Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="editing = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="profile.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="!!advanceFor"
        :title="t('Advance — :name', { name: advanceFor?.name ?? '' })"
        @close="advanceFor = null"
    >
        <form class="space-y-4" @submit.prevent="saveAdvance">
            <Field :label="t('Date')"><input v-model="advance.date" type="date" class="input" required /></Field>
            <Field :label="t('Amount (₹)')" :error="advance.errors.amount"
                ><input v-model.number="advance.amount" type="number" min="1" class="input" required
            /></Field>
            <Field :label="t('Note')"><input v-model="advance.note" class="input" /></Field>
            <p class="text-xs text-muted">{{ t('It is taken back in the next salary slip.') }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="advanceFor = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="advance.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="!!deducting"
        :title="t('Deductions — :name', { name: deducting?.user.name ?? '' })"
        @close="deducting = null"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="saveDeductions">
            <Field v-for="[key, label] in deductionNames" :key="key" :label="t(label)" :error="deductions.errors[key]">
                <input v-model.number="deductions[key]" type="number" min="0" step="0.01" class="input" required />
            </Field>
            <p class="self-end text-sm text-body">
                {{ t('Gross') }} {{ rupees(deducting?.gross ?? 0) }} → {{ t('Net pay') }}
                <b class="text-ink">{{ rupees(net) }}</b>
            </p>
            <p class="text-xs text-muted sm:col-span-2">
                {{ t('Typed amounts stay when salary slips are made again.') }}
            </p>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="deducting = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="deductions.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
