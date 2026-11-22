<script setup lang="ts">
/** Client companies (partners): details, assigned agents, services, numbers, portal logins and documents. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet, FileText, Handshake, KeyRound, Pencil, Plus, Power, Trash2, Upload } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Doc = { id: number; type: string; title: string; period: string | null };
type Login = { id: number; name: string; email: string; is_active: boolean };
type Service = { id: number; name: string; grade: string; price: number };
type Agent = { id: number; name: string; agent_code: string; languages: string[] | null; partner_id: number | null };
type Partner = {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    mobile: string | null;
    email: string | null;
    gstin: string | null;
    pan: string | null;
    address: string | null;
    pincode: string | null;
    state: string | null;
    is_active: boolean;
    campaigns_count: number;
    tickets_count: number;
    logins: Login[];
    agents: Agent[];
    services: Service[];
    numbers: string[];
    agent_ids: number[];
    service_ids: number[];
    number_ids: number[];
    documents: Doc[];
};
const props = defineProps<{
    partners: Partner[];
    agents: Agent[];
    services: Service[];
    states: string[];
    documentTypes: Record<string, string>;
    numbers: { id: number; number: string; agent_id: number | null; partner_id: number | null }[];
}>();
const { t } = useT();

const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q
        ? props.partners.filter((p) =>
              [p.code, p.name, p.contact_person, p.mobile, p.email, p.state].join(' ').toLowerCase().includes(q),
          )
        : props.partners;
});

const editOpen = ref(false);
const editingId = ref<number | null>(null);
const blank = () => ({
    code: `P${String(props.partners.length + 1).padStart(3, '0')}`,
    name: '',
    contact_person: '',
    mobile: '',
    email: '',
    gstin: '',
    pan: '',
    address: '',
    pincode: '',
    state: '',
    is_active: true,
    agent_ids: [] as number[],
    service_ids: [] as number[],
    number_ids: [] as number[],
});
const form = useForm(blank());

// An agent or number that is with somebody else is not offered.
const agentOptions = computed(() =>
    props.agents
        .filter((a) => a.partner_id === null || a.partner_id === editingId.value)
        .map((a) => ({ id: a.id, name: a.name, hint: [a.agent_code, ...(a.languages ?? [])].join(' · ') })),
);
const numberOptions = computed(() =>
    props.numbers
        .filter((n) => n.agent_id === null && (n.partner_id === null || n.partner_id === editingId.value))
        .map((n) => ({ id: n.id, name: n.number })),
);
const serviceOptions = computed(() =>
    props.services.map((s) => ({ id: s.id, name: s.name, hint: `${t('Grade')} ${s.grade} · ₹${number(s.price)}` })),
);

const loginFor = ref<Partner | null>(null);
const login = useForm({ name: '', email: '', password: '' });
const passwordFor = ref<Login | null>(null);
const password = useForm({ password: '' });
const docFor = ref<Partner | null>(null);
const doc = useForm({
    owner_type: 'partner',
    owner_id: 0,
    type: 'agreement',
    title: '',
    period: '',
    file: null as File | null,
});

function startEdit(p?: Partner) {
    editingId.value = p?.id ?? null;
    form.defaults(
        p
            ? {
                  code: p.code,
                  name: p.name,
                  contact_person: p.contact_person ?? '',
                  mobile: p.mobile ?? '',
                  email: p.email ?? '',
                  gstin: p.gstin ?? '',
                  pan: p.pan ?? '',
                  address: p.address ?? '',
                  pincode: p.pincode ?? '',
                  state: p.state ?? '',
                  is_active: p.is_active,
                  agent_ids: p.agent_ids,
                  service_ids: p.service_ids,
                  number_ids: p.number_ids,
              }
            : blank(),
    );
    form.reset();
    form.clearErrors();
    editOpen.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (editOpen.value = false) };
    editingId.value ? form.put(`/admin/partners/${editingId.value}`, done) : form.post('/admin/partners', done);
}

function addLogin() {
    login.post(`/admin/partners/${loginFor.value?.id}/logins`, {
        preserveScroll: true,
        onSuccess: () => {
            loginFor.value = null;
            login.reset();
        },
    });
}

function savePassword() {
    password.put(`/admin/partners/logins/${passwordFor.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            passwordFor.value = null;
            password.reset();
        },
    });
}

function openDoc(p: Partner) {
    docFor.value = p;
    doc.owner_id = p.id;
}

function uploadDoc() {
    doc.post('/admin/documents', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            docFor.value = null;
            doc.reset('title', 'period', 'file');
        },
    });
}

function removeDoc(d: Doc) {
    if (window.confirm(t('Remove this document?'))) {
        router.delete(`/admin/documents/${d.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Partners')" />
    <PageHeader
        :title="t('Partners')"
        :subtitle="t('Client companies you run campaigns for. Each can log in to its own portal.')"
    >
        <a href="/admin/partners/export" class="btn-light"
            ><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a
        >
        <button class="btn-primary" @click="startEdit()"><Plus class="size-4" /> {{ t('Add partner') }}</button>
    </PageHeader>

    <input v-model="search" class="mb-4 input" :placeholder="t('Type to search')" />
    <div v-if="!partners.length" class="card">
        <EmptyState
            :title="t('No partners yet')"
            :text="t('Add a client company, link its campaigns, and give it a portal login.')"
            :icon="Handshake"
        />
    </div>
    <div class="grid gap-5 lg:grid-cols-2">
        <div v-for="p in shown" :key="p.id" class="card p-5" :class="!p.is_active && 'opacity-60'">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg">
                        {{ p.name }} <span class="text-sm text-muted">{{ p.code }}</span>
                    </h2>
                    <p class="text-sm text-muted">
                        {{ [p.contact_person, p.mobile, p.email].filter(Boolean).join(' · ') }}
                    </p>
                    <p class="text-xs text-muted">
                        {{
                            [p.gstin && `GSTIN ${p.gstin}`, p.pan && `PAN ${p.pan}`, p.state]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                </div>
                <button class="btn-ghost btn-sm" @click="startEdit(p)">
                    <Pencil class="size-4" /> {{ t('Edit') }}
                </button>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <span class="pill-blue">{{ t(':count campaigns', { count: p.campaigns_count }) }}</span>
                <span :class="p.tickets_count ? 'pill-red' : 'pill-grey'">{{
                    t(':count open tickets', { count: p.tickets_count })
                }}</span>
                <span v-if="!p.is_active" class="pill-grey">{{ t('Off') }}</span>
            </div>
            <dl class="mt-3 space-y-1 text-sm">
                <div class="flex gap-2">
                    <dt class="w-20 shrink-0 text-muted">{{ t('Agents') }}</dt>
                    <dd>{{ p.agents.map((a) => `${a.name} (${a.agent_code})`).join(', ') || '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-20 shrink-0 text-muted">{{ t('Services') }}</dt>
                    <dd>{{ p.services.map((s) => `${s.name} ${s.grade} ₹${number(s.price)}`).join(', ') || '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-20 shrink-0 text-muted">{{ t('Numbers') }}</dt>
                    <dd class="tabular-nums">{{ p.numbers.join(', ') || '—' }}</dd>
                </div>
            </dl>

            <div class="mt-4 border-t pt-3">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-sm font-medium text-ink">{{ t('Portal logins') }}</p>
                    <button class="btn-ghost btn-sm" @click="loginFor = p">
                        <KeyRound class="size-4" /> {{ t('Add login') }}
                    </button>
                </div>
                <div
                    v-for="u in p.logins"
                    :key="u.id"
                    class="flex flex-wrap items-center gap-2 py-0.5 text-sm"
                    :class="!u.is_active && 'opacity-50'"
                >
                    <span class="flex-1"
                        >{{ u.name }} <span class="text-muted">· {{ u.email }}</span></span
                    >
                    <button class="btn-ghost btn-sm" @click="passwordFor = u">
                        <KeyRound class="size-4" /> {{ t('New password') }}
                    </button>
                    <button
                        class="btn-ghost btn-sm"
                        @click="
                            router.put(
                                `/admin/partners/logins/${u.id}`,
                                { is_active: !u.is_active },
                                { preserveScroll: true },
                            )
                        "
                    >
                        <Power class="size-4" /> {{ u.is_active ? t('Deactivate') : t('Activate') }}
                    </button>
                </div>
                <p v-if="!p.logins.length" class="text-xs text-muted">{{ t('No login yet.') }}</p>
            </div>

            <div class="mt-3 border-t pt-3">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-sm font-medium text-ink">{{ t('Documents') }}</p>
                    <button class="btn-ghost btn-sm" @click="openDoc(p)">
                        <Upload class="size-4" /> {{ t('Upload') }}
                    </button>
                </div>
                <div v-for="d in p.documents" :key="d.id" class="flex items-center gap-2 py-1 text-sm">
                    <FileText class="size-4 text-brand" /><a
                        :href="`/documents/${d.id}`"
                        class="flex-1 truncate hover:text-brand"
                        >{{ d.title }}</a
                    ><span class="pill-grey">{{ t(documentTypes[d.type] ?? d.type) }}</span>
                    <button class="btn-ghost p-1" :aria-label="t('Remove')" @click="removeDoc(d)">
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </div>
        </div>
    </div>

    <Modal :open="editOpen" :title="editingId ? t('Edit partner') : t('Add partner')" wide @close="editOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('Company name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required
            /></Field>
            <Field :label="t('Partner ID')" :error="form.errors.code"
                ><input v-model="form.code" class="input uppercase" required maxlength="30"
            /></Field>
            <Field :label="t('Contact person')"><input v-model="form.contact_person" class="input" /></Field>
            <Field :label="t('Mobile')" :error="form.errors.mobile"
                ><input v-model="form.mobile" class="input" inputmode="numeric" maxlength="10"
            /></Field>
            <Field :label="t('Email')" :error="form.errors.email"
                ><input v-model="form.email" type="email" class="input"
            /></Field>
            <Field label="GSTIN" :error="form.errors.gstin"
                ><input v-model="form.gstin" class="input uppercase" maxlength="15"
            /></Field>
            <Field label="PAN" :error="form.errors.pan"
                ><input v-model="form.pan" class="input uppercase" maxlength="10"
            /></Field>
            <Field :label="t('PIN code')" :error="form.errors.pincode"
                ><input v-model="form.pincode" class="input" inputmode="numeric" maxlength="6"
            /></Field>
            <Field :label="t('State')"
                ><select v-model="form.state" class="input">
                    <option value="">—</option>
                    <option v-for="s in states" :key="s" :value="s">{{ s }}</option>
                </select></Field
            >
            <Field class="sm:col-span-2" :label="t('Address')">
                <textarea v-model="form.address" class="input" rows="2" />
            </Field>
            <Field
                class="sm:col-span-2"
                :label="t('Assigned agents')"
                :hint="t('Agents who do not work for another partner.')"
                :error="form.errors.agent_ids"
                ><MultiSelect v-model="form.agent_ids" :options="agentOptions" :empty-text="t('No free agent.')"
            /></Field>
            <Field class="sm:col-span-2" :label="t('Partner services')" :error="form.errors.service_ids"
                ><MultiSelect
                    v-model="form.service_ids"
                    :options="serviceOptions"
                    :empty-text="t('Add partner services in Services and prices.')"
            /></Field>
            <Field class="sm:col-span-2" :label="t('Virtual numbers')" :error="form.errors.number_ids"
                ><MultiSelect v-model="form.number_ids" :options="numberOptions" :empty-text="t('No free number.')"
            /></Field>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"
                ><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> {{ t('Active') }}</label
            >
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="editOpen = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="!!loginFor"
        :title="t('Portal login for :name', { name: loginFor?.name ?? '' })"
        @close="loginFor = null"
    >
        <form class="space-y-4" @submit.prevent="addLogin">
            <Field :label="t('Name')" :error="login.errors.name"
                ><input v-model="login.name" class="input" required
            /></Field>
            <Field :label="t('Login email')" :error="login.errors.email"
                ><input v-model="login.email" type="email" class="input" required
            /></Field>
            <Field :label="t('Password')" :error="login.errors.password"
                ><input v-model="login.password" type="text" class="input" minlength="8" required
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="loginFor = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="login.processing">{{ t('Create login') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="!!passwordFor"
        :title="t('New password for :name', { name: passwordFor?.name ?? '' })"
        @close="passwordFor = null"
    >
        <form class="space-y-4" @submit.prevent="savePassword">
            <Field :label="t('New password')" :error="password.errors.password"
                ><input
                    v-model="password.password"
                    type="text"
                    class="input"
                    minlength="8"
                    required
                    autocomplete="new-password"
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="passwordFor = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="password.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>

    <Modal :open="!!docFor" :title="t('Upload document')" @close="docFor = null">
        <form class="space-y-4" @submit.prevent="uploadDoc">
            <Field :label="t('Type')"
                ><select v-model="doc.type" class="input">
                    <option v-for="(label, key) in documentTypes" :key="key" :value="key">{{ t(label) }}</option>
                </select></Field
            >
            <Field :label="t('Title')" :error="doc.errors.title"
                ><input v-model="doc.title" class="input" required
            /></Field>
            <Field :label="t('Period (optional)')"
                ><input v-model="doc.period" class="input" placeholder="2026-27 Q2"
            /></Field>
            <Field :label="t('File (PDF or photo)')" :error="doc.errors.file"
                ><input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    class="input"
                    required
                    @change="doc.file = ($event.target as HTMLInputElement).files?.[0] ?? null"
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="docFor = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="doc.processing">{{ t('Upload') }}</button>
            </div>
        </form>
    </Modal>
</template>
