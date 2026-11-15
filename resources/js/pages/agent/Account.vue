<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PasswordForm from '@/components/PasswordForm.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();
</script>

<template>
    <Head :title="t('My account')" />
    <h1 class="mb-4 text-2xl">{{ t('My account') }}</h1>
    <PasswordForm />
</template>
