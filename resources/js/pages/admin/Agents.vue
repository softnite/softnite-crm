<script setup lang="ts">
/**
 * People of this Admin: agents (human or AI) and sub-admins.
 * An agent has a login ID, the languages they speak, two phone numbers (the operator rings them),
 * whether they take incoming / outgoing calls, and groups.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { Bot, Headphones, Pencil, Plus, UserCog } from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { relative, statusPill } from '@/lib/format';
import type { Language } from '@/types';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Person = {
    id: number; name: string; email: string | null; agent_code: string | null; role: string; agent_kind: string;
    languages: string[] | null; phone_1: string | null; phone_2: string | null; takes_incoming: boolean; takes_outgoing: boolean;
    locale: string; status: string; is_active: boolean; payroll_by: string; last_seen_at: string | null; group_ids: number[]; groups: string[]; number_ids: number[]; numbers: { number: string; direction: string }[];
};

const props = defineProps<{ people: Person[]; groups: { id: number; name: string }[]; numbers: { id: number; number: string; direction: 'in' | 'out'; label: string | null }[]; languages: Language[]; agentLimit: number | null; canManageSubAdmins: boolean }>();

const open = ref(false);
const editingId = ref<number | null>(null);
const blank = () => ({
    name: '', role: 'agent', email: '', agent_code: '', password: '', agent_kind: 'human', languages: ['hi'] as string[],
    phone_1: '', phone_2: '', takes_incoming: true, takes_outgoing: true, locale: 'en', is_active: true, group_ids: [] as number[], number_ids: [] as number[],
});
const form = useForm(blank());
const activeAgents = computed(() => props.people.filter((p) => p.role === 'agent' && p.is_active).length);
const languageName = (code: string) => props.languages.find((l) => l.code === code)?.english ?? code;

function startNew(role: 'agent' | 'sub_admin' = 'agent') {
    editingId.value = null;
    form.defaults({ ...blank(), role, agent_code: role === 'agent' ? `A${String(props.people.length + 1).padStart(3, '0')}` : '' });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function startEdit(p: Person) {
    editingId.value = p.id;
    form.defaults({
        name: p.name, role: p.role, email: p.email ?? '', agent_code: p.agent_code ?? '', password: '', agent_kind: p.agent_kind,
        languages: p.languages ?? [], phone_1: p.phone_1 ?? '', phone_2: p.phone_2 ?? '', takes_incoming: p.takes_incoming,
        takes_outgoing: p.takes_outgoing, locale: p.locale, is_active: p.is_active, group_ids: p.group_ids, number_ids: p.number_ids,
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    const done = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editingId.value) {
        form.put(`/admin/agents/${editingId.value}`, done);
    } else {
        form.post('/admin/agents', done);
    }
}
</script>

<template>
    <Head :title="t('Agents')" />
    <PageHeader :title="t('Agents')" :subtitle="agentLimit ? t(':active of :limit agents in your package', { active: activeAgents, limit: agentLimit }) : t(':count active agents', { count: activeAgents })">
        <button v-if="canManageSubAdmins" class="btn-light" @click="startNew('sub_admin')"><UserCog class="size-4" /> {{ t('Add sub-admin') }}</button>
        <button class="btn-primary" @click="startNew('agent')"><Plus class="size-4" /> {{ t('Add agent') }}</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <EmptyState v-if="!people.length" :title="t('No agents yet')" :text="t('Add your telecallers. Each one gets a login ID and the languages they speak.')" :icon="Headphones">
            <button class="btn-primary" @click="startNew('agent')"><Plus class="size-4" /> {{ t('Add agent') }}</button>
        </EmptyState>
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ t('Name') }}</th><th>{{ t('Login') }}</th><th>{{ t('Languages') }}</th><th>{{ t('Phones') }}</th><th>{{ t('Calls') }}</th><th>{{ t('Departments') }}</th><th>{{ t('Status') }}</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="p in people" :key="p.id" :class="!p.is_active && 'opacity-50'">
                        <td>
                            <div class="flex items-center gap-2">
                                <Bot v-if="p.agent_kind === 'ai'" class="size-4 text-info" />
                                <span class="font-medium text-ink">{{ p.name }}</span>
                                <span v-if="p.payroll_by === 'softnite'" class="pill-blue ml-1" :title="t('Leave and salary are handled by Softnite')">{{ t('Softnite payroll') }}</span>
                                <span v-if="p.role === 'sub_admin'" class="pill-blue">{{ t('Sub-admin') }}</span>
                                <span v-if="p.agent_kind === 'ai'" class="pill-blue">{{ t('AI') }}</span>
                            </div>
                        </td>
                        <td class="tabular-nums">{{ p.agent_code ?? p.email }}</td>
                        <td class="text-xs">{{ (p.languages ?? []).map(languageName).join(', ') || '—' }}</td>
                        <td class="text-xs tabular-nums">{{ p.phone_1 ?? '—' }}<br />{{ p.phone_2 }}<p v-for="n in p.numbers" :key="n.number" class="text-brand">{{ n.direction === 'in' ? '↓' : '↑' }} {{ n.number }}</p></td>
                        <td class="text-xs">
                            <span v-if="p.role === 'agent'">{{ [p.takes_incoming && 'Incoming', p.takes_outgoing && 'Outgoing'].filter(Boolean).join(' + ') }}</span>
                        </td>
                        <td class="text-xs">{{ p.groups.join(', ') || '—' }}</td>
                        <td>
                            <span v-if="!p.is_active" class="pill-grey">{{ t('Off') }}</span>
                            <span v-else :class="statusPill(p.status)">{{ p.status }}</span>
                            <p class="mt-1 text-[11px] text-muted">seen {{ relative(p.last_seen_at) }}</p>
                        </td>
                        <td class="text-right"><button class="btn-ghost btn-sm" @click="startEdit(p)"><Pencil class="size-4" /> {{ t('Edit') }}</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal :open="open" :title="editingId ? t('Edit :name', { name: form.name }) : form.role === 'agent' ? t('Add agent') : t('Add sub-admin')" wide @close="open = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('Full name')" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>

            <template v-if="form.role === 'agent'">
                <Field :label="t('Agent type')">
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" class="rounded-xl border px-3 py-2.5 text-sm" :class="form.agent_kind === 'human' ? 'border-brand bg-brand-soft text-brand' : ''" @click="form.agent_kind = 'human'"><Headphones class="mr-1 inline size-4" /> {{ t('Human') }}</button>
                        <button type="button" class="rounded-xl border px-3 py-2.5 text-sm" :class="form.agent_kind === 'ai' ? 'border-brand bg-brand-soft text-brand' : ''" @click="form.agent_kind = 'ai'"><Bot class="mr-1 inline size-4" /> {{ t('AI voice') }}</button>
                    </div>
                </Field>
                <Field :label="t('Agent ID (login)')" :hint="t('e.g. SN-A001')" :error="form.errors.agent_code"><input v-model="form.agent_code" class="input uppercase" required /></Field>
            </template>
            <Field v-else :label="t('Login email')" :error="form.errors.email"><input v-model="form.email" type="email" class="input" required /></Field>

            <Field :label="editingId ? t('New password (leave empty to keep)') : t('Password')" :error="form.errors.password">
                <input v-model="form.password" type="text" class="input" :required="!editingId" minlength="6" autocomplete="new-password" />
            </Field>

            <template v-if="form.role === 'agent'">
                <Field v-if="form.agent_kind === 'human'" :label="t('Phone 1 (rings first)')" :error="form.errors.phone_1"><input v-model="form.phone_1" class="input" inputmode="numeric" maxlength="10" required /></Field>
                <Field v-if="form.agent_kind === 'human'" :label="t('Phone 2 (backup)')" :error="form.errors.phone_2"><input v-model="form.phone_2" class="input" inputmode="numeric" maxlength="10" required /></Field>

                <div class="sm:col-span-2">
                    <p class="label">{{ t('Languages spoken') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="l in languages" :key="l.code" class="cursor-pointer rounded-full border px-3 py-1.5 text-sm transition" :class="form.languages.includes(l.code) ? 'border-brand bg-brand-soft text-brand' : 'hover:border-brand/40'">
                            <input v-model="form.languages" type="checkbox" :value="l.code" class="hidden" /> {{ l.name }}
                        </label>
                    </div>
                    <p v-if="form.errors.languages" class="mt-1 text-xs text-brand">{{ form.errors.languages }}</p>
                </div>

                <div class="flex flex-wrap gap-4 sm:col-span-2">
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.takes_incoming" type="checkbox" class="size-4 accent-brand" /> {{ t('Takes incoming calls') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.takes_outgoing" type="checkbox" class="size-4 accent-brand" /> {{ t('Gets leads to call') }}</label>
                </div>

                <div v-if="groups.length" class="sm:col-span-2">
                    <p class="label">{{ t('Departments') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="g in groups" :key="g.id" class="cursor-pointer rounded-full border px-3 py-1.5 text-sm" :class="form.group_ids.includes(g.id) ? 'border-brand bg-brand-soft text-brand' : ''">
                            <input v-model="form.group_ids" type="checkbox" :value="g.id" class="hidden" /> {{ g.name }}
                        </label>
                    </div>
                </div>
            </template>

            <!-- Only numbers Softnite gave this Admin can be chosen -->
            <template v-if="form.role === 'agent'">
                <div v-for="direction in ['in', 'out']" :key="direction">
                    <p class="label">{{ direction === 'in' ? t('Incoming numbers') : t('Outgoing numbers') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="n in numbers.filter((x) => x.direction === direction)" :key="n.id" class="cursor-pointer rounded-full border px-3 py-1.5 text-sm tabular-nums" :class="form.number_ids.includes(n.id) ? 'border-brand bg-brand-soft text-brand' : ''" :title="n.label ?? ''">
                            <input v-model="form.number_ids" type="checkbox" :value="n.id" class="hidden" /> {{ n.number }}
                        </label>
                        <p v-if="!numbers.some((x) => x.direction === direction)" class="text-xs text-muted">{{ t('Softnite has not given you such a number yet.') }}</p>
                    </div>
                </div>
            </template>

            <Field :label="t('App language')">
                <select v-model="form.locale" class="input"><option v-for="l in languages" :key="l.code" :value="l.code">{{ l.name }} · {{ l.english }}</option></select>
            </Field>
            <label class="flex items-center gap-2 self-end pb-3 text-sm"><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> {{ t('Login switched on') }}</label>

            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
