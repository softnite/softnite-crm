<script setup lang="ts">
/** Admin / sub-admin chat with agents and other managers. */
import { Head } from '@inertiajs/vue3';
import ChatBox from '@/components/ChatBox.vue';
import type { ChatContact } from '@/components/ChatBox.vue';
import GroupCallPicker from '@/components/GroupCallPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

defineProps<{ contacts: ChatContact[]; openWith: number | null }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Chat')" />
    <PageHeader :title="t('Chat')" :subtitle="t('Messages with your agents and team.')">
        <GroupCallPicker :contacts="contacts" />
    </PageHeader>
    <ChatBox base="/admin/chat" :contacts="contacts" :open-with="openWith" />
</template>
