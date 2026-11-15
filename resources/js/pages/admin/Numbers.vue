<script setup lang="ts">
/** Virtual numbers from the operator — add one, or upload the operator's Excel (number, label, group). */
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet, PhoneCall, Plus } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';

type VNumber = { id: number; number: string; label: string | null; group_id: number | null; group: { name: string } | null; is_active: boolean };
defineProps<{ numbers: VNumber[]; groups: { id: number; name: string }[]; limit: number | null }>();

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
    <Head title="Virtual numbers" />
    <PageHeader title="Virtual numbers" :subtitle="limit ? `${numbers.length} of ${limit} numbers in your package` : 'Numbers given by your operator'">
        <label class="btn-light cursor-pointer"><FileSpreadsheet class="size-4" /> Upload Excel<input type="file" accept=".xlsx,.xls,.csv" class="hidden" @change="sendFile" /></label>
        <button class="btn-primary" @click="addOpen = true"><Plus class="size-4" /> Add number</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <EmptyState v-if="!numbers.length" title="No virtual numbers yet" text="Add the incoming number your operator gave you. Calls on it go to its group." :icon="PhoneCall" />
        <table v-else class="table">
            <thead><tr><th>Number</th><th>Label</th><th>Calls go to</th><th>Status</th></tr></thead>
            <tbody>
                <tr v-for="n in numbers" :key="n.id">
                    <td class="font-medium text-ink tabular-nums">{{ n.number }}</td>
                    <td><input :value="n.label" class="input py-1.5" placeholder="e.g. Main incoming" @change="update(n, { label: ($event.target as HTMLInputElement).value })" /></td>
                    <td>
                        <select :value="n.group_id ?? ''" class="input py-1.5" @change="update(n, { group_id: Number(($event.target as HTMLSelectElement).value) || null })">
                            <option value="">All agents</option>
                            <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
                        </select>
                    </td>
                    <td>
                        <button :class="n.is_active ? 'pill-green' : 'pill-grey'" @click="update(n, { is_active: !n.is_active })">{{ n.is_active ? 'Active' : 'Off' }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-muted">Excel columns: <b>number</b>, label, group (group name).</p>

    <Modal :open="addOpen" title="Add virtual number" @close="addOpen = false">
        <form class="space-y-4" @submit.prevent="add">
            <Field label="Number" :error="form.errors.number"><input v-model="form.number" class="input" required /></Field>
            <Field label="Label"><input v-model="form.label" class="input" placeholder="Main incoming" /></Field>
            <Field label="Calls go to">
                <select v-model="form.group_id" class="input"><option :value="null">All agents</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
            </Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="addOpen = false">Cancel</button><button class="btn-primary" :disabled="form.processing">Add</button></div>
        </form>
    </Modal>
</template>
