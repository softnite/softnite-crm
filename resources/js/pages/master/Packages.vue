<script setup lang="ts">
/** Master Admin: plans sold to Admins — price per agent, limits, recording days and features. */
import { Head, useForm } from '@inertiajs/vue3';
import { Check, Pencil, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

type Pkg = {
    id: number;
    name: string;
    price_per_agent: string;
    price_per_ai_agent: string;
    price_per_minute_human: string;
    price_per_minute_ai: string;
    max_agents: number;
    included_incoming: number;
    included_outgoing: number;
    price_extra_incoming: string;
    price_extra_outgoing: string;
    maintenance_fee: string;
    recording_days: number;
    features: string[] | null;
    is_active: boolean;
    tenants_count: number;
};

defineProps<{ packages: Pkg[]; features: Record<string, string> }>();

const open = ref(false);
const editingId = ref<number | null>(null);
const form = useForm({
    name: '',
    price_per_agent: 999,
    price_per_ai_agent: 0,
    price_per_minute_human: 0,
    price_per_minute_ai: 0,
    max_agents: 5,
    included_incoming: 1,
    included_outgoing: 1,
    price_extra_incoming: 0,
    price_extra_outgoing: 0,
    maintenance_fee: 0,
    recording_days: 90,
    features: [] as string[],
    is_active: true,
});

function startNew() {
    editingId.value = null;
    form.defaults({
        name: '',
        price_per_agent: 999,
        price_per_ai_agent: 0,
        price_per_minute_human: 0,
        price_per_minute_ai: 0,
        max_agents: 5,
        included_incoming: 1,
        included_outgoing: 1,
        price_extra_incoming: 0,
        price_extra_outgoing: 0,
        maintenance_fee: 0,
        recording_days: 90,
        features: [],
        is_active: true,
    });
    form.reset();
    open.value = true;
}

function startEdit(p: Pkg) {
    editingId.value = p.id;
    form.defaults({
        name: p.name,
        price_per_agent: Number(p.price_per_agent),
        price_per_ai_agent: Number(p.price_per_ai_agent),
        price_per_minute_human: Number(p.price_per_minute_human),
        price_per_minute_ai: Number(p.price_per_minute_ai),
        max_agents: p.max_agents,
        included_incoming: p.included_incoming,
        included_outgoing: p.included_outgoing,
        price_extra_incoming: Number(p.price_extra_incoming),
        price_extra_outgoing: Number(p.price_extra_outgoing),
        maintenance_fee: Number(p.maintenance_fee),
        recording_days: p.recording_days,
        features: p.features ?? [],
        is_active: p.is_active,
    });
    form.reset();
    open.value = true;
}

function save() {
    const done = { onSuccess: () => (open.value = false) };
    if (editingId.value) {
        form.put(`/master/packages/${editingId.value}`, done);
    } else {
        form.post('/master/packages', done);
    }
}
</script>

<template>
    <Head :title="t('Packages')" />
    <PageHeader :title="t('Packages')" :subtitle="t('What each Admin pays for and what they get.')">
        <button class="btn-primary" @click="startNew"><Plus class="size-4" /> {{ t('New package') }}</button>
    </PageHeader>

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="p in packages" :key="p.id" class="flex flex-col card p-6" :class="!p.is_active && 'opacity-60'">
            <div class="flex items-start justify-between">
                <div>
                    <span class="pill-red">{{ p.tenants_count }} Admins</span>
                    <h2 class="mt-3 text-xl">{{ p.name }}</h2>
                </div>
                <button class="btn-ghost p-2" :aria-label="t('Edit')" @click="startEdit(p)">
                    <Pencil class="size-4" />
                </button>
            </div>
            <p class="mt-3">
                <span class="text-3xl font-medium text-ink">₹{{ number(Number(p.price_per_agent)) }}</span>
                <span class="text-sm text-muted">{{ t('/ human agent / month') }}</span>
            </p>
            <p class="text-sm text-muted">₹{{ number(Number(p.price_per_ai_agent)) }} {{ t('/ AI agent / month') }}</p>
            <p class="text-sm text-muted">
                {{
                    t('Calls: ₹:human / min human · ₹:ai / min AI (from the wallet)', {
                        human: Number(p.price_per_minute_human),
                        ai: Number(p.price_per_minute_ai),
                    })
                }}
            </p>
            <ul class="mt-5 space-y-2 text-sm">
                <li>
                    {{ t('Up to') }} <b class="font-medium text-ink">{{ p.max_agents }}</b> {{ t('agents') }}
                </li>
                <li>
                    {{
                        t(':count incoming numbers, then ₹:price each / month', {
                            count: p.included_incoming,
                            price: number(Number(p.price_extra_incoming)),
                        })
                    }}
                </li>
                <li>
                    {{
                        t(':count outgoing numbers, then ₹:price each / month', {
                            count: p.included_outgoing,
                            price: number(Number(p.price_extra_outgoing)),
                        })
                    }}
                </li>
                <li v-if="Number(p.maintenance_fee)">
                    {{ t('Yearly maintenance') }}
                    <b class="font-medium text-ink">₹{{ number(Number(p.maintenance_fee)) }}</b> + GST
                </li>
                <li>
                    {{ t('Recordings kept') }} <b class="font-medium text-ink">{{ p.recording_days }}</b>
                    {{ t('days') }}
                </li>
            </ul>
            <ul class="mt-4 space-y-1.5 border-t pt-4 text-sm">
                <li
                    v-for="(label, key) in features"
                    :key="key"
                    class="flex items-center gap-2"
                    :class="p.features?.includes(key) ? 'text-ink' : 'text-muted/50 line-through'"
                >
                    <Check class="size-4" :class="p.features?.includes(key) ? 'text-ok' : 'text-muted/40'" />
                    {{ label }}
                </li>
            </ul>
        </div>
    </div>

    <Modal :open="open" :title="editingId ? t('Edit package') : t('New package')" @close="open = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field class="sm:col-span-2" :label="t('Name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required
            /></Field>
            <Field :label="t('Price per human agent / month (₹)')" :error="form.errors.price_per_agent"
                ><input v-model.number="form.price_per_agent" type="number" min="0" class="input" required
            /></Field>
            <Field :label="t('Price per AI agent / month (₹)')" :error="form.errors.price_per_ai_agent"
                ><input v-model.number="form.price_per_ai_agent" type="number" min="0" class="input" required
            /></Field>
            <Field
                :label="t('Call price per minute — human agent (₹)')"
                :hint="t('Taken from the wallet for every started minute of talk. 0 = free.')"
                :error="form.errors.price_per_minute_human"
                ><input
                    v-model.number="form.price_per_minute_human"
                    type="number"
                    min="0"
                    step="0.01"
                    class="input"
                    required
            /></Field>
            <Field :label="t('Call price per minute — AI agent (₹)')" :error="form.errors.price_per_minute_ai"
                ><input
                    v-model.number="form.price_per_minute_ai"
                    type="number"
                    min="0"
                    step="0.01"
                    class="input"
                    required
            /></Field>
            <Field :label="t('Max agents')" :error="form.errors.max_agents"
                ><input v-model.number="form.max_agents" type="number" min="1" class="input" required
            /></Field>
            <Field :label="t('Incoming numbers in the plan')" :error="form.errors.included_incoming"
                ><input v-model.number="form.included_incoming" type="number" min="0" class="input" required
            /></Field>
            <Field
                :label="t('Add-on: every extra incoming number / month (₹)')"
                :hint="t('Added at renewal for numbers above the plan.')"
                :error="form.errors.price_extra_incoming"
                ><input
                    v-model.number="form.price_extra_incoming"
                    type="number"
                    min="0"
                    step="0.01"
                    class="input"
                    required
            /></Field>
            <Field :label="t('Outgoing numbers in the plan')" :error="form.errors.included_outgoing"
                ><input v-model.number="form.included_outgoing" type="number" min="0" class="input" required
            /></Field>
            <Field
                :label="t('Add-on: every extra outgoing number / month (₹)')"
                :hint="t('Added at renewal for numbers above the plan.')"
                :error="form.errors.price_extra_outgoing"
                ><input
                    v-model.number="form.price_extra_outgoing"
                    type="number"
                    min="0"
                    step="0.01"
                    class="input"
                    required
            /></Field>
            <Field
                :label="t('Yearly maintenance (₹, before GST)')"
                :hint="t('One GST bill a year; 0 = none. Everything else is paid from the wallet.')"
                :error="form.errors.maintenance_fee"
            >
                <input v-model.number="form.maintenance_fee" type="number" min="0" step="0.01" class="input" required />
            </Field>
            <Field :label="t('Keep recordings (days)')" :error="form.errors.recording_days"
                ><input v-model.number="form.recording_days" type="number" min="1" class="input" required
            /></Field>
            <div class="sm:col-span-2">
                <p class="label">{{ t('Features') }}</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label
                        v-for="(label, key) in features"
                        :key="key"
                        class="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm"
                    >
                        <input v-model="form.features" type="checkbox" :value="key" class="size-4 accent-brand" />
                        {{ label }}
                    </label>
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"
                ><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" />
                {{ t('Available for new Admins') }}</label
            >
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
