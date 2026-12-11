<script setup lang="ts">
/**
 * My account → Security:
 *   2-step verification: switch on (password → scan QR → type one code → keep the 8 recovery codes) or off (password)
 *   Trusted computers: how many computers skip login for 30 days; remove them all
 */
import { router, useForm, usePage } from '@inertiajs/vue3';
import { MonitorCheck, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/Field.vue';
import { useT } from '@/lib/i18n';

defineProps<{ twoFactor: boolean; trustedComputers: number }>();
const { t } = useT();
const page = usePage();
const flash = computed(
    () =>
        page.props.flash as { twoFactorSetup?: { qr: string; secret: string } | null; recoveryCodes?: string[] | null },
);
const setup = useForm({ current_password: '' });
const confirm = useForm({ code: '' });
const disable = useForm({ current_password: '' });
</script>

<template>
    <div class="mt-5 max-w-xl space-y-4 card p-6">
        <div class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"
                ><ShieldCheck class="size-5"
            /></span>
            <div>
                <h2 class="text-lg">{{ t('2-step verification') }}</h2>
                <p class="text-sm text-muted">
                    {{
                        t(
                            'After the password, a code from your phone is asked. Even if someone knows your password, they cannot log in.',
                        )
                    }}
                </p>
            </div>
        </div>

        <!-- Just switched on: recovery codes, shown once -->
        <div v-if="flash.recoveryCodes?.length" class="rounded-2xl border border-warn/40 bg-warn-soft p-4">
            <p class="text-sm font-medium text-ink">
                {{ t('Keep these recovery codes safe. Each works once if you lose your phone.') }}
            </p>
            <div class="mt-2 grid grid-cols-2 gap-1 font-mono text-sm">
                <span v-for="c in flash.recoveryCodes" :key="c">{{ c }}</span>
            </div>
        </div>

        <template v-if="twoFactor">
            <p>
                <span class="pill-green">{{ t('On') }}</span>
            </p>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="
                    disable.delete('/account/two-factor', { preserveScroll: true, onSuccess: () => disable.reset() })
                "
            >
                <Field class="flex-1" :label="t('Password, to switch off')" :error="disable.errors.current_password"
                    ><input
                        v-model="disable.current_password"
                        type="password"
                        class="input"
                        required
                        autocomplete="current-password"
                /></Field>
                <button class="btn-light" :disabled="disable.processing">{{ t('Switch off') }}</button>
            </form>
        </template>

        <template v-else-if="flash.twoFactorSetup">
            <ol class="list-decimal space-y-1 pl-5 text-sm text-body">
                <li>{{ t('Install Google Authenticator or Microsoft Authenticator on your phone.') }}</li>
                <li>{{ t('Scan this QR code in the app (or type the key).') }}</li>
                <li>{{ t('Type the 6-digit code the app shows.') }}</li>
            </ol>
            <div class="flex flex-wrap items-center gap-4">
                <div class="rounded-2xl border bg-white p-2" v-html="flash.twoFactorSetup.qr" />
                <code class="rounded-lg bg-gray-50 px-2 py-1 text-xs break-all">{{ flash.twoFactorSetup.secret }}</code>
            </div>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="confirm.post('/account/two-factor/confirm', { preserveScroll: true })"
            >
                <Field class="flex-1" :label="t('Code from the app')" :error="confirm.errors.code"
                    ><input
                        v-model="confirm.code"
                        class="input tracking-widest"
                        inputmode="numeric"
                        maxlength="6"
                        required
                        autocomplete="one-time-code"
                /></Field>
                <button class="btn-primary" :disabled="confirm.processing">{{ t('Switch on') }}</button>
            </form>
        </template>

        <!-- switching on asks for the password too: an open screen alone cannot tie the login to another phone -->
        <form
            v-else
            class="flex flex-wrap items-end gap-2"
            @submit.prevent="
                setup.post('/account/two-factor', { preserveScroll: true, onSuccess: () => setup.reset() })
            "
        >
            <Field class="flex-1" :label="t('Current password')" :error="setup.errors.current_password"
                ><input
                    v-model="setup.current_password"
                    type="password"
                    class="input"
                    required
                    autocomplete="current-password"
            /></Field>
            <button class="btn-primary" :disabled="setup.processing">{{ t('Set up 2-step verification') }}</button>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
            <p class="flex items-center gap-2 text-sm text-body">
                <MonitorCheck class="size-4 text-brand" />
                {{ t(':count trusted computers (no login for 30 days)', { count: trustedComputers }) }}
            </p>
            <button
                v-if="trustedComputers"
                class="btn-light btn-sm"
                @click="router.post('/account/trusted-computers/forget', {}, { preserveScroll: true })"
            >
                {{ t('Remove all') }}
            </button>
        </div>
    </div>
</template>
