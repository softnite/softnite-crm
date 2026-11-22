<script setup lang="ts">
/** The Admin's public website page + "join us" form (agent or partner). No login needed. */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Headphones, Building2, Send } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/Field.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import { useT } from '@/lib/i18n';
import type { Language } from '@/types';

const props = defineProps<{
    code: string;
    company: string;
    pages: { slug: string; title: string }[];
    page: { slug: string; title: string; body: string | null } | null;
    languages: Language[];
    states: string[];
}>();
const { t } = useT();
const current = usePage();
const paragraphs = computed(() =>
    (props.page?.body ?? '')
        .split(/\n\s*\n/)
        .map((p) => p.trim())
        .filter(Boolean),
);
const form = useForm({
    type: 'agent',
    name: '',
    mobile: '',
    email: '',
    city: '',
    address: '',
    state: '',
    company: '',
    agents_needed: null as number | null,
    experience: '',
    languages: [] as string[],
    message: '',
});

function join() {
    form.post(`/site/${props.code}/join`, { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <Head :title="page?.title ?? company" />
    <div class="min-h-screen wash">
        <header class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 py-5">
            <p class="text-xl font-medium text-ink">{{ company }}</p>
            <nav class="flex flex-wrap gap-1 text-sm">
                <Link
                    v-for="p in pages"
                    :key="p.slug"
                    :href="`/site/${code}/${p.slug}`"
                    class="rounded-full px-3 py-1.5"
                    :class="page?.slug === p.slug ? 'bg-brand text-white' : 'hover:bg-white'"
                    >{{ p.title }}</Link
                >
                <a href="#join" class="rounded-full px-3 py-1.5 text-brand hover:bg-white">{{ t('Join us') }}</a>
            </nav>
        </header>

        <main class="mx-auto grid max-w-6xl gap-10 px-5 pt-6 pb-16 lg:grid-cols-5">
            <article class="lg:col-span-3">
                <span class="pill-red">{{ company }}</span>
                <h1 class="mt-4 text-4xl leading-tight font-medium tracking-tight md:text-5xl">
                    {{ page?.title ?? company }}
                </h1>
                <p v-for="(p, i) in paragraphs" :key="i" class="mt-5 text-lg leading-relaxed whitespace-pre-line">
                    {{ p }}
                </p>
                <p v-if="!page" class="mt-5 text-lg">{{ t('Website coming soon.') }}</p>
            </article>

            <form id="join" class="space-y-4 self-start card p-6 lg:col-span-2" @submit.prevent="join">
                <h2 class="text-xl">{{ t('Join us') }}</h2>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        class="rounded-xl border px-3 py-2.5 text-sm"
                        :class="form.type === 'agent' ? 'border-brand bg-brand-soft text-brand' : ''"
                        @click="form.type = 'agent'"
                    >
                        <Headphones class="mr-1 inline size-4" /> {{ t('Work as agent') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border px-3 py-2.5 text-sm"
                        :class="form.type === 'partner' ? 'border-brand bg-brand-soft text-brand' : ''"
                        @click="form.type = 'partner'"
                    >
                        <Building2 class="mr-1 inline size-4" /> {{ t('Need our service') }}
                    </button>
                </div>
                <Field :label="t('Name')" :error="form.errors.name"
                    ><input v-model="form.name" class="input" required
                /></Field>
                <Field :label="t('Mobile')" :error="form.errors.mobile"
                    ><input v-model="form.mobile" class="input" inputmode="numeric" maxlength="10" required
                /></Field>
                <Field :label="t('Email')" :error="form.errors.email"
                    ><input v-model="form.email" type="email" class="input"
                /></Field>
                <Field v-if="form.type === 'partner'" :label="t('Company')"
                    ><input v-model="form.company" class="input"
                /></Field>
                <Field :label="t('Address')" :error="form.errors.address">
                    <textarea v-model="form.address" class="input" rows="2" maxlength="500" />
                </Field>
                <div class="grid grid-cols-2 gap-3">
                    <Field :label="t('City')"><input v-model="form.city" class="input" /></Field>
                    <Field :label="t('State')"
                        ><select v-model="form.state" class="input">
                            <option value="">—</option>
                            <option v-for="s in states" :key="s" :value="s">{{ s }}</option>
                        </select></Field
                    >
                </div>
                <Field
                    v-if="form.type === 'partner'"
                    :label="t('How many agents do you need?')"
                    :error="form.errors.agents_needed"
                    ><input v-model.number="form.agents_needed" type="number" min="1" class="input"
                /></Field>
                <Field v-else :label="t('Experience')" :error="form.errors.experience"
                    ><input v-model="form.experience" class="input" maxlength="100"
                /></Field>
                <div>
                    <p class="label">
                        {{ form.type === 'agent' ? t('Languages you speak') : t('Preferred language') }}
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <label
                            v-for="l in languages"
                            :key="l.code"
                            class="cursor-pointer rounded-full border px-2.5 py-1 text-xs"
                            :class="form.languages.includes(l.code) ? 'border-brand bg-brand-soft text-brand' : ''"
                        >
                            <input v-model="form.languages" type="checkbox" :value="l.code" class="hidden" />
                            {{ l.name }}
                        </label>
                    </div>
                </div>
                <Field :label="t('Message')"><textarea v-model="form.message" class="input" rows="3" /></Field>
                <button class="btn-primary w-full" :disabled="form.processing">
                    <Send class="size-4" /> {{ t('Send') }}
                </button>
                <p v-if="current.props.flash?.success" class="text-center text-sm text-ok">
                    {{ current.props.flash.success }}
                </p>
            </form>
        </main>
        <footer class="py-6 text-center text-xs text-muted">
            © {{ company }} · {{ t('Powered by Softnite CRM') }}
        </footer>
        <FlashMessages />
    </div>
</template>
