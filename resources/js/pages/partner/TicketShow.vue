<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TicketThread from '@/components/TicketThread.vue';
import type { TicketDetail } from '@/types';

defineProps<{ ticket: TicketDetail; categories: Record<string, string> }>();
</script>

<template>
    <Head :title="`#${ticket.id}`" />
    <TicketThread :ticket="ticket" :categories="categories" base="/partner" :can-change-status="false" />
</template>
