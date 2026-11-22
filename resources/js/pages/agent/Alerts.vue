<script setup lang="ts">
/** Agent app → Notifications. */
import { Head } from '@inertiajs/vue3';
import AlertList from '@/components/AlertList.vue';
import PushSwitch from '@/components/PushSwitch.vue';
import type { AlertRow } from '@/components/AlertList.vue';
import { useT } from '@/lib/i18n';

defineProps<{ alerts: AlertRow[] }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Notifications')" />
    <h1 class="mb-4 text-2xl">{{ t('Notifications') }}</h1>
    <PushSwitch />
    <AlertList :alerts="alerts" />
</template>
