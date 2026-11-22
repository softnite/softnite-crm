<script setup lang="ts">
/** Admin → Service requests of partners: change the status, always with a remark. */
import { Head, useForm } from '@inertiajs/vue3';
import { FileSpreadsheet } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import ServiceRequestList from '@/components/ServiceRequestList.vue';
import { useT } from '@/lib/i18n';
import type { Paginated, ServiceRequest, ServiceRequestType } from '@/types';

defineProps<{
    tickets: Paginated<ServiceRequest>;
    types: Record<string, ServiceRequestType>;
    statuses: Record<string, string>;
    filters: Record<string, string>;
}>();
const { t } = useT();

const list = ref<InstanceType<typeof ServiceRequestList> | null>(null);
const answering = ref<ServiceRequest | null>(null);
const form = useForm({ status: '', remark: '' });

function start(ticket: ServiceRequest, status: string) {
    answering.value = ticket;
    form.status = status;
    form.remark = '';
    form.clearErrors();
}

function save() {
    form.put(`/admin/tickets/${answering.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (answering.value = null),
    });
}
</script>

<template>
    <Head :title="t('Service requests')" />
    <PageHeader :title="t('Service requests')" :subtitle="t('Service requests from your partners.')">
        <a :href="list?.exportUrl() ?? '/admin/tickets/export'" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
    </PageHeader>

    <ServiceRequestList
        ref="list"
        :tickets="tickets"
        :types="types"
        :statuses="statuses"
        :filters="filters"
        base="/admin/tickets"
        show-partner
    >
        <template #default="{ ticket }">
            <div class="mt-3 flex flex-wrap gap-2">
                <template v-for="(label, key) in types[ticket.type]?.answers" :key="key">
                    <button v-if="key !== ticket.status" class="btn-light btn-sm" @click="start(ticket, String(key))">
                        {{ t(label) }}
                    </button>
                </template>
            </div>
        </template>
    </ServiceRequestList>

    <Modal
        :open="!!answering"
        :title="`${answering?.no ?? ''} → ${t(statuses[form.status] ?? '')}`"
        @close="answering = null"
    >
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Remark')" :error="form.errors.remark">
                <textarea v-model="form.remark" class="input" rows="3" required maxlength="2000" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="answering = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
