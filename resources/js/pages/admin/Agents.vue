<script setup lang="ts">
/**
 * People of this Admin: agents (human or AI) and sub-admins.
 * An agent has a login ID, the languages they speak, two phone numbers (the operator rings them),
 * whether they take incoming / outgoing calls, and groups.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { Bot, FileSpreadsheet, Headphones, Pencil, Plus, UserCog } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { relative, statusPill } from '@/lib/format';
import type { Language } from '@/types';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Details = {
    mobile: string | null;
    address: string | null;
    pincode: string | null;
    state: string | null;
    agent_service_id: number | null;
    service: string | null;
    grade: string | null;
    price: number | null;
    aadhaar_end: string | null;
    pan: string | null;
    bank_name: string | null;
    ifsc: string | null;
    account_end: string | null;
};
type Person = {
    id: number;
    name: string;
    email: string | null;
    agent_code: string | null;
    role: string;
    agent_kind: string;
    languages: string[] | null;
    phone_1: string | null;
    phone_2: string | null;
    takes_incoming: boolean;
    takes_outgoing: boolean;
    locale: string;
    status: string;
    is_active: boolean;
    payroll_by: string;
    last_seen_at: string | null;
    group_ids: number[];
    groups: string[];
    number_ids: number[];
    numbers: { number: string; direction: string }[];
    menus: string[];
    partner: string | null;
    details: Details;
};

const props = defineProps<{
    people: Person[];
    groups: { id: number; name: string }[];
    numbers: {
        id: number;
        number: string;
        direction: 'in' | 'out';
        label: string | null;
        agent_id: number | null;
        partner_id: number | null;
        holder: string | null;
    }[];
    services: { id: number; name: string; grade: string; price: string }[];
    menus: { key: string; section: string; label: string }[];
    states: string[];
    languages: Language[];
    agentLimit: number | null;
    canManageSubAdmins: boolean;
}>();

const open = ref(false);
const editingId = ref<number | null>(null);
const blank = () => ({
    name: '',
    role: 'agent',
    email: '',
    agent_code: '',
    password: '',
    agent_kind: 'human',
    languages: ['hi'] as string[],
    phone_1: '',
    phone_2: '',
    takes_incoming: true,
    takes_outgoing: true,
    locale: 'en',
    is_active: true,
    group_ids: [] as number[],
    number_ids: [] as number[],
    menus: [] as string[],
    mobile: '',
    address: '',
    pincode: '',
    state: '',
    aadhaar: '',
    agent_service_id: null as number | null,
    pan: '',
    bank_name: '',
    account_number: '',
    ifsc: '',
});
const form = useForm(blank());
const details = ref<Details | null>(null); // saved Aadhaar / account (last digits only)
const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q
        ? props.people.filter((p) =>
              [
                  p.name,
                  p.agent_code,
                  p.email,
                  p.phone_1,
                  p.phone_2,
                  p.partner,
                  p.details.mobile,
                  p.details.state,
                  p.details.service,
              ]
                  .join(' ')
                  .toLowerCase()
                  .includes(q),
          )
        : props.people;
});
const chosenService = computed(() => props.services.find((s) => s.id === form.agent_service_id));
const menuSections = computed(() => [...new Set(props.menus.map((m) => m.section))]);
const activeAgents = computed(() => props.people.filter((p) => p.role === 'agent' && p.is_active).length);
const languageName = (code: string) => props.languages.find((l) => l.code === code)?.english ?? code;

function startNew(role: 'agent' | 'sub_admin' = 'agent') {
    editingId.value = null;
    details.value = null;
    form.defaults({
        ...blank(),
        role,
        agent_code: role === 'agent' ? `A${String(props.people.length + 1).padStart(3, '0')}` : '',
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function startEdit(p: Person) {
    editingId.value = p.id;
    form.defaults({
        name: p.name,
        role: p.role,
        email: p.email ?? '',
        agent_code: p.agent_code ?? '',
        password: '',
        agent_kind: p.agent_kind,
        languages: p.languages ?? [],
        phone_1: p.phone_1 ?? '',
        phone_2: p.phone_2 ?? '',
        takes_incoming: p.takes_incoming,
        takes_outgoing: p.takes_outgoing,
        locale: p.locale,
        is_active: p.is_active,
        group_ids: p.group_ids,
        number_ids: p.number_ids,
        menus: p.menus,
        mobile: p.details.mobile ?? '',
        address: p.details.address ?? '',
        pincode: p.details.pincode ?? '',
        state: p.details.state ?? '',
        aadhaar: '',
        agent_service_id: p.details.agent_service_id,
        pan: p.details.pan ?? '',
        bank_name: p.details.bank_name ?? '',
        account_number: '',
        ifsc: p.details.ifsc ?? '',
    });
    details.value = p.details;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editingId.value) {
        form.put(`/admin/agents/${editingId.value}`, done);
    } else {
        form.post('/admin/agents', done);
    }
}
</script>

<template>
    <Head :title="t('Agents')" />
    <PageHeader
        :title="t('Agents')"
        :subtitle="
            agentLimit
                ? t(':active of :limit agents in your package', { active: activeAgents, limit: agentLimit })
                : t(':count active agents', { count: activeAgents })
        "
    >
        <a href="/admin/agents/export" class="btn-light"
            ><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a
        >
        <button v-if="canManageSubAdmins" class="btn-light" @click="startNew('sub_admin')">
            <UserCog class="size-4" /> {{ t('Add sub-admin') }}
        </button>
        <button class="btn-primary" @click="startNew('agent')"><Plus class="size-4" /> {{ t('Add agent') }}</button>
    </PageHeader>

    <input v-model="search" class="mb-4 input" :placeholder="t('Type to search')" />
    <div class="overflow-hidden card">
        <EmptyState
            v-if="!people.length"
            :title="t('No agents yet')"
            :text="t('Add your telecallers. Each one gets a login ID and the languages they speak.')"
            :icon="Headphones"
        >
            <button class="btn-primary" @click="startNew('agent')"><Plus class="size-4" /> {{ t('Add agent') }}</button>
        </EmptyState>
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Name') }}</th>
                        <th>{{ t('Login') }}</th>
                        <th>{{ t('Languages') }}</th>
                        <th>{{ t('Phones') }}</th>
                        <th>{{ t('Calls') }}</th>
                        <th>{{ t('Departments') }}</th>
                        <th>{{ t('Status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in shown" :key="p.id" :class="!p.is_active && 'opacity-50'">
                        <td>
                            <div class="flex items-center gap-2">
                                <Bot v-if="p.agent_kind === 'ai'" class="size-4 text-info" />
                                <span class="font-medium text-ink">{{ p.name }}</span>
                                <span
                                    v-if="p.payroll_by === 'softnite'"
                                    class="ml-1 pill-blue"
                                    :title="t('Leave and salary are handled by Softnite')"
                                    >{{ t('Softnite payroll') }}</span
                                >
                                <span v-if="p.role === 'sub_admin'" class="pill-blue">{{ t('Sub-admin') }}</span>
                                <span v-if="p.agent_kind === 'ai'" class="pill-blue">{{ t('AI') }}</span>
                            </div>
                            <p v-if="p.details.service" class="text-xs text-muted">
                                {{ p.details.service }} · {{ t('Grade') }} {{ p.details.grade }} · ₹{{
                                    p.details.price
                                }}
                            </p>
                            <p v-if="p.partner" class="text-xs text-muted">{{ t('Partner') }}: {{ p.partner }}</p>
                        </td>
                        <td class="tabular-nums">{{ p.agent_code ?? p.email }}</td>
                        <td class="text-xs">{{ (p.languages ?? []).map(languageName).join(', ') || '—' }}</td>
                        <td class="text-xs tabular-nums">
                            {{ p.phone_1 ?? '—' }}<br />{{ p.phone_2 }}
                            <p v-for="n in p.numbers" :key="n.number" class="text-brand">
                                {{ n.direction === 'in' ? '↓' : '↑' }} {{ n.number }}
                            </p>
                        </td>
                        <td class="text-xs">
                            <span v-if="p.role === 'agent'">{{
                                [p.takes_incoming && 'Incoming', p.takes_outgoing && 'Outgoing']
                                    .filter(Boolean)
                                    .join(' + ')
                            }}</span>
                        </td>
                        <td class="text-xs">{{ p.groups.join(', ') || '—' }}</td>
                        <td>
                            <span v-if="!p.is_active" class="pill-grey">{{ t('Off') }}</span>
                            <span v-else :class="statusPill(p.status)">{{ p.status }}</span>
                            <p class="mt-1 text-[11px] text-muted">seen {{ relative(p.last_seen_at) }}</p>
                        </td>
                        <td class="text-right">
                            <button class="btn-ghost btn-sm" @click="startEdit(p)">
                                <Pencil class="size-4" /> {{ t('Edit') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal
        :open="open"
        :title="
            editingId
                ? t('Edit :name', { name: form.name })
                : form.role === 'agent'
                  ? t('Add agent')
                  : t('Add sub-admin')
        "
        wide
        @close="open = false"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('Full name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required
            /></Field>

            <template v-if="form.role === 'agent'">
                <Field :label="t('Agent type')">
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            class="rounded-xl border px-3 py-2.5 text-sm"
                            :class="form.agent_kind === 'human' ? 'border-brand bg-brand-soft text-brand' : ''"
                            @click="form.agent_kind = 'human'"
                        >
                            <Headphones class="mr-1 inline size-4" /> {{ t('Human') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-xl border px-3 py-2.5 text-sm"
                            :class="form.agent_kind === 'ai' ? 'border-brand bg-brand-soft text-brand' : ''"
                            @click="form.agent_kind = 'ai'"
                        >
                            <Bot class="mr-1 inline size-4" /> {{ t('AI voice') }}
                        </button>
                    </div>
                </Field>
                <Field :label="t('Agent ID (login)')" :hint="t('e.g. SN-A001')" :error="form.errors.agent_code"
                    ><input v-model="form.agent_code" class="input uppercase" required
                /></Field>
            </template>
            <Field v-else :label="t('Login email')" :error="form.errors.email"
                ><input v-model="form.email" type="email" class="input" required
            /></Field>

            <Field
                :label="editingId ? t('New password (leave empty to keep)') : t('Password')"
                :error="form.errors.password"
            >
                <input
                    v-model="form.password"
                    type="text"
                    class="input"
                    :required="!editingId"
                    minlength="6"
                    autocomplete="new-password"
                />
            </Field>

            <template v-if="form.role === 'agent'">
                <Field
                    v-if="form.agent_kind === 'human'"
                    :label="t('Phone 1 (rings first)')"
                    :error="form.errors.phone_1"
                    ><input v-model="form.phone_1" class="input" inputmode="numeric" maxlength="10" required
                /></Field>
                <Field v-if="form.agent_kind === 'human'" :label="t('Phone 2 (backup)')" :error="form.errors.phone_2"
                    ><input v-model="form.phone_2" class="input" inputmode="numeric" maxlength="10" required
                /></Field>

                <div class="sm:col-span-2">
                    <p class="label">{{ t('Languages spoken') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="l in languages"
                            :key="l.code"
                            class="cursor-pointer rounded-full border px-3 py-1.5 text-sm transition"
                            :class="
                                form.languages.includes(l.code)
                                    ? 'border-brand bg-brand-soft text-brand'
                                    : 'hover:border-brand/40'
                            "
                        >
                            <input v-model="form.languages" type="checkbox" :value="l.code" class="hidden" />
                            {{ l.name }}
                        </label>
                    </div>
                    <p v-if="form.errors.languages" class="mt-1 text-xs text-brand">{{ form.errors.languages }}</p>
                </div>

                <div class="flex flex-wrap gap-4 sm:col-span-2">
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.takes_incoming" type="checkbox" class="size-4 accent-brand" />
                        {{ t('Takes incoming calls') }}</label
                    >
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.takes_outgoing" type="checkbox" class="size-4 accent-brand" />
                        {{ t('Gets leads to call') }}</label
                    >
                </div>

                <div v-if="groups.length" class="sm:col-span-2">
                    <p class="label">{{ t('Departments') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="g in groups"
                            :key="g.id"
                            class="cursor-pointer rounded-full border px-3 py-1.5 text-sm"
                            :class="form.group_ids.includes(g.id) ? 'border-brand bg-brand-soft text-brand' : ''"
                        >
                            <input v-model="form.group_ids" type="checkbox" :value="g.id" class="hidden" /> {{ g.name }}
                        </label>
                    </div>
                </div>
            </template>

            <!-- Only numbers Softnite gave this Admin can be chosen -->
            <template v-if="form.role === 'agent'">
                <div v-for="direction in ['in', 'out']" :key="direction">
                    <p class="label">{{ direction === 'in' ? t('Incoming numbers') : t('Outgoing numbers') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="n in numbers.filter(
                                (x) =>
                                    x.direction === direction &&
                                    x.partner_id === null &&
                                    (x.agent_id === null || x.agent_id === editingId),
                            )"
                            :key="n.id"
                            class="cursor-pointer rounded-full border px-3 py-1.5 text-sm tabular-nums"
                            :class="form.number_ids.includes(n.id) ? 'border-brand bg-brand-soft text-brand' : ''"
                            :title="n.label ?? ''"
                        >
                            <input v-model="form.number_ids" type="checkbox" :value="n.id" class="hidden" />
                            {{ n.number }}
                        </label>
                        <p
                            v-if="
                                !numbers.some(
                                    (x) =>
                                        x.direction === direction &&
                                        x.partner_id === null &&
                                        (x.agent_id === null || x.agent_id === editingId),
                                )
                            "
                            class="text-xs text-muted"
                        >
                            {{ t('No free number.') }}
                        </p>
                    </div>
                </div>
            </template>

            <!-- Papers, bank and service of an agent -->
            <template v-if="form.role === 'agent'">
                <Field
                    :label="t('Service and grade')"
                    :hint="chosenService ? `₹${chosenService.price} / ${t('month')}` : ''"
                    :error="form.errors.agent_service_id"
                    ><select v-model="form.agent_service_id" class="input">
                        <option :value="null">—</option>
                        <option v-for="s in services" :key="s.id" :value="s.id">
                            {{ s.name }} · {{ t('Grade') }} {{ s.grade }}
                        </option>
                    </select></Field
                >
                <Field :label="t('Own mobile')" :error="form.errors.mobile"
                    ><input v-model="form.mobile" class="input" inputmode="numeric" maxlength="10"
                /></Field>
                <Field :label="t('Email')" :error="form.errors.email"
                    ><input v-model="form.email" type="email" class="input"
                /></Field>
                <Field :label="t('PIN code')" :error="form.errors.pincode"
                    ><input v-model="form.pincode" class="input" inputmode="numeric" maxlength="6"
                /></Field>
                <Field :label="t('Address')" :error="form.errors.address"
                    ><input v-model="form.address" class="input" maxlength="500"
                /></Field>
                <Field :label="t('State')"
                    ><select v-model="form.state" class="input">
                        <option value="">—</option>
                        <option v-for="s in states" :key="s" :value="s">{{ s }}</option>
                    </select></Field
                >
                <Field
                    :label="t('Aadhaar number')"
                    :hint="
                        details?.aadhaar_end ? t('Saved: :number (empty = keep)', { number: details.aadhaar_end }) : ''
                    "
                    :error="form.errors.aadhaar"
                    ><input v-model="form.aadhaar" class="input" inputmode="numeric" maxlength="12" autocomplete="off"
                /></Field>
                <Field label="PAN" :error="form.errors.pan"
                    ><input v-model="form.pan" class="input uppercase" maxlength="10"
                /></Field>
                <Field :label="t('Bank name')" :error="form.errors.bank_name"
                    ><input v-model="form.bank_name" class="input" maxlength="80"
                /></Field>
                <Field
                    :label="t('Account number')"
                    :hint="
                        details?.account_end ? t('Saved: :number (empty = keep)', { number: details.account_end }) : ''
                    "
                    :error="form.errors.account_number"
                    ><input
                        v-model="form.account_number"
                        class="input"
                        inputmode="numeric"
                        maxlength="20"
                        autocomplete="off"
                /></Field>
                <Field label="IFSC" :error="form.errors.ifsc"
                    ><input v-model="form.ifsc" class="input uppercase" maxlength="11"
                /></Field>
            </template>

            <!-- Menus a sub-admin may open -->
            <template v-else>
                <Field :label="t('Mobile')" :error="form.errors.mobile"
                    ><input v-model="form.mobile" class="input" inputmode="numeric" maxlength="10"
                /></Field>
                <div class="sm:col-span-2">
                    <p class="label">{{ t('Menus this sub-admin may open') }}</p>
                    <div v-for="section in menuSections" :key="section" class="mb-2">
                        <p class="text-xs text-muted">{{ t(section) }}</p>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="m in menus.filter((x) => x.section === section)"
                                :key="m.key"
                                class="cursor-pointer rounded-full border px-3 py-1.5 text-sm"
                                :class="form.menus.includes(m.key) ? 'border-brand bg-brand-soft text-brand' : ''"
                                ><input v-model="form.menus" type="checkbox" :value="m.key" class="hidden" />
                                {{ t(m.label) }}</label
                            >
                        </div>
                    </div>
                </div>
            </template>

            <Field :label="t('App language')">
                <select v-model="form.locale" class="input">
                    <option v-for="l in languages" :key="l.code" :value="l.code">{{ l.name }} · {{ l.english }}</option>
                </select>
            </Field>
            <label class="flex items-center gap-2 self-end pb-3 text-sm"
                ><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" />
                {{ t('Login switched on') }}</label
            >

            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
