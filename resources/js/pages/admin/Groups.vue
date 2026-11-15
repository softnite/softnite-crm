<script setup lang="ts">
/** Teams of agents. A virtual number or campaign points to a group; its calls / leads go to that group's agents. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, UsersRound } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Group = { id: number; name: string; description: string | null; users_count: number; users: { id: number; name: string }[] };
defineProps<{ groups: Group[] }>();

const open = ref(false);
const editingId = ref<number | null>(null);
const form = useForm({ name: '', description: '' });

function start(g?: Group) {
    editingId.value = g?.id ?? null;
    form.defaults({ name: g?.name ?? '', description: g?.description ?? '' });
    form.reset();
    open.value = true;
}

function save() {
    const done = { onSuccess: () => (open.value = false) };
    if (editingId.value) {
        form.put(`/admin/groups/${editingId.value}`, done);
    } else {
        form.post('/admin/groups', done);
    }
}

function remove(g: Group) {
    if (window.confirm(t('Remove group ":name"? Agents stay.', { name: g.name }))) {
        router.delete(`/admin/groups/${g.id}`);
    }
}
</script>

<template>
    <Head :title="t('Groups')" />
    <PageHeader :title="t('Groups')" :subtitle="t('Teams like Sales or Support. Add agents to groups from the Agents screen.')">
        <button class="btn-primary" @click="start()"><Plus class="size-4" /> {{ t('New group') }}</button>
    </PageHeader>

    <div v-if="!groups.length" class="card"><EmptyState :title="t('No groups yet')" :text="t('Groups are optional. Use them when different numbers or campaigns need different agents.')" :icon="UsersRound" /></div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="g in groups" :key="g.id" class="card p-5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-lg">{{ g.name }}</h2>
                    <p class="text-sm text-muted">{{ g.description }}</p>
                </div>
                <span class="pill-red">{{ t(':count agents', { count: g.users_count }) }}</span>
            </div>
            <div class="mt-4 flex flex-wrap gap-1.5">
                <span v-for="u in g.users" :key="u.id" class="pill-grey">{{ u.name }}</span>
            </div>
            <div class="mt-4 flex gap-1 border-t pt-3">
                <button class="btn-ghost btn-sm" @click="start(g)"><Pencil class="size-4" /> {{ t('Edit') }}</button>
                <button class="btn-ghost btn-sm" @click="remove(g)"><Trash2 class="size-4" /> {{ t('Remove') }}</button>
            </div>
        </div>
    </div>

    <Modal :open="open" :title="editingId ? t('Edit group') : t('New group')" @close="open = false">
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Name')" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>
            <Field :label="t('Description')"><input v-model="form.description" class="input" /></Field>
            <div class="flex justify-end gap-2"><button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button></div>
        </form>
    </Modal>
</template>
