<script setup lang="ts">
/** Master Admin: add and edit Admins (customer companies). Each new Admin gets its own database. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, LogIn, Pencil, Plus, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Admin = { id: string; company_name: string; contact_person: string; mobile: string; email: string; package_id: number | null; package: string | null; expiry_date: string | null; status: string; balance: number; video_enabled: boolean; video_rate: number };

defineProps<{ admins: Admin[]; packages: { id: number; name: string }[]; canLoginAs: boolean }>();

const createOpen = ref(false);
const editing = ref<Admin | null>(null);

const createForm = useForm({ code: '', company_name: '', contact_person: '', mobile: '', email: '', package_id: null as number | null, expiry_date: '', password: '' });
const editForm = useForm({ company_name: '', contact_person: '', mobile: '', package_id: null as number | null, expiry_date: '', status: 'active' });

function suggestCode() {
    if (!createForm.code) {
        createForm.code = createForm.company_name.toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 20);
    }
}

function create() {
    createForm.post('/master/admins', { onSuccess: () => { createOpen.value = false; createForm.reset(); } });
}

function edit(a: Admin) {
    editing.value = a;
    editForm.defaults({ company_name: a.company_name, contact_person: a.contact_person, mobile: a.mobile, package_id: a.package_id, expiry_date: a.expiry_date ?? '', status: a.status });
    editForm.reset();
}

function save() {
    editForm.put(`/master/admins/${editing.value?.id}`, { onSuccess: () => (editing.value = null) });
}

function loginAs(a: Admin) {
    router.post(`/master/admins/${a.id}/login-as`);
}
</script>

<template>
    <Head :title="t('Admins')" />
    <PageHeader :title="t('Admins')" :subtitle="t('Companies using Softnite CRM. Softnite itself is the first one.')">
        <button class="btn-primary" @click="createOpen = true"><Plus class="size-4" /> {{ t('Add Admin') }}</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <EmptyState v-if="!admins.length" :title="t('No Admins yet')" :icon="Building2" />
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Company') }}</th><th>{{ t('Contact') }}</th><th>{{ t('Package') }}</th><th>{{ t('Valid till') }}</th><th>{{ t('Status') }}</th><th class="text-right">{{ t('Wallet') }}</th><th>{{ t('Video calls') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="a in admins" :key="a.id">
                        <td><p class="font-medium text-ink">{{ a.company_name }}</p><p class="text-xs text-muted">code: {{ a.id }}</p></td>
                        <td><p>{{ a.contact_person }}</p><p class="text-xs text-muted">{{ a.email }} · {{ a.mobile }}</p></td>
                        <td>{{ a.package ?? '—' }}</td>
                        <td>{{ date(a.expiry_date) }}</td>
                        <td><span :class="statusPill(a.status)">{{ a.status }}</span></td>
                        <td class="text-right font-medium tabular-nums" :class="a.balance < 0 ? 'text-brand' : 'text-ink'">₹{{ number(a.balance) }}</td>
                        <td><span v-if="a.video_enabled" class="pill-green">₹{{ a.video_rate }}/{{ t('min') }}</span><span v-else class="pill-grey">{{ t('Off') }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <Link :href="`/master/admins/${a.id}/wallet`" class="btn-ghost btn-sm"><Wallet class="size-4" /> {{ t('Wallet') }}</Link>
                            <button class="btn-ghost btn-sm" @click="edit(a)"><Pencil class="size-4" /> {{ t('Edit') }}</button>
                            <button v-if="canLoginAs" class="btn-ghost btn-sm" :title="t('Open this account for support (logged)')" @click="loginAs(a)"><LogIn class="size-4" /> {{ t('Login as') }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="createOpen" :title="t('Add Admin')" @close="createOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="create">
            <Field class="sm:col-span-2" :label="t('Company name')" :error="createForm.errors.company_name">
                <input v-model="createForm.company_name" class="input" required @blur="suggestCode" />
            </Field>
            <Field :label="t('Short code')" :hint="t('Letters and digits; used for its database')" :error="createForm.errors.code">
                <input v-model="createForm.code" class="input" required maxlength="20" />
            </Field>
            <Field :label="t('Package')" :error="createForm.errors.package_id">
                <select v-model="createForm.package_id" class="input"><option :value="null">—</option><option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }}</option></select>
            </Field>
            <Field :label="t('Contact person')" :error="createForm.errors.contact_person"><input v-model="createForm.contact_person" class="input" required /></Field>
            <Field :label="t('Mobile')" :error="createForm.errors.mobile"><input v-model="createForm.mobile" class="input" inputmode="numeric" maxlength="10" required /></Field>
            <Field :label="t('Admin login email')" :error="createForm.errors.email"><input v-model="createForm.email" type="email" class="input" required /></Field>
            <Field :label="t('Password')" :error="createForm.errors.password"><input v-model="createForm.password" type="password" class="input" minlength="8" required /></Field>
            <Field :label="t('Valid till')" :error="createForm.errors.expiry_date"><input v-model="createForm.expiry_date" type="date" class="input" /></Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="createOpen = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="createForm.processing">{{ createForm.processing ? t('Creating database…') : t('Create Admin') }}</button>
            </div>
        </form>
    </Modal>

    <Modal :open="!!editing" :title="t('Edit :name', { name: editing?.company_name ?? '' })" @close="editing = null">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field class="sm:col-span-2" :label="t('Company name')" :error="editForm.errors.company_name"><input v-model="editForm.company_name" class="input" required /></Field>
            <Field :label="t('Contact person')"><input v-model="editForm.contact_person" class="input" required /></Field>
            <Field :label="t('Mobile')" :error="editForm.errors.mobile"><input v-model="editForm.mobile" class="input" maxlength="10" required /></Field>
            <Field :label="t('Package')">
                <select v-model="editForm.package_id" class="input"><option :value="null">—</option><option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }}</option></select>
            </Field>
            <Field :label="t('Valid till')"><input v-model="editForm.expiry_date" type="date" class="input" /></Field>
            <Field :label="t('Status')">
                <select v-model="editForm.status" class="input"><option value="active">{{ t('Active') }}</option><option value="suspended">{{ t('Suspended') }}</option></select>
            </Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="editing = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="editForm.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
