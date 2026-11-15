<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import PasswordForm from '@/components/PasswordForm.vue';
import { useT } from '@/lib/i18n';

const { t } = useT();
</script>

<template>
    <Head :title="t('My account')" />
    <PageHeader :title="t('My account')" />
    <PasswordForm />
</template>
