<script setup lang="ts">
/** One campaign: details, and the script + questions & answers for each language (tabs). */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number, statusLabel, statusPill } from '@/lib/format';
import type { Language } from '@/types';

type Script = { language: string; script: string; qa: { q: string; a: string }[] | null };
const props = defineProps<{
    campaign: { id: number; name: string; description: string | null; status: string; group_id: number | null; scripts: Script[] };
    groups: { id: number; name: string }[];
    languages: Language[];
    outcomes: Record<string, number>;
}>();

const details = useForm({ name: props.campaign.name, group_id: props.campaign.group_id, description: props.campaign.description ?? '', status: props.campaign.status });
const lang = ref(props.campaign.scripts[0]?.language ?? 'hi');
const current = computed(() => props.campaign.scripts.find((s) => s.language === lang.value));
const scriptForm = useForm({ script: '', qa: [] as { q: string; a: string }[] });

watch(
    current,
    (s) => {
        scriptForm.defaults({ script: s?.script ?? '', qa: s?.qa ? JSON.parse(JSON.stringify(s.qa)) : [] });
        scriptForm.reset();
    },
    { immediate: true },
);

function saveDetails() {
    details.put(`/admin/campaigns/${props.campaign.id}`, { preserveScroll: true });
}

function saveScript() {
    scriptForm.put(`/admin/campaigns/${props.campaign.id}/scripts/${lang.value}`, { preserveScroll: true });
}

const hasScript = (code: string) => props.campaign.scripts.some((s) => s.language === code);
</script>

<template>
    <Head :title="campaign.name" />
    <Link href="/admin/campaigns" class="mb-3 inline-flex items-center gap-1 text-sm text-muted hover:text-brand"><ArrowLeft class="size-4" /> Campaigns</Link>
    <PageHeader :title="campaign.name" subtitle="Write what agents should say. Agents see the script in their own language.">
        <Link :href="`/admin/leads?campaign_id=${campaign.id}`" class="btn-light">See leads</Link>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <form class="card space-y-4 p-5" @submit.prevent="saveDetails">
                <h2 class="text-lg">Details</h2>
                <Field label="Name" :error="details.errors.name"><input v-model="details.name" class="input" required /></Field>
                <Field label="Leads go to">
                    <select v-model="details.group_id" class="input"><option :value="null">All agents</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select>
                </Field>
                <Field label="Status">
                    <select v-model="details.status" class="input"><option value="active">Active</option><option value="paused">Paused</option><option value="closed">Closed</option></select>
                </Field>
                <Field label="Notes for agents"><textarea v-model="details.description" class="input" rows="3" /></Field>
                <button class="btn-primary w-full" :disabled="details.processing">Save details</button>
            </form>

            <div class="card p-5">
                <h2 class="mb-3 text-lg">Results</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="(n, status) in outcomes" :key="status" class="flex items-center justify-between"><span :class="statusPill(String(status))">{{ statusLabel(String(status)) }}</span><span class="tabular-nums">{{ number(n) }}</span></li>
                    <li v-if="!Object.keys(outcomes).length" class="text-muted">No leads yet.</li>
                </ul>
            </div>
        </div>

        <div class="card p-5 lg:col-span-2">
            <div class="mb-4 flex flex-wrap gap-1.5">
                <button
                    v-for="l in languages"
                    :key="l.code"
                    class="rounded-full border px-3 py-1.5 text-sm transition"
                    :class="lang === l.code ? 'border-brand bg-brand text-white' : hasScript(l.code) ? 'border-brand/40 text-brand' : 'text-muted hover:border-brand/40'"
                    @click="lang = l.code"
                >
                    {{ l.name }}<span v-if="hasScript(l.code) && lang !== l.code"> ✓</span>
                </button>
            </div>

            <form class="space-y-5" @submit.prevent="saveScript">
                <Field :label="`Script — ${languages.find((l) => l.code === lang)?.english}`" :error="scriptForm.errors.script" hint="Use [name] where the customer's name should be said.">
                    <textarea v-model="scriptForm.script" class="input min-h-48 leading-relaxed" placeholder="Namaste [name] ji, main Softnite se bol rahi hoon…" required />
                </Field>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="label mb-0">Questions customers ask</p>
                        <button type="button" class="btn-ghost btn-sm" @click="scriptForm.qa.push({ q: '', a: '' })"><Plus class="size-4" /> Add</button>
                    </div>
                    <div v-for="(item, i) in scriptForm.qa" :key="i" class="mb-3 rounded-2xl border bg-gray-50/50 p-3">
                        <div class="flex gap-2">
                            <input v-model="item.q" class="input" placeholder="Question" required />
                            <button type="button" class="btn-ghost p-2" aria-label="Remove" @click="scriptForm.qa.splice(i, 1)"><Trash2 class="size-4" /></button>
                        </div>
                        <textarea v-model="item.a" class="input mt-2" rows="2" placeholder="Answer the agent gives" required />
                    </div>
                    <p v-if="!scriptForm.qa.length" class="rounded-2xl border border-dashed p-4 text-center text-sm text-muted">e.g. "What is the price?" → "₹999 per month, first month free."</p>
                </div>

                <div class="flex justify-end"><button class="btn-primary" :disabled="scriptForm.processing">Save {{ languages.find((l) => l.code === lang)?.english }} script</button></div>
            </form>
        </div>
    </div>
</template>
