<script setup lang="ts">
/** Client companies (partners): details, portal logins and documents (agreements, KYC, TDS certificates). */
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileText, Handshake, KeyRound, Pencil, Plus, Trash2, Upload } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Doc = { id: number; type: string; title: string; period: string | null };
type Partner = {
    id: number; name: string; contact_person: string | null; mobile: string | null; email: string | null; gstin: string | null;
    address: string | null; state: string | null; is_active: boolean; campaigns_count: number; tickets_count: number;
    users: { id: number; name: string; email: string; is_active: boolean }[]; documents: Doc[];
};

defineProps<{ partners: Partner[]; documentTypes: Record<string, string> }>();
const { t } = useT();

const editOpen = ref(false);
const editingId = ref<number | null>(null);
const form = useForm({ name: '', contact_person: '', mobile: '', email: '', gstin: '', address: '', state: '', is_active: true });
const loginFor = ref<Partner | null>(null);
const login = useForm({ name: '', email: '', password: '' });
const docFor = ref<Partner | null>(null);
const doc = useForm({ owner_type: 'partner', owner_id: 0, type: 'agreement', title: '', period: '', file: null as File | null });

function startEdit(p?: Partner) {
    editingId.value = p?.id ?? null;
    form.defaults({ name: p?.name ?? '', contact_person: p?.contact_person ?? '', mobile: p?.mobile ?? '', email: p?.email ?? '', gstin: p?.gstin ?? '', address: p?.address ?? '', state: p?.state ?? '', is_active: p?.is_active ?? true });
    form.reset();
    editOpen.value = true;
}

function save() {
    const done = { onSuccess: () => (editOpen.value = false) };
    if (editingId.value) {
        form.put(`/admin/partners/${editingId.value}`, done);
    } else {
        form.post('/admin/partners', done);
    }
}

function addLogin() {
    login.post(`/admin/partners/${loginFor.value?.id}/logins`, { onSuccess: () => { loginFor.value = null; login.reset(); } });
}

function openDoc(p: Partner) {
    docFor.value = p;
    doc.owner_id = p.id;
}

function uploadDoc() {
    doc.post('/admin/documents', { forceFormData: true, onSuccess: () => { docFor.value = null; doc.reset('title', 'period', 'file'); } });
}

function removeDoc(d: Doc) {
    if (window.confirm(t('Remove this document?'))) {
        router.delete(`/admin/documents/${d.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Partners')" />
    <PageHeader :title="t('Partners')" :subtitle="t('Client companies you run campaigns for. Each can log in to its own portal.')">
        <button class="btn-primary" @click="startEdit()"><Plus class="size-4" /> {{ t('Add partner') }}</button>
    </PageHeader>

    <div v-if="!partners.length" class="card"><EmptyState :title="t('No partners yet')" :text="t('Add a client company, link its campaigns, and give it a portal login.')" :icon="Handshake" /></div>
    <div class="grid gap-5 lg:grid-cols-2">
        <div v-for="p in partners" :key="p.id" class="card p-5" :class="!p.is_active && 'opacity-60'">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg">{{ p.name }}</h2>
                    <p class="text-sm text-muted">{{ [p.contact_person, p.mobile, p.email].filter(Boolean).join(' · ') }}</p>
                    <p v-if="p.gstin" class="text-xs text-muted">GSTIN {{ p.gstin }}</p>
                </div>
                <button class="btn-ghost btn-sm" @click="startEdit(p)"><Pencil class="size-4" /> {{ t('Edit') }}</button>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <span class="pill-blue">{{ t(':count campaigns', { count: p.campaigns_count }) }}</span>
                <span :class="p.tickets_count ? 'pill-red' : 'pill-grey'">{{ t(':count open tickets', { count: p.tickets_count }) }}</span>
            </div>

            <div class="mt-4 border-t pt-3">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-sm font-medium text-ink">{{ t('Portal logins') }}</p>
                    <button class="btn-ghost btn-sm" @click="loginFor = p"><KeyRound class="size-4" /> {{ t('Add login') }}</button>
                </div>
                <p v-for="u in p.users" :key="u.id" class="text-sm">{{ u.name }} <span class="text-muted">· {{ u.email }}</span></p>
                <p v-if="!p.users.length" class="text-xs text-muted">{{ t('No login yet.') }}</p>
            </div>

            <div class="mt-3 border-t pt-3">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-sm font-medium text-ink">{{ t('Documents') }}</p>
                    <button class="btn-ghost btn-sm" @click="openDoc(p)"><Upload class="size-4" /> {{ t('Upload') }}</button>
                </div>
                <div v-for="d in p.documents" :key="d.id" class="flex items-center gap-2 py-1 text-sm">
                    <FileText class="size-4 text-brand" />
                    <a :href="`/documents/${d.id}`" class="flex-1 truncate hover:text-brand">{{ d.title }}</a>
                    <span class="pill-grey">{{ t(documentTypes[d.type] ?? d.type) }}</span>
                    <button class="btn-ghost p-1" :aria-label="t('Remove')" @click="removeDoc(d)"><Trash2 class="size-4" /></button>
                </div>
            </div>
        </div>
    </div>

    <Modal :open="editOpen" :title="editingId ? t('Edit partner') : t('Add partner')" @close="editOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field class="sm:col-span-2" :label="t('Company name')" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>
            <Field :label="t('Contact person')"><input v-model="form.contact_person" class="input" /></Field>
            <Field :label="t('Mobile')" :error="form.errors.mobile"><input v-model="form.mobile" class="input" maxlength="10" /></Field>
            <Field :label="t('Email')" :error="form.errors.email"><input v-model="form.email" type="email" class="input" /></Field>
            <Field label="GSTIN" :error="form.errors.gstin"><input v-model="form.gstin" class="input uppercase" maxlength="15" /></Field>
            <Field :label="t('State')"><input v-model="form.state" class="input" /></Field>
            <Field class="sm:col-span-2" :label="t('Address')"><textarea v-model="form.address" class="input" rows="2" /></Field>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> {{ t('Active') }}</label>
            <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" class="btn-light" @click="editOpen = false">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button></div>
        </form>
    </Modal>

    <Modal :open="!!loginFor" :title="t('Portal login for :name', { name: loginFor?.name ?? '' })" @close="loginFor = null">
        <form class="space-y-4" @submit.prevent="addLogin">
            <Field :label="t('Name')" :error="login.errors.name"><input v-model="login.name" class="input" required /></Field>
            <Field :label="t('Login email')" :error="login.errors.email"><input v-model="login.email" type="email" class="input" required /></Field>
            <Field :label="t('Password')" :error="login.errors.password"><input v-model="login.password" type="text" class="input" minlength="8" required /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="loginFor = null">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="login.processing">{{ t('Create login') }}</button></div>
        </form>
    </Modal>

    <Modal :open="!!docFor" :title="t('Upload document')" @close="docFor = null">
        <form class="space-y-4" @submit.prevent="uploadDoc">
            <Field :label="t('Type')"><select v-model="doc.type" class="input"><option v-for="(label, key) in documentTypes" :key="key" :value="key">{{ t(label) }}</option></select></Field>
            <Field :label="t('Title')" :error="doc.errors.title"><input v-model="doc.title" class="input" required /></Field>
            <Field :label="t('Period (optional)')"><input v-model="doc.period" class="input" placeholder="2026-27 Q2" /></Field>
            <Field :label="t('File (PDF or photo)')" :error="doc.errors.file"><input type="file" accept=".pdf,.jpg,.jpeg,.png" class="input" required @change="doc.file = ($event.target as HTMLInputElement).files?.[0] ?? null" /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="docFor = null">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="doc.processing">{{ t('Upload') }}</button></div>
        </form>
    </Modal>
</template>
