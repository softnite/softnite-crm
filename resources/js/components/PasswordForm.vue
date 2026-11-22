<script setup lang="ts">
/** Change my own password (used on the account page of every role). */
import { useForm, usePage } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import Field from '@/components/Field.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();
const page = usePage();
const form = useForm({ current_password: '', password: '', password_confirmation: '' });

function save() {
    form.put('/account', { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <div class="max-w-lg card p-6">
        <div class="mb-5 flex items-center gap-3">
            <span class="grid size-11 place-items-center rounded-2xl bg-brand-soft text-brand"
                ><KeyRound class="size-5"
            /></span>
            <div>
                <h2 class="text-lg">{{ page.props.auth.user?.name }}</h2>
                <p class="text-sm text-muted">{{ page.props.auth.user?.email ?? page.props.auth.user?.agent_code }}</p>
            </div>
        </div>
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Current password')" :error="form.errors.current_password">
                <input
                    v-model="form.current_password"
                    type="password"
                    class="input"
                    autocomplete="current-password"
                    required
                />
            </Field>
            <Field :label="t('New password')" :hint="t('At least 8 characters')" :error="form.errors.password">
                <input
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    minlength="8"
                    required
                />
            </Field>
            <Field :label="t('Type the new password again')">
                <input
                    v-model="form.password_confirmation"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    required
                />
            </Field>
            <button class="btn-primary w-full" :disabled="form.processing">{{ t('Change password') }}</button>
        </form>
    </div>
</template>
