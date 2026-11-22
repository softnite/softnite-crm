<script setup lang="ts">
/** Partner: my service requests, and open a new one. */
import { Head, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import TicketList from '@/components/TicketList.vue';
import { useT } from '@/lib/i18n';
import type { Paginated, TicketRow } from '@/types';

defineProps<{
    tickets: Paginated<TicketRow>;
    categories: Record<string, string>;
    campaigns: { id: number; name: string }[];
    filters: { status?: string };
}>();
const { t } = useT();

const open = ref(false);
const form = useForm({
    subject: '',
    category: 'general',
    priority: 'normal',
    campaign_id: null as number | null,
    body: '',
});
</script>

<template>
    <Head :title="t('Tickets')" />
    <PageHeader :title="t('Tickets')" :subtitle="t('Ask us anything — new campaign, more agents, a report …')">
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('New ticket') }}</button>
    </PageHeader>
    <TicketList :tickets="tickets" :categories="categories" base="/partner" :status="filters.status" />

    <Modal :open="open" :title="t('New ticket')" @close="open = false">
        <form class="space-y-4" @submit.prevent="form.post('/partner/tickets')">
            <Field :label="t('Subject')" :error="form.errors.subject"
                ><input v-model="form.subject" class="input" required
            /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Type')"
                    ><select v-model="form.category" class="input">
                        <option v-for="(label, key) in categories" :key="key" :value="key">{{ t(label) }}</option>
                    </select></Field
                >
                <Field :label="t('Priority')"
                    ><select v-model="form.priority" class="input">
                        <option value="low">{{ t('Low') }}</option>
                        <option value="normal">{{ t('Normal') }}</option>
                        <option value="high">{{ t('High') }}</option>
                    </select></Field
                >
            </div>
            <Field :label="t('Campaign (optional)')"
                ><select v-model="form.campaign_id" class="input">
                    <option :value="null">{{ t('None') }}</option>
                    <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select></Field
            >
            <Field :label="t('Details')" :error="form.errors.body">
                <textarea v-model="form.body" class="input" rows="5" required />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Send') }}</button>
            </div>
        </form>
    </Modal>
</template>
