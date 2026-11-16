<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import PasswordForm from '@/components/PasswordForm.vue';
import SecuritySettings from '@/components/SecuritySettings.vue';
import { useT } from '@/lib/i18n';

defineProps<{ twoFactor: boolean; trustedComputers: number }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('My account')" />
    <PageHeader :title="t('My account')" />
    <PasswordForm />
    <SecuritySettings :two-factor="twoFactor" :trusted-computers="trustedComputers" />
</template>
