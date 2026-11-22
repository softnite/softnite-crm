<script setup lang="ts">
/** Admin → WhatsApp: the Admin's own Meta account, which notifications go out, a test, and what was sent. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { MessageCircle, PlugZap, Send } from '@lucide/vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Message = {
    id: number;
    to: string | null;
    phone: string;
    text: string;
    status: 'sent' | 'failed';
    error: string | null;
    at: string;
};
const props = defineProps<{
    settings: {
        enabled: boolean;
        phone_number_id: string;
        waba_id: string;
        template: string;
        language: string;
        kinds: string[];
        token_saved: boolean;
    };
    kinds: Record<string, string>;
    messages: Paginated<Message>;
}>();
const { t } = useT();

const { token_saved: _saved, ...saved } = props.settings;
const form = useForm({ ...saved, token: '' });
const test = useForm({ phone: '' });
/** Text to copy into WhatsApp Manager when making the template. */
const exampleTemplate = 'Hello {{1}}, {{2}} Please open your app to see the details.';

function save() {
    form.put('/admin/whatsapp', { preserveScroll: true, onSuccess: () => form.reset('token') });
}
</script>

<template>
    <Head title="WhatsApp" />
    <PageHeader
        title="WhatsApp"
        :subtitle="t('Notifications from your own WhatsApp number. Meta bills you directly.')"
    />

    <div class="grid gap-6 lg:grid-cols-2">
        <form class="space-y-4 card p-6" @submit.prevent="save">
            <label class="flex items-center gap-3">
                <input v-model="form.enabled" type="checkbox" class="size-5 accent-brand" />
                <span class="font-medium text-ink">{{ t('Send notifications on WhatsApp') }}</span>
            </label>
            <Field :label="t('Phone number ID')" :error="form.errors.phone_number_id">
                <input v-model="form.phone_number_id" class="input" inputmode="numeric" autocomplete="off" />
            </Field>
            <Field :label="t('WhatsApp Business account ID')" :error="form.errors.waba_id">
                <input v-model="form.waba_id" class="input" inputmode="numeric" autocomplete="off" />
            </Field>
            <Field
                :label="settings.token_saved ? t('Access token (saved — paste only to change)') : t('Access token')"
                :error="form.errors.token"
            >
                <input v-model="form.token" type="password" class="input" autocomplete="off" />
            </Field>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field :label="t('Template name')" :error="form.errors.template">
                    <input v-model="form.template" class="input" placeholder="crm_alert" />
                </Field>
                <Field :label="t('Template language code')" :error="form.errors.language">
                    <input v-model="form.language" class="input" placeholder="en" />
                </Field>
            </div>
            <fieldset>
                <legend class="mb-2 text-sm text-ink">{{ t('What is sent') }}</legend>
                <label v-for="(label, kind) in kinds" :key="kind" class="flex items-center gap-2 py-1 text-sm">
                    <input v-model="form.kinds" type="checkbox" :value="kind" class="size-4 accent-brand" />
                    {{ t(label) }}
                </label>
            </fieldset>
            <button class="btn-primary w-full" :disabled="form.processing">{{ t('Save settings') }}</button>
        </form>

        <div class="space-y-6">
            <div class="space-y-3 card p-6">
                <h2 class="text-lg">{{ t('How to connect') }}</h2>
                <ol class="list-decimal space-y-2 pl-5 text-sm">
                    <li>{{ t('Open WhatsApp Manager in your Meta Business account and choose your number.') }}</li>
                    <li>{{ t('Copy the phone number ID and the WhatsApp Business account ID.') }}</li>
                    <li>
                        {{
                            t(
                                'Business settings → System users: make a permanent token with the two WhatsApp permissions.',
                            )
                        }}
                        <code class="text-xs">whatsapp_business_messaging, whatsapp_business_management</code>
                    </li>
                    <li>
                        {{ t('Make a template of the category Utility with this text, and wait for the approval:') }}
                        <code class="mt-1 block rounded-xl bg-gray-50 p-3 text-xs">{{ exampleTemplate }}</code>
                    </li>
                    <li>{{ t('Save here, press Check, then send a test message.') }}</li>
                </ol>
            </div>
            <div class="space-y-3 card p-6">
                <button
                    class="btn-light w-full"
                    @click="router.post('/admin/whatsapp/check', {}, { preserveScroll: true })"
                >
                    <PlugZap class="size-4" /> {{ t('Check the connection') }}
                </button>
                <form
                    class="flex items-end gap-2"
                    @submit.prevent="test.post('/admin/whatsapp/test', { preserveScroll: true })"
                >
                    <Field :label="t('Test message to')" :error="test.errors.phone" class="flex-1">
                        <input v-model="test.phone" class="input" inputmode="numeric" maxlength="10" required />
                    </Field>
                    <button class="btn-primary" :disabled="test.processing">
                        <Send class="size-4" /> {{ t('Send') }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="mt-6 overflow-hidden card">
        <h2 class="flex items-center gap-2 border-b px-5 py-4 text-lg">
            <MessageCircle class="size-5 text-brand" /> {{ t('Sent messages') }}
        </h2>
        <ul class="divide-y">
            <li v-for="message in messages.data" :key="message.id" class="flex flex-wrap items-start gap-3 px-5 py-3">
                <div class="min-w-48 flex-1">
                    <p class="text-sm text-ink">{{ message.text }}</p>
                    <p class="text-xs text-muted">
                        {{ message.to }} · {{ message.phone }} · {{ dateTime(message.at) }}
                    </p>
                    <p v-if="message.error" class="text-xs text-brand">{{ message.error }}</p>
                </div>
                <span :class="message.status === 'sent' ? 'pill-green' : 'pill-red'">
                    {{ message.status === 'sent' ? t('Sent') : t('Failed') }}
                </span>
            </li>
        </ul>
        <p v-if="!messages.data.length" class="py-8 text-center text-sm text-muted">{{ t('Nothing here.') }}</p>
        <Pagination :page="messages" />
    </div>
</template>
