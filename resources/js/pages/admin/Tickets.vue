<script setup lang="ts">
/** All partners' service requests. */
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import TicketList from '@/components/TicketList.vue';
import { useT } from '@/lib/i18n';
import type { Paginated, TicketRow } from '@/types';

defineProps<{ tickets: Paginated<TicketRow>; categories: Record<string, string>; filters: { status?: string } }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Tickets')" />
    <PageHeader :title="t('Tickets')" :subtitle="t('Service requests from your partners.')" />
    <TicketList :tickets="tickets" :categories="categories" base="/admin" :status="filters.status" show-partner />
</template>
