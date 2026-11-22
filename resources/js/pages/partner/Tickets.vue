<script setup lang="ts">
/** Partner → Service requests: choose the kind, fill what it needs, send. Status and remarks come from the call center. */
import { Head, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import ServiceRequestList from '@/components/ServiceRequestList.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated, ServiceRequest, ServiceRequestType } from '@/types';

const props = defineProps<{
    tickets: Paginated<ServiceRequest>;
    types: Record<string, ServiceRequestType>;
    statuses: Record<string, string>;
    filters: Record<string, string>;
    choices: {
        services: { id: number; name: string; grade: string; price: number }[];
        agents: { id: number; name: string; agent_code: string }[];
        numbers: { id: number; number: string }[];
    };
}>();
const { t } = useT();

const list = ref<InstanceType<typeof ServiceRequestList> | null>(null);
const open = ref(false);
const group = ref('Agent services');
const form = useForm({
    type: 'agent_addition',
    service_ids: [] as number[],
    agent_id: null as number | null,
    number_id: null as number | null,
    remark: '',
});

const groups = computed(() => [...new Set(Object.values(props.types).map((type) => type.group))]);
const typesOfGroup = computed(() => Object.entries(props.types).filter(([, type]) => type.group === group.value));
const needs = computed(() => props.types[form.type]?.needs);
const serviceOptions = computed(() =>
    props.choices.services.map((s) => ({
        id: s.id,
        name: s.name,
        hint: `${t('Grade')} ${s.grade} · ₹${number(s.price)}`,
    })),
);

function chooseGroup() {
    form.type = typesOfGroup.value[0][0];
}

function save() {
    form.post('/partner/tickets', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
            group.value = 'Agent services';
        },
    });
}
</script>

<template>
    <Head :title="t('Service requests')" />
    <PageHeader :title="t('Service requests')" :subtitle="t('Ask for agents, numbers, or tell us about a problem.')">
        <a :href="list?.exportUrl() ?? '/partner/tickets/export'" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('New request') }}</button>
    </PageHeader>

    <ServiceRequestList
        ref="list"
        :tickets="tickets"
        :types="types"
        :statuses="statuses"
        :filters="filters"
        base="/partner/tickets"
    />

    <Modal :open="open" :title="t('New request')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Request type')">
                <select v-model="group" class="input" @change="chooseGroup">
                    <option v-for="name in groups" :key="name" :value="name">{{ t(name) }}</option>
                </select>
            </Field>
            <Field v-if="typesOfGroup.length > 1" :label="t('Sub-type')">
                <select v-model="form.type" class="input">
                    <option v-for="[key, type] in typesOfGroup" :key="key" :value="key">{{ t(type.name) }}</option>
                </select>
            </Field>
            <Field v-if="needs === 'services'" :label="t('Services')" :error="form.errors.service_ids">
                <MultiSelect v-model="form.service_ids" :options="serviceOptions" />
            </Field>
            <Field v-if="needs === 'agent'" :label="t('Agent')" :error="form.errors.agent_id">
                <select v-model="form.agent_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="a in choices.agents" :key="a.id" :value="a.id">
                        {{ a.name }} ({{ a.agent_code }})
                    </option>
                </select>
            </Field>
            <Field v-if="needs === 'number'" :label="t('Virtual number')" :error="form.errors.number_id">
                <select v-model="form.number_id" class="input" required>
                    <option :value="null" disabled>{{ t('Choose…') }}</option>
                    <option v-for="n in choices.numbers" :key="n.id" :value="n.id">{{ n.number }}</option>
                </select>
            </Field>
            <Field :label="t('Remark')" :error="form.errors.remark">
                <textarea v-model="form.remark" class="input" rows="4" required maxlength="2000" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Send') }}</button>
            </div>
        </form>
    </Modal>
</template>
