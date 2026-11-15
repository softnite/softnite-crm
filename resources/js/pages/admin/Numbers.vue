<script setup lang="ts">
/** Virtual numbers from the operator — add one, or upload the operator's Excel (number, label, group). */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { FileSpreadsheet, ListTree, PhoneCall, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();

type IvrKey = { key: string; label: string; campaign_id: number | null; language: string | null };
type VNumber = { id: number; number: string; label: string | null; group_id: number | null; group: { name: string } | null; is_active: boolean; ivr_keys: IvrKey[] | null };
defineProps<{ numbers: VNumber[]; groups: { id: number; name: string }[]; campaigns: { id: number; name: string }[]; limit: number | null }>();
const page = usePage();

// IVR keys editor: what each key the caller presses means (must match the IVR set up at the operator).
const ivrFor = ref<VNumber | null>(null);
const ivr = useForm({ ivr_keys: [] as IvrKey[] });

function openIvr(n: VNumber) {
    ivrFor.value = n;
    ivr.ivr_keys = (n.ivr_keys ?? []).map((k) => ({ ...k }));
    ivr.clearErrors();
}

function addKey() {
    const used = ivr.ivr_keys.map((k) => k.key);
    const next = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'].find((k) => !used.includes(k)) ?? '1';
    ivr.ivr_keys.push({ key: next, label: '', campaign_id: null, language: null });
}

function saveIvr() {
    ivr.put(`/admin/numbers/${ivrFor.value?.id}/ivr`, { preserveScroll: true, onSuccess: () => (ivrFor.value = null) });
}

const addOpen = ref(false);
const form = useForm({ number: '', label: '', group_id: null as number | null });
const upload = useForm({ file: null as File | null });

function add() {
    form.post('/admin/numbers', { onSuccess: () => { addOpen.value = false; form.reset(); } });
}

function sendFile(e: Event) {
    upload.file = (e.target as HTMLInputElement).files?.[0] ?? null;
    upload.post('/admin/numbers/import', { forceFormData: true, onFinish: () => upload.reset() });
}

function update(n: VNumber, changes: Partial<VNumber>) {
    router.put(`/admin/numbers/${n.id}`, { label: n.label, group_id: n.group_id, is_active: n.is_active, ...changes }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Virtual numbers')" />
    <PageHeader :title="t('Virtual numbers')" :subtitle="limit ? t(':count of :limit numbers in your package', { count: numbers.length, limit }) : t('Numbers given by your operator')">
        <label class="btn-light cursor-pointer"><FileSpreadsheet class="size-4" /> {{ t('Upload Excel') }}<input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="sendFile" /></label>
        <button class="btn-primary" @click="addOpen = true"><Plus class="size-4" /> {{ t('Add number') }}</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <EmptyState v-if="!numbers.length" :title="t('No virtual numbers yet')" :text="t('Add the incoming number your operator gave you. Calls on it go to its group.')" :icon="PhoneCall" />
        <table v-else class="table">
            <thead><tr><th>{{ t('Number') }}</th><th>{{ t('Label') }}</th><th>{{ t('Calls go to') }}</th><th>{{ t('Status') }}</th><th>{{ t('IVR keys') }}</th></tr></thead>
            <tbody>
                <tr v-for="n in numbers" :key="n.id">
                    <td class="font-medium text-ink tabular-nums">{{ n.number }}</td>
                    <td><input :value="n.label" class="input py-1.5" :placeholder="t('e.g. Main incoming')" @change="update(n, { label: ($event.target as HTMLInputElement).value })" /></td>
                    <td>
                        <select :value="n.group_id ?? ''" class="input py-1.5" @change="update(n, { group_id: Number(($event.target as HTMLSelectElement).value) || null })">
                            <option value="">{{ t('All agents') }}</option>
                            <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                    </td>
                    <td>
                        <button :class="n.is_active ? 'pill-green' : 'pill-grey'" @click="update(n, { is_active: !n.is_active })">{{ n.is_active ? t('Active') : t('Off') }}</button>
                    </td>
                    <td><button class="btn-ghost btn-sm" @click="openIvr(n)"><ListTree class="size-4" /> {{ n.ivr_keys?.length ? t(':count keys', { count: n.ivr_keys.length }) : t('Set up') }}</button></td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-muted">{{ t('Excel columns:') }} <b>{{ t('number') }}</b>{{ t(', label, group (group name).') }}</p>

    <Modal :open="addOpen" :title="t('Add virtual number')" @close="addOpen = false">
        <form class="space-y-4" @submit.prevent="add">
            <Field :label="t('Number')" :error="form.errors.number"><input v-model="form.number" class="input" required /></Field>
            <Field :label="t('Label')"><input v-model="form.label" class="input" :placeholder="t('Main incoming')" /></Field>
            <Field :label="t('Calls go to')">
                <select v-model="form.group_id" class="input"><option :value="null">{{ t('All agents') }}</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
            </Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="addOpen = false">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="form.processing">{{ t('Add') }}</button></div>
        </form>
    </Modal>
<Modal :open="!!ivrFor" :title="t('IVR keys for :number', { number: ivrFor?.number ?? '' })" @close="ivrFor = null">
        <p class="mb-3 text-sm text-muted">{{ t('Your operator plays the IVR. Tell us what each key means, so a new caller goes into the right campaign and language.') }}</p>
        <div class="space-y-2">
            <div v-for="(k, i) in ivr.ivr_keys" :key="i" class="grid grid-cols-[3.5rem_1fr_1fr_1fr_auto] items-center gap-2">
                <select v-model="k.key" class="input px-2 py-1.5"><option v-for="d in ['1','2','3','4','5','6','7','8','9','0']" :key="d" :value="d">{{ d }}</option></select>
                <input v-model="k.label" class="input py-1.5" :placeholder="t('e.g. Sales')" maxlength="40" />
                <select v-model="k.campaign_id" class="input py-1.5"><option :value="null">{{ t('No campaign') }}</option><option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option></select>
                <select v-model="k.language" class="input py-1.5"><option :value="null">{{ t('Any language') }}</option><option v-for="l in page.props.languages" :key="l.code" :value="l.code">{{ l.name }}</option></select>
                <button type="button" class="btn-ghost btn-sm" :aria-label="t('Remove')" @click="ivr.ivr_keys.splice(i, 1)"><Trash2 class="size-4" /></button>
            </div>
            <p v-if="Object.keys(ivr.errors).length" class="text-sm text-brand">{{ Object.values(ivr.errors)[0] }}</p>
        </div>
        <div class="mt-4 flex justify-between gap-2">
            <button type="button" class="btn-light" :disabled="ivr.ivr_keys.length >= 10" @click="addKey"><Plus class="size-4" /> {{ t('Add key') }}</button>
            <button class="btn-primary" :disabled="ivr.processing" @click="saveIvr">{{ t('Save') }}</button>
        </div>
    </Modal>
</template>