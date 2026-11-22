<script setup lang="ts">
/** After the password: the 6-digit code from the authenticator app (or a recovery code). */
import { Head, router, useForm } from '@inertiajs/vue3';
import { KeyRound, LogOut } from '@lucide/vue';
import Logo from '@/components/Logo.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();
const form = useForm({ code: '' });
</script>

<template>
    <Head :title="t('2-step verification')" />
    <div class="grid min-h-screen place-items-center px-5 py-10 wash">
        <div class="w-full max-w-sm">
            <div class="mb-6 flex justify-center"><Logo /></div>
            <form class="space-y-5 card p-7 shadow-[var(--shadow-lift)]" @submit.prevent="form.post('/two-factor')">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-brand-soft text-brand"
                        ><KeyRound class="size-5"
                    /></span>
                    <div>
                        <h1 class="text-xl">{{ t('2-step verification') }}</h1>
                        <p class="mt-1 text-sm text-muted">
                            {{
                                t(
                                    'Open your authenticator app and type the 6-digit code. Lost your phone? Type a recovery code.',
                                )
                            }}
                        </p>
                    </div>
                </div>
                <div>
                    <input
                        v-model="form.code"
                        class="input text-center text-2xl tracking-[0.4em] tabular-nums"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        autofocus
                        required
                        maxlength="20"
                        placeholder="••••••"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-brand">{{ form.errors.code }}</p>
                </div>
                <button class="btn-primary w-full" :disabled="form.processing">{{ t('Verify') }}</button>
                <button type="button" class="btn-ghost w-full" @click="router.post('/logout')">
                    <LogOut class="size-4" /> {{ t('Log out') }}
                </button>
            </form>
        </div>
    </div>
</template>
