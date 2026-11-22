<script setup lang="ts">
/** One login page for everyone: Master Admin, Admins, sub-admins and agents (email or agent ID). */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Eye, EyeOff, Headphones, Languages, PhoneIncoming, ShieldCheck } from '@lucide/vue';
import { ref } from 'vue';
import Logo from '@/components/Logo.vue';
import { useT } from '@/lib/i18n';

defineProps<{ status?: string }>();

const { t } = useT();
const page = usePage();
const showPassword = ref(false);
const form = useForm({ login: '', password: '' });

function submit() {
    form.post('/login', { onFinish: () => form.reset('password') });
}

function pickLanguage(e: Event) {
    router.post('/language', { locale: (e.target as HTMLSelectElement).value }, { preserveState: false });
}
</script>

<template>
    <Head :title="t('Log in')" />
    <div class="relative min-h-screen overflow-clip wash">
        <!-- soft red glow, like the landing page -->
        <div class="pointer-events-none absolute -top-40 -right-40 size-[520px] rounded-full bg-brand/10 blur-3xl" />
        <div class="pointer-events-none absolute top-1/2 -left-48 size-[420px] rounded-full bg-[#c9b8ff]/30 blur-3xl" />

        <div class="relative mx-auto grid min-h-screen max-w-6xl items-center gap-12 px-5 py-10 lg:grid-cols-2">
            <!-- Left: what this is -->
            <div class="hidden lg:block">
                <Logo />
                <span class="mt-10 pill-red">Softnite CRM · {{ t('Call center + CRM') }}</span>
                <h1 class="mt-4 text-5xl leading-[1.1] font-medium tracking-tight">
                    {{ t('Every call answered.') }}<br />
                    <span class="text-brand">{{ t('Every lead followed up.') }}</span>
                </h1>
                <p class="mt-5 max-w-md text-lg">
                    {{
                        t(
                            'Incoming IVR, leads from Excel and Facebook, masked numbers, recordings and reports — in your language.',
                        )
                    }}
                </p>
                <div class="mt-10 grid max-w-md grid-cols-3 gap-3">
                    <div class="card p-4">
                        <PhoneIncoming class="size-5 text-brand" />
                        <p class="mt-2 text-sm text-ink">{{ t('Incoming IVR') }}</p>
                    </div>
                    <div class="card p-4">
                        <ShieldCheck class="size-5 text-brand" />
                        <p class="mt-2 text-sm text-ink">{{ t('Masked numbers') }}</p>
                    </div>
                    <div class="card p-4">
                        <Languages class="size-5 text-brand" />
                        <p class="mt-2 text-sm text-ink">{{ t('12 languages') }}</p>
                    </div>
                </div>
            </div>

            <!-- Right: the form -->
            <div class="mx-auto w-full max-w-md">
                <div class="mb-8 flex flex-col items-center gap-2 lg:hidden">
                    <Logo /><span class="pill-red">Softnite CRM</span>
                </div>
                <div class="card p-7 shadow-[var(--shadow-lift)] md:p-9">
                    <div class="mb-7 flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-2xl">{{ t('Welcome back') }}</h2>
                            <p class="mt-1 text-sm text-muted">{{ t('Log in with your email or agent ID') }}</p>
                        </div>
                        <span class="grid size-11 place-items-center rounded-2xl bg-brand-soft text-brand"
                            ><Headphones class="size-5"
                        /></span>
                    </div>

                    <p v-if="status" class="mb-4 rounded-xl bg-ok-soft px-4 py-3 text-sm text-ok">{{ status }}</p>

                    <form class="space-y-5" @submit.prevent="submit">
                        <div>
                            <label class="label" for="login">{{ t('Email or agent ID') }}</label>
                            <input
                                id="login"
                                v-model="form.login"
                                class="input"
                                autocomplete="username"
                                autofocus
                                required
                                placeholder="you@company.com / SN-A001"
                            />
                            <p v-if="form.errors.login" class="mt-1 text-xs text-brand">{{ form.errors.login }}</p>
                        </div>
                        <div>
                            <label class="label" for="password">{{ t('Password') }}</label>
                            <div class="relative">
                                <input
                                    id="password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    class="input pr-11"
                                    autocomplete="current-password"
                                    required
                                />
                                <button
                                    type="button"
                                    class="absolute inset-y-0 right-0 px-3 text-muted hover:text-ink"
                                    :aria-label="t('Show password')"
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff v-if="showPassword" class="size-4" /><Eye v-else class="size-4" />
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="mt-1 text-xs text-brand">
                                {{ form.errors.password }}
                            </p>
                        </div>
                        <button type="submit" class="btn-primary w-full py-3 text-[15px]" :disabled="form.processing">
                            {{ form.processing ? t('Logging in…') : t('Log in') }}
                        </button>
                    </form>
                </div>

                <div class="mt-6 flex items-center justify-center gap-2 text-sm text-muted">
                    <Languages class="size-4" />
                    <select
                        class="cursor-pointer bg-transparent text-ink outline-none"
                        :value="page.props.locale"
                        :aria-label="t('Language')"
                        @change="pickLanguage"
                    >
                        <option v-for="lang in page.props.languages" :key="lang.code" :value="lang.code">
                            {{ lang.name }} · {{ lang.english }}
                        </option>
                    </select>
                </div>
                <p class="mt-4 text-center text-xs text-muted">© Softnite · crm.softnite.in</p>
            </div>
        </div>
    </div>
</template>
