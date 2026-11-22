<script setup lang="ts">
/** Partner portal → Notifications. */
import { Head } from '@inertiajs/vue3';
import AlertList from '@/components/AlertList.vue';
import PushSwitch from '@/components/PushSwitch.vue';
import type { AlertRow } from '@/components/AlertList.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

defineProps<{ alerts: AlertRow[] }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Notifications')" />
    <PageHeader
        :title="t('Notifications')"
        :subtitle="t('Leave requests, idle agents, missed calls and missed call-backs.')"
    />
    <PushSwitch />
    <AlertList :alerts="alerts" />
</template>
