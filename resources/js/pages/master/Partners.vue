<script setup lang="ts">
/** Master Admin → Partners: Softnite's partners (resellers / referrers). Add once, then pick on each Admin. */
import { Head, useForm } from '@inertiajs/vue3';
import { Handshake, Pencil, Plus } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Partner = {
    id: number;
    name: string;
    contact_person: string | null;
    mobile: string | null;
    email: string | null;
    city: string | null;
    notes: string | null;
    is_active: boolean;
    tenants_count: number;
};
defineProps<{ partners: Partner[] }>();
const { t } = useT();

const editing = ref<Partner | null>(null);
const open = ref(false);
const form = useForm({ name: '', contact_person: '', mobile: '', email: '', city: '', notes: '', is_active: true });

function add() {
    editing.value = null;
    form.defaults({ name: '', contact_person: '', mobile: '', email: '', city: '', notes: '', is_active: true });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function edit(p: Partner) {
    editing.value = p;
    form.defaults({
        name: p.name,
        contact_person: p.contact_person ?? '',
        mobile: p.mobile ?? '',
        email: p.email ?? '',
        city: p.city ?? '',
        notes: p.notes ?? '',
        is_active: p.is_active,
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(`/master/partners/${editing.value.id}`, done) : form.post('/master/partners', done);
}
</script>

<template>
    <Head :title="t('Partners')" />
    <PageHeader
        :title="t('Partners')"
        :subtitle="t('Softnite\'s partners who bring Admins. Add a partner once, then choose it on the Admin.')"
    >
        <button class="btn-primary" @click="add"><Plus class="size-4" /> {{ t('Add partner') }}</button>
    </PageHeader>

    <div class="overflow-hidden card">
        <EmptyState v-if="!partners.length" :title="t('No partners yet')" :icon="Handshake" />
        <table v-else class="table">
            <thead>
                <tr>
                    <th>{{ t('Partner') }}</th>
                    <th>{{ t('Contact') }}</th>
                    <th>{{ t('City') }}</th>
                    <th class="text-right">{{ t('Admins') }}</th>
                    <th>{{ t('Status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="p in partners" :key="p.id" :class="!p.is_active && 'opacity-50'">
                    <td class="font-medium text-ink">{{ p.name }}</td>
                    <td>
                        <p>{{ p.contact_person ?? '—' }}</p>
                        <p class="text-xs text-muted">{{ [p.mobile, p.email].filter(Boolean).join(' · ') }}</p>
                    </td>
                    <td>{{ p.city ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ p.tenants_count }}</td>
                    <td>
                        <span :class="p.is_active ? 'pill-green' : 'pill-grey'">{{
                            p.is_active ? t('Active') : t('Off')
                        }}</span>
                    </td>
                    <td class="text-right">
                        <button class="btn-ghost btn-sm" @click="edit(p)">
                            <Pencil class="size-4" /> {{ t('Edit') }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <Modal
        :open="open"
        :title="editing ? t('Edit :name', { name: editing.name }) : t('Add partner')"
        @close="open = false"
    >
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field class="sm:col-span-2" :label="t('Partner name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required maxlength="150"
            /></Field>
            <Field :label="t('Contact person')"><input v-model="form.contact_person" class="input" /></Field>
            <Field :label="t('Mobile')" :error="form.errors.mobile"
                ><input v-model="form.mobile" class="input" inputmode="numeric" maxlength="10"
            /></Field>
            <Field :label="t('Email')" :error="form.errors.email"
                ><input v-model="form.email" type="email" class="input"
            /></Field>
            <Field :label="t('City')"><input v-model="form.city" class="input" /></Field>
            <Field class="sm:col-span-2" :label="t('Note')"
                ><input v-model="form.notes" class="input" maxlength="500"
            /></Field>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"
                ><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" />
                {{ t('Active (shown in the Admin form)') }}</label
            >
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
