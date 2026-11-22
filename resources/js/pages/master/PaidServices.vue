<script setup lang="ts">
/** Master Admin → Paid services: LiveKit and Sarvam keys, the price Admins pay from the wallet, minutes used. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Languages, PlugZap, UsersRound } from '@lucide/vue';
import { computed } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const props = defineProps<{
    settings: {
        url: string;
        api_key: string;
        secret_saved: boolean;
        monthly_minutes: number;
        group_video_ready: boolean;
        price_group_video: number;
        sarvam_ready: boolean;
        price_recording: number;
    };
    used: number;
    usage: { admin: string; minutes: number }[];
}>();
const { t } = useT();

const video = useForm({
    url: props.settings.url,
    api_key: props.settings.api_key,
    api_secret: '',
    monthly_minutes: props.settings.monthly_minutes,
    price_group_video: props.settings.price_group_video,
});
const recording = useForm({ sarvam_api_key: '', price_recording: props.settings.price_recording });
const usedShare = computed(() =>
    props.settings.monthly_minutes ? Math.min(100, Math.round((props.used * 100) / props.settings.monthly_minutes)) : 0,
);

const saveVideo = () =>
    video.put('/master/paid-services/group-video', {
        preserveScroll: true,
        onSuccess: () => video.reset('api_secret'),
    });
const saveRecording = () =>
    recording.put('/master/paid-services/recording', {
        preserveScroll: true,
        onSuccess: () => recording.reset('sarvam_api_key'),
    });
</script>

<template>
    <Head :title="t('Paid services')" />
    <PageHeader
        :title="t('Paid services')"
        :subtitle="t('Your keys at other companies, and what Admins pay for the use from the wallet.')"
    />

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-6">
            <form class="space-y-4 card p-6" @submit.prevent="saveVideo">
                <div class="flex items-center gap-2">
                    <UsersRound class="size-5 text-brand" />
                    <h2 class="flex-1 text-lg">{{ t('Group video call') }} (LiveKit)</h2>
                    <span :class="settings.group_video_ready ? 'pill-green' : 'pill-grey'">
                        {{ settings.group_video_ready ? t('Set up') : t('Not set up') }}
                    </span>
                </div>
                <Field :label="t('LiveKit address')" :error="video.errors.url">
                    <input v-model="video.url" class="input" placeholder="wss://your-project.livekit.cloud" />
                </Field>
                <Field label="API key" :error="video.errors.api_key">
                    <input v-model="video.api_key" class="input" autocomplete="off" />
                </Field>
                <Field
                    :label="settings.secret_saved ? t('API secret (saved — paste only to change)') : t('API secret')"
                    :error="video.errors.api_secret"
                >
                    <input v-model="video.api_secret" type="password" class="input" autocomplete="off" />
                </Field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field
                        :label="t('Price (₹ per person and minute)')"
                        :hint="t('LiveKit counts every person too. 5 people × 10 min = 50 minutes.')"
                        :error="video.errors.price_group_video"
                    >
                        <input
                            v-model.number="video.price_group_video"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input"
                            required
                        />
                    </Field>
                    <Field
                        :label="t('Minutes a month, all people together')"
                        :hint="t('Free plan: 5000. No new call starts when they are used up. 0 = no limit.')"
                        :error="video.errors.monthly_minutes"
                    >
                        <input v-model.number="video.monthly_minutes" type="number" min="0" class="input" required />
                    </Field>
                </div>
                <div class="flex gap-2">
                    <button class="btn-primary flex-1" :disabled="video.processing">{{ t('Save') }}</button>
                    <button
                        type="button"
                        class="btn-light"
                        :disabled="!settings.group_video_ready"
                        @click="router.post('/master/paid-services/test-livekit', {}, { preserveScroll: true })"
                    >
                        <PlugZap class="size-4" /> {{ t('Test') }}
                    </button>
                </div>
            </form>

            <form class="space-y-4 card p-6" @submit.prevent="saveRecording">
                <div class="flex items-center gap-2">
                    <Languages class="size-5 text-brand" />
                    <h2 class="flex-1 text-lg">{{ t('Recording in another language') }} (Sarvam)</h2>
                    <span :class="settings.sarvam_ready ? 'pill-green' : 'pill-grey'">
                        {{ settings.sarvam_ready ? t('Set up') : t('Not set up') }}
                    </span>
                </div>
                <Field
                    :label="settings.sarvam_ready ? t('API key (saved — paste only to change)') : 'API key'"
                    :error="recording.errors.sarvam_api_key"
                >
                    <input v-model="recording.sarvam_api_key" type="password" class="input" autocomplete="off" />
                </Field>
                <Field
                    :label="t('Price (₹ per minute of the recording)')"
                    :hint="t('Once for each language of a call; hearing it again is free.')"
                    :error="recording.errors.price_recording"
                >
                    <input
                        v-model.number="recording.price_recording"
                        type="number"
                        min="0"
                        step="0.01"
                        class="input"
                        required
                    />
                </Field>
                <button class="btn-primary w-full" :disabled="recording.processing">{{ t('Save') }}</button>
            </form>
        </div>

        <div class="space-y-6">
            <div class="card p-6">
                <h2 class="text-lg">{{ t('How to connect') }}</h2>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm">
                    <li>{{ t('LiveKit: make a free account and a project on cloud.livekit.io.') }}</li>
                    <li>
                        {{ t('Project → Settings → Keys: make a key. Copy the address, the API key and the secret.') }}
                    </li>
                    <li>{{ t('Sarvam: make an account on dashboard.sarvam.ai (₹100 free) and copy the API key.') }}</li>
                    <li>{{ t('Save them here. One Admin can have its own price: Admins → Wallet.') }}</li>
                </ol>
            </div>
            <div class="card p-6">
                <h2 class="text-lg">{{ t('Group video used this month') }}</h2>
                <p class="mt-1 text-2xl font-medium text-ink tabular-nums">
                    {{ number(used) }}
                    <span v-if="settings.monthly_minutes" class="text-sm text-muted">
                        / {{ number(settings.monthly_minutes) }} {{ t('minutes') }}
                    </span>
                </p>
                <div v-if="settings.monthly_minutes" class="mt-2 h-2 overflow-hidden rounded-full bg-gray-100">
                    <div
                        class="h-full"
                        :class="usedShare >= 80 ? 'bg-brand' : 'bg-ok'"
                        :style="{ width: `${usedShare}%` }"
                    />
                </div>
                <dl class="mt-4 divide-y text-sm">
                    <div v-for="row in usage" :key="row.admin" class="flex justify-between py-2">
                        <dt>{{ row.admin }}</dt>
                        <dd class="tabular-nums">{{ number(row.minutes) }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</template>
