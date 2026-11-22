<script setup lang="ts">
/** Admin → Services: agent services (name, grade, price) and partner services (an agent service at its own price). */
import { Head, router, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet, Lock, Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Service = {
    id: number;
    name: string;
    grade: string;
    price: number;
    used_by: string[];
    locked: boolean;
    agent_service_id?: number;
};
const props = defineProps<{ agentServices: Service[]; partnerServices: Service[] }>();
const { t } = useT();

type Kind = 'agent' | 'partner';
const kind = ref<Kind>('agent');
const search = ref('');
const open = ref(false);
const editing = ref<Service | null>(null);
const form = useForm({ name: '', grade: '', price: '' as number | string, agent_service_id: null as number | null });

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return (kind.value === 'agent' ? props.agentServices : props.partnerServices).filter(
        (s) => !q || `${s.name} ${s.grade} ${s.price} ${s.used_by.join(' ')}`.toLowerCase().includes(q),
    );
});
const notSold = computed(() =>
    props.agentServices.filter((a) => !props.partnerServices.some((p) => p.agent_service_id === a.id)),
);

function start(service: Service | null) {
    editing.value = service;
    form.defaults({
        name: service?.name ?? '',
        grade: service?.grade ?? '',
        price: service?.price ?? '',
        agent_service_id: service?.agent_service_id ?? null,
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    const url = `/admin/services/${kind.value}`;
    editing.value ? form.put(`${url}/${editing.value.id}`, done) : form.post(url, done);
}

function remove(service: Service) {
    if (window.confirm(t('Delete :name?', { name: `${service.name} ${service.grade}` }))) {
        router.delete(`/admin/services/${kind.value}/${service.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Services and prices')" />
    <PageHeader
        :title="t('Services and prices')"
        :subtitle="t('What agents do and what partners pay. A service in use cannot be changed or deleted.')"
    >
        <a :href="`/admin/services/export/${kind}`" class="btn-light"
            ><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a
        >
        <button class="btn-primary" @click="start(null)"><Plus class="size-4" /> {{ t('Add service') }}</button>
    </PageHeader>

    <div class="mb-4 flex flex-wrap gap-2">
        <button
            v-for="[key, label] in [
                ['agent', 'Agent services'],
                ['partner', 'Partner services'],
            ] as [Kind, string][]"
            :key="key"
            class="btn-light"
            :class="kind === key && 'border-brand text-brand'"
            @click="kind = key"
        >
            {{ t(label) }}
        </button>
        <input v-model="search" class="input w-auto flex-1" :placeholder="t('Type to search')" />
    </div>

    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Service') }}</th>
                        <th>{{ t('Grade') }}</th>
                        <th class="text-right">{{ t('Price') }}</th>
                        <th>{{ kind === 'agent' ? t('Agents') : t('Partners') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in shown" :key="s.id">
                        <td class="font-medium text-ink">{{ s.name }}</td>
                        <td>{{ s.grade }}</td>
                        <td class="text-right tabular-nums">₹{{ number(s.price) }}</td>
                        <td class="text-xs">{{ s.used_by.join(', ') || '—' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <span v-if="s.locked" class="pill-grey"><Lock class="size-3" /> {{ t('In use') }}</span>
                            <template v-else>
                                <button class="btn-ghost btn-sm" @click="start(s)">
                                    <Pencil class="size-4" /> {{ t('Edit') }}
                                </button>
                                <button class="btn-ghost btn-sm text-brand" @click="remove(s)">
                                    <Trash2 class="size-4" /> {{ t('Delete') }}
                                </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="!shown.length">
                        <td colspan="5" class="py-10 text-center text-muted">{{ t('No services here.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="open" :title="editing ? t('Edit service') : t('Add service')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <template v-if="kind === 'agent'">
                <Field :label="t('Service name')" :error="form.errors.name"
                    ><input v-model="form.name" class="input" required maxlength="100"
                /></Field>
                <Field :label="t('Grade')" :error="form.errors.grade"
                    ><input v-model="form.grade" class="input" required maxlength="30"
                /></Field>
            </template>
            <Field v-else-if="!editing" :label="t('Agent service')" :error="form.errors.agent_service_id">
                <select v-model="form.agent_service_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="s in notSold" :key="s.id" :value="s.id">
                        {{ s.name }} · {{ t('Grade') }} {{ s.grade }} · ₹{{ number(s.price) }}
                    </option>
                </select>
            </Field>
            <p v-else class="text-sm text-body">{{ editing.name }} · {{ t('Grade') }} {{ editing.grade }}</p>
            <Field
                :label="kind === 'agent' ? t('Price per month (₹)') : t('Price for partners per month (₹)')"
                :error="form.errors.price"
                ><input v-model="form.price" type="number" min="0" step="0.01" class="input" required
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
