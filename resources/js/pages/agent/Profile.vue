<script setup lang="ts">
/** Agent app → Profile: my details (read only), my photo, and the link to change my password. */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Camera, ChevronRight, KeyRound } from '@lucide/vue';
import { computed } from 'vue';
import PushSwitch from '@/components/PushSwitch.vue';
import { number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const props = defineProps<{
    profile: {
        name: string;
        agent_code: string | null;
        mobile: string | null;
        email: string | null;
        service: string | null;
        grade: string | null;
        price: number | null;
        partner: string | null;
    };
}>();
const { t } = useT();
const photo = computed(() => usePage().props.auth.user?.photo ?? null);
const form = useForm({ photo: null as File | null });

const rows = computed(() => [
    [t('Agent ID'), props.profile.agent_code],
    [t('Service'), props.profile.service],
    [t('Grade'), props.profile.grade],
    [t('Price'), props.profile.price === null ? null : `₹${number(props.profile.price)}`],
    [t('Partner'), props.profile.partner],
    [t('Mobile number'), props.profile.mobile],
    [t('Email'), props.profile.email],
]);

function upload(event: Event) {
    form.photo = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (form.photo) {
        form.post('/agent/profile/photo', { forceFormData: true, onFinish: () => form.reset() });
    }
}
</script>

<template>
    <Head :title="t('Profile')" />
    <h1 class="mb-4 text-2xl">{{ t('Profile') }}</h1>

    <div class="card p-6 text-center">
        <img v-if="photo" :src="photo" :alt="profile.name" class="mx-auto size-24 rounded-full object-cover" />
        <span v-else class="mx-auto grid size-24 place-items-center rounded-full bg-brand text-3xl text-white">
            {{ profile.name.charAt(0) }}
        </span>
        <p class="mt-3 text-xl text-ink">{{ profile.name }}</p>
        <label class="mt-3 btn-light cursor-pointer btn-sm">
            <Camera class="size-4" /> {{ t('Change photo') }}
            <input type="file" accept="image/*" class="hidden" @change="upload" />
        </label>
        <p v-if="form.errors.photo" class="mt-2 text-xs text-brand">{{ form.errors.photo }}</p>
    </div>

    <dl class="mt-4 divide-y card">
        <div v-for="[label, value] in rows" :key="String(label)" class="flex justify-between gap-4 px-4 py-3 text-sm">
            <dt class="text-muted">{{ label }}</dt>
            <dd class="text-right text-ink">{{ value ?? '—' }}</dd>
        </div>
    </dl>

    <PushSwitch class="mt-4" />

    <Link href="/account" class="mt-4 flex items-center gap-3 card px-4 py-3">
        <KeyRound class="size-5 text-brand" />
        <span class="flex-1 text-ink">{{ t('Change password') }}</span>
        <ChevronRight class="size-4 text-muted" />
    </Link>
</template>
