<script setup lang="ts">
/** Departments: which agents ring, in which order, for how long, and what happens when nobody answers. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2, UsersRound, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type Agent = { id: number; name: string; phone_1: string | null; languages: string[] | null; takes_incoming: boolean };
type Department = {
    id: number;
    name: string;
    description: string | null;
    ring_strategy: string;
    ring_seconds: number;
    no_answer: string;
    fallback_group_id: number | null;
    sticky_agent: boolean;
    agents: { id: number; name: string }[];
};
const props = defineProps<{
    departments: Department[];
    agents: Agent[];
    ringOptions: Record<string, string>;
    noAnswerOptions: Record<string, string>;
}>();
const { t } = useT();

const open = ref(false);
const editingId = ref<number | null>(null);
const blank = () => ({
    name: '',
    description: '',
    ring_strategy: 'in_order',
    ring_seconds: 20,
    no_answer: 'callback',
    fallback_group_id: null as number | null,
    sticky_agent: true,
    agent_ids: [] as number[],
});
const form = useForm(blank());

const others = computed(() => props.departments.filter((d) => d.id !== editingId.value));
const chosen = computed(() =>
    form.agent_ids.map((id) => props.agents.find((a) => a.id === id)).filter((a): a is Agent => !!a),
);
const notChosen = computed(() => props.agents.filter((a) => !form.agent_ids.includes(a.id)));

function start(d?: Department) {
    editingId.value = d?.id ?? null;
    form.defaults(
        d
            ? {
                  name: d.name,
                  description: d.description ?? '',
                  ring_strategy: d.ring_strategy,
                  ring_seconds: d.ring_seconds,
                  no_answer: d.no_answer,
                  fallback_group_id: d.fallback_group_id,
                  sticky_agent: d.sticky_agent,
                  agent_ids: d.agents.map((a) => a.id),
              }
            : blank(),
    );
    form.reset();
    form.clearErrors();
    open.value = true;
}

function move(index: number, by: number) {
    const ids = [...form.agent_ids];
    [ids[index], ids[index + by]] = [ids[index + by], ids[index]];
    form.agent_ids = ids;
}

function addAgent(e: Event) {
    const select = e.target as HTMLSelectElement;
    if (select.value) {
        form.agent_ids = [...form.agent_ids, Number(select.value)];
        select.value = '';
    }
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editingId.value ? form.put(`/admin/groups/${editingId.value}`, done) : form.post('/admin/groups', done);
}

function remove(d: Department) {
    if (window.confirm(t('Remove department ":name"? Agents stay.', { name: d.name }))) {
        router.delete(`/admin/groups/${d.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="t('Departments')" />
    <PageHeader
        :title="t('Departments')"
        :subtitle="t('Teams like Sales or Support. Incoming calls and campaigns go to a department.')"
    >
        <button class="btn-primary" @click="start()"><Plus class="size-4" /> {{ t('New department') }}</button>
    </PageHeader>

    <div v-if="!departments.length" class="card">
        <EmptyState
            :title="t('No departments yet')"
            :text="t('Make a department, add its agents, then choose it in Incoming calls.')"
            :icon="UsersRound"
        />
    </div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="d in departments" :key="d.id" class="flex flex-col card p-5">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-lg">{{ d.name }}</h2>
                    <p class="text-sm text-muted">{{ d.description }}</p>
                </div>
                <span class="pill-red whitespace-nowrap">{{ t(':count agents', { count: d.agents.length }) }}</span>
            </div>
            <p class="mt-3 text-xs text-muted">
                {{ t(ringOptions[d.ring_strategy]) }} · {{ t(':count seconds each', { count: d.ring_seconds }) }}
            </p>
            <ol class="mt-2 flex-1 space-y-1 text-sm">
                <li v-for="(a, i) in d.agents" :key="a.id">{{ i + 1 }}. {{ a.name }}</li>
            </ol>
            <p v-if="!d.agents.length" class="text-sm text-brand">
                {{ t('No agents: calls to it cannot be answered.') }}
            </p>
            <div class="mt-4 flex gap-1 border-t pt-3">
                <button class="btn-ghost btn-sm" @click="start(d)"><Pencil class="size-4" /> {{ t('Edit') }}</button>
                <button class="btn-ghost btn-sm" @click="remove(d)"><Trash2 class="size-4" /> {{ t('Remove') }}</button>
            </div>
        </div>
    </div>

    <Modal :open="open" :title="editingId ? t('Edit department') : t('New department')" wide @close="open = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('Name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required maxlength="80" :placeholder="t('e.g. Sales')"
            /></Field>
            <Field :label="t('Description')"><input v-model="form.description" class="input" maxlength="255" /></Field>

            <div class="sm:col-span-2">
                <p class="label">{{ t('Agents who get the calls (ringing order)') }}</p>
                <div
                    v-for="(a, i) in chosen"
                    :key="a.id"
                    class="mb-1.5 flex items-center gap-2 rounded-xl border px-3 py-2 text-sm"
                >
                    <span class="grid size-6 place-items-center rounded-full bg-brand-soft text-xs text-brand">{{
                        i + 1
                    }}</span>
                    <span class="flex-1"
                        ><b class="font-medium text-ink">{{ a.name }}</b>
                        <span class="text-xs text-muted">{{ a.phone_1 ?? t('no phone number') }}</span>
                        <span v-if="!a.takes_incoming" class="pill-amber">{{
                            t('Incoming is off for this agent')
                        }}</span></span
                    >
                    <button
                        type="button"
                        class="btn-ghost p-1.5"
                        :disabled="i === 0"
                        :aria-label="t('Move up')"
                        @click="move(i, -1)"
                    >
                        <ArrowUp class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="btn-ghost p-1.5"
                        :disabled="i === chosen.length - 1"
                        :aria-label="t('Move down')"
                        @click="move(i, 1)"
                    >
                        <ArrowDown class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="btn-ghost p-1.5"
                        :aria-label="t('Remove')"
                        @click="form.agent_ids = form.agent_ids.filter((id) => id !== a.id)"
                    >
                        <X class="size-4" />
                    </button>
                </div>
                <select class="input" @change="addAgent">
                    <option value="">{{ notChosen.length ? t('Add an agent…') : t('All agents are added') }}</option>
                    <option v-for="a in notChosen" :key="a.id" :value="a.id">
                        {{ a.name }} · {{ a.phone_1 ?? '—' }}
                    </option>
                </select>
            </div>

            <Field :label="t('How the phones ring')"
                ><select v-model="form.ring_strategy" class="input">
                    <option v-for="(label, key) in ringOptions" :key="key" :value="key">{{ t(label) }}</option>
                </select></Field
            >
            <Field :label="t('Ring each phone (seconds)')" :error="form.errors.ring_seconds"
                ><input v-model.number="form.ring_seconds" type="number" min="5" max="120" class="input" required
            /></Field>
            <Field :label="t('If nobody answers')"
                ><select v-model="form.no_answer" class="input">
                    <option v-for="(label, key) in noAnswerOptions" :key="key" :value="key">{{ t(label) }}</option>
                </select></Field
            >
            <Field
                v-if="form.no_answer === 'department'"
                :label="t('The other department')"
                :error="form.errors.fallback_group_id"
                ><select v-model="form.fallback_group_id" class="input" required>
                    <option :value="null" disabled>—</option>
                    <option v-for="d in others" :key="d.id" :value="d.id">{{ d.name }}</option>
                </select></Field
            >
            <label class="flex items-center gap-2 text-sm sm:col-span-2"
                ><input v-model="form.sticky_agent" type="checkbox" class="size-4 accent-brand" />
                {{ t('A caller who called before first rings the same agent') }}</label
            >
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
