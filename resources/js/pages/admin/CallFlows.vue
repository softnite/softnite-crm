<script setup lang="ts">
/** Admin → Incoming calls: the call flows and the numbers they answer. */
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Headphones, PhoneIncoming, Plus, Workflow } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import HoldMusic from '@/components/HoldMusic.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

defineProps<{
    flows: { id: number; name: string; is_active: boolean; numbers: string[]; keys: string[] }[];
    freeNumbers: string[];
    incomingCount: number;
    departmentCount: number;
    holdAudio: string | null;
    audioBase: string;
}>();
const { t } = useT();
const open = ref(false);
const form = useForm({ name: '' });
</script>

<template>
    <Head :title="t('Incoming calls')" />
    <PageHeader
        :title="t('Incoming calls')"
        :subtitle="t('What a caller hears, which keys they press, and which agents ring.')"
    >
        <button class="btn-primary" @click="open = true"><Plus class="size-4" /> {{ t('New call flow') }}</button>
    </PageHeader>

    <!-- The order to set it up -->
    <div class="mb-5 grid gap-3 md:grid-cols-3">
        <Link href="/admin/numbers" class="flex gap-3 card p-4 hover:border-brand/40"
            ><PhoneIncoming class="size-5 shrink-0 text-brand" />
            <div>
                <p class="font-medium text-ink">1. {{ t('Incoming numbers') }}</p>
                <p class="text-xs text-muted">
                    {{
                        incomingCount
                            ? t(':count numbers from Softnite', { count: incomingCount })
                            : t('None yet — ask Softnite.')
                    }}
                </p>
            </div></Link
        >
        <Link href="/admin/groups" class="flex gap-3 card p-4 hover:border-brand/40"
            ><Headphones class="size-5 shrink-0 text-brand" />
            <div>
                <p class="font-medium text-ink">2. {{ t('Departments and their agents') }}</p>
                <p class="text-xs text-muted">
                    {{
                        departmentCount
                            ? t(':count departments', { count: departmentCount })
                            : t('Make one first, e.g. Sales.')
                    }}
                </p>
            </div></Link
        >
        <div class="flex gap-3 card p-4">
            <Workflow class="size-5 shrink-0 text-brand" />
            <div>
                <p class="font-medium text-ink">3. {{ t('Call flow') }}</p>
                <p class="text-xs text-muted">{{ t('Welcome message, languages, keys, working hours.') }}</p>
            </div>
        </div>
    </div>

    <HoldMusic :path="holdAudio" class="mb-5" />

    <p v-if="freeNumbers.length" class="mb-4 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn">
        {{ t('Without a call flow: :numbers', { numbers: freeNumbers.join(', ') }) }}
    </p>

    <div class="grid gap-4 md:grid-cols-2">
        <Link v-for="f in flows" :key="f.id" :href="`/admin/call-flows/${f.id}`" class="card p-5 hover:border-brand/40">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-lg">{{ f.name }}</h2>
                <span :class="f.is_active ? 'pill-green' : 'pill-grey'">{{
                    f.is_active ? t('Active') : t('Off')
                }}</span>
            </div>
            <p class="mt-1 text-sm text-body tabular-nums">{{ f.numbers.join(', ') || t('No number chosen') }}</p>
            <div class="mt-3 flex flex-wrap gap-1.5">
                <span v-for="key in f.keys" :key="key" class="pill-grey">{{ key }}</span>
            </div>
        </Link>
    </div>
    <p v-if="!flows.length" class="card p-8 text-center text-sm text-muted">
        {{ t('No call flow yet. Press "New call flow".') }}
    </p>

    <Modal :open="open" :title="t('New call flow')" @close="open = false">
        <form class="space-y-4" @submit.prevent="form.post('/admin/call-flows')">
            <Field :label="t('Name')" :error="form.errors.name"
                ><input v-model="form.name" class="input" required maxlength="80" :placeholder="t('e.g. Main number')"
            /></Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Next') }}</button>
            </div>
        </form>
    </Modal>
</template>
