<script setup lang="ts">
/** Partner → Connect: chat and video call with its agents, and group chats. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Trash2, UsersRound } from '@lucide/vue';
import { ref } from 'vue';
import ChatBox from '@/components/ChatBox.vue';
import type { ChatContact } from '@/components/ChatBox.vue';
import Field from '@/components/Field.vue';
import GroupCallPicker from '@/components/GroupCallPicker.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Group = { id: number; name: string; agent_ids: number[] };
defineProps<{
    contacts: ChatContact[];
    openWith: number | null;
    groups: Group[];
    agents: { id: number; name: string; hint: string | null }[];
}>();
const { t } = useT();

const open = ref(false);
const editing = ref<Group | null>(null);
const form = useForm({ name: '', agent_ids: [] as number[] });

function start(group: Group | null) {
    editing.value = group;
    form.clearErrors();
    form.name = group?.name ?? '';
    form.agent_ids = group ? [...group.agent_ids] : [];
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => start(null) };
    if (editing.value) {
        form.put(`/partner/chat/groups/${editing.value.id}`, done);
    } else {
        form.post('/partner/chat/groups', done);
    }
}

function remove(group: Group) {
    if (confirm(t('Delete this group and its messages?'))) {
        router.delete(`/partner/chat/groups/${group.id}`, { preserveScroll: true, onSuccess: () => start(null) });
    }
}
</script>

<template>
    <Head :title="t('Chat')" />
    <PageHeader :title="t('Chat')" :subtitle="t('Messages and video calls with your agents.')">
        <GroupCallPicker :contacts="contacts" />
        <button
            class="btn-light"
            @click="
                start(null);
                open = true;
            "
        >
            <UsersRound class="size-4" /> {{ t('Groups') }}
        </button>
    </PageHeader>
    <ChatBox base="/partner/chat" :contacts="contacts" :open-with="openWith" />

    <Modal :open="open" :title="t('Groups')" @close="open = false">
        <ul v-if="groups.length" class="mb-5 divide-y rounded-2xl border">
            <li v-for="group in groups" :key="group.id" class="flex items-center gap-2 px-4 py-2">
                <span class="flex-1 text-ink">
                    {{ group.name }} <span class="text-xs text-muted">({{ group.agent_ids.length }})</span>
                </span>
                <button class="btn-ghost btn-sm" :aria-label="t('Edit')" @click="start(group)">
                    <Pencil class="size-4" />
                </button>
                <button class="btn-ghost btn-sm" :aria-label="t('Delete')" @click="remove(group)">
                    <Trash2 class="size-4" />
                </button>
            </li>
        </ul>
        <!-- Tall enough for the open list of agents -->
        <form class="min-h-96 space-y-4" @submit.prevent="save">
            <p class="font-medium text-ink">{{ editing ? t('Edit group') : t('New group') }}</p>
            <Field :label="t('Group name')" :error="form.errors.name">
                <input v-model="form.name" class="input" required maxlength="80" />
            </Field>
            <Field :label="t('Agents')" :error="form.errors.agent_ids">
                <MultiSelect v-model="form.agent_ids" :options="agents" :placeholder="t('Choose…')" />
            </Field>
            <div class="flex justify-end gap-2">
                <button v-if="editing" type="button" class="btn-light" @click="start(null)">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
