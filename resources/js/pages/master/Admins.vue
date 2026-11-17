<script setup lang="ts">
/** Master Admin: add and edit Admins (customer companies). Each new Admin gets its own database. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, FileSpreadsheet, ImageUp, KeyRound, LogIn, Pencil, Plus, Wallet } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import { date, number, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Admin = { id: string; company_name: string; contact_person: string; mobile: string; email: string; package_id: number | null; package: string | null; expiry_date: string | null; status: string; balance: number; video_enabled: boolean; video_rate: number;
    address: string | null; pincode: string | null; state: string | null; gstin: string | null; logo: string | null; partner_id: number | null; partner: string | null };

const props = defineProps<{ admins: Admin[]; packages: { id: number; name: string }[]; canLoginAs: boolean; states: string[]; partners: { id: number; name: string; city: string | null }[] }>();
const partnerOptions = computed(() => props.partners.map((p) => ({ id: p.id, name: p.name, hint: p.city })));

const createOpen = ref(false);
const editing = ref<Admin | null>(null);

// Address + state + optional GSTIN are printed on Softnite's GST bills to this Admin (wallet recharge, renewal).
const createForm = useForm({ code: '', company_name: '', contact_person: '', mobile: '', email: '', package_id: null as number | null, expiry_date: '', password: '', address: '', pincode: '', state: '', gstin: '', softnite_partner_id: null as number | null });
const editForm = useForm({ company_name: '', contact_person: '', mobile: '', package_id: null as number | null, expiry_date: '', status: 'active', address: '', pincode: '', state: '', gstin: '', softnite_partner_id: null as number | null });
const passwordForm = useForm({ password: '', password_confirmation: '', disable_two_factor: false });
const logoForm = useForm({ logo: null as File | null });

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
    editForm.defaults({ company_name: a.company_name, contact_person: a.contact_person, mobile: a.mobile, package_id: a.package_id, expiry_date: a.expiry_date ?? '', status: a.status,
        address: a.address ?? '', pincode: a.pincode ?? '', state: a.state ?? '', gstin: a.gstin ?? '', softnite_partner_id: a.partner_id });
    passwordForm.reset();
    editForm.reset();
}

function save() {
    editForm.put(`/master/admins/${editing.value?.id}`, { onSuccess: () => (editing.value = null) });
}

function resetPassword() {
    passwordForm.put(`/master/admins/${editing.value?.id}/password`, { preserveScroll: true, onSuccess: () => passwordForm.reset() });
}

function uploadLogo(e: Event) {
    logoForm.logo = (e.target as HTMLInputElement).files?.[0] ?? null;
    logoForm.post(`/master/admins/${editing.value?.id}/logo`, { forceFormData: true, preserveScroll: true, onSuccess: () => (editing.value = null) });
}

function removeLogo() {
    router.post(`/master/admins/${editing.value?.id}/logo`, { remove: true }, { preserveScroll: true, onSuccess: () => (editing.value = null) });
}

function loginAs(a: Admin) {
    router.post(`/master/admins/${a.id}/login-as`);
}
</script>

<template>
    <Head :title="t('Admins')" />
    <PageHeader :title="t('Admins')" :subtitle="t('Companies using Softnite CRM. Softnite itself is the first one.')">
        <a href="/master/admins/export" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
        <button class="btn-primary" @click="createOpen = true"><Plus class="size-4" /> {{ t('Add Admin') }}</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <EmptyState v-if="!admins.length" :title="t('No Admins yet')" :icon="Building2" />
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Company') }}</th><th>{{ t('Contact') }}</th><th>{{ t('Package') }}</th><th>{{ t('Valid till') }}</th><th>{{ t('Status') }}</th><th class="text-right">{{ t('Wallet') }}</th><th>{{ t('Video calls') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="a in admins" :key="a.id">
                        <td><div class="flex items-center gap-2"><img v-if="a.logo" :src="a.logo" alt="" class="size-8 rounded-lg border object-contain" /><div><p class="font-medium text-ink">{{ a.company_name }}</p><p class="text-xs text-muted">code: {{ a.id }}<span v-if="a.state"> · {{ a.state }}</span><span v-if="a.partner"> · {{ t('Partner') }}: {{ a.partner }}</span></p></div></div></td>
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
            <Field class="sm:col-span-2" :label="t('Partner (who brought this Admin)')" :hint="t('Add partners once in Master → Partners.')" :error="createForm.errors.softnite_partner_id">
                <SearchSelect v-model="createForm.softnite_partner_id" :options="partnerOptions" :placeholder="t('No partner')" />
            </Field>
            <Field class="sm:col-span-2" :label="t('Full address')" :error="createForm.errors.address"><textarea v-model="createForm.address" rows="2" class="input" required maxlength="300" /></Field>
            <Field :label="t('PIN code')" :error="createForm.errors.pincode"><input v-model="createForm.pincode" class="input" inputmode="numeric" maxlength="6" required /></Field>
            <Field :label="t('State')" :error="createForm.errors.state"><select v-model="createForm.state" class="input" required><option value="" disabled>—</option><option v-for="s in states" :key="s" :value="s">{{ s }}</option></select></Field>
            <Field class="sm:col-span-2" :label="t('GSTIN (optional)')" :hint="t('Printed on Softnite\'s GST bills to this Admin.')" :error="createForm.errors.gstin"><input v-model="createForm.gstin" class="input uppercase" maxlength="15" /></Field>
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
            <Field class="sm:col-span-2" :label="t('Partner (who brought this Admin)')" :hint="t('Add partners once in Master → Partners.')" :error="editForm.errors.softnite_partner_id">
                <SearchSelect v-model="editForm.softnite_partner_id" :options="partnerOptions" :placeholder="t('No partner')" />
            </Field>
            <Field class="sm:col-span-2" :label="t('Full address')" :error="editForm.errors.address"><textarea v-model="editForm.address" rows="2" class="input" required maxlength="300" /></Field>
            <Field :label="t('PIN code')" :error="editForm.errors.pincode"><input v-model="editForm.pincode" class="input" inputmode="numeric" maxlength="6" required /></Field>
            <Field :label="t('State')" :error="editForm.errors.state"><select v-model="editForm.state" class="input" required><option value="" disabled>—</option><option v-for="s in states" :key="s" :value="s">{{ s }}</option></select></Field>
            <Field class="sm:col-span-2" :label="t('GSTIN (optional)')" :hint="t('Printed on Softnite\'s GST bills to this Admin.')" :error="editForm.errors.gstin"><input v-model="editForm.gstin" class="input uppercase" maxlength="15" /></Field>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="editing = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="editForm.processing">{{ t('Save') }}</button>
            </div>
        </form>

        <!-- Logo: shown on every screen of this Admin, its agents' app and the browser tab -->
        <div class="mt-5 flex flex-wrap items-center gap-3 border-t pt-4">
            <img v-if="editing?.logo" :src="editing.logo" alt="" class="size-12 rounded-xl border object-contain" />
            <div class="flex-1"><p class="font-medium text-ink">{{ t('Logo') }}</p><p class="text-xs text-muted">{{ t('PNG / JPG / WebP, up to 1 MB. Shown to this Admin, its agents and in the browser tab.') }}</p></div>
            <label class="btn-light btn-sm cursor-pointer"><ImageUp class="size-4" /> {{ t('Upload') }}<input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadLogo" /></label>
            <button v-if="editing?.logo" type="button" class="btn-ghost btn-sm" @click="removeLogo">{{ t('Remove') }}</button>
            <p v-if="logoForm.errors.logo" class="w-full text-xs text-brand">{{ logoForm.errors.logo }}</p>
        </div>

        <!-- Password reset for the Admin's main login -->
        <form class="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2" @submit.prevent="resetPassword">
            <p class="flex items-center gap-2 font-medium text-ink sm:col-span-2"><KeyRound class="size-4 text-brand" /> {{ t('Reset the Admin\'s password') }}</p>
            <Field :label="t('New password')" :error="passwordForm.errors.password"><input v-model="passwordForm.password" type="password" class="input" minlength="8" required autocomplete="new-password" /></Field>
            <Field :label="t('Type it again')"><input v-model="passwordForm.password_confirmation" type="password" class="input" minlength="8" required autocomplete="new-password" /></Field>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="passwordForm.disable_two_factor" type="checkbox" class="size-4 accent-brand" /> {{ t('Also switch off 2-step verification (lost phone)') }}</label>
            <div class="flex justify-end sm:col-span-2"><button class="btn-primary" :disabled="passwordForm.processing">{{ t('Save new password') }}</button></div>
        </form>
    </Modal>
</template>
