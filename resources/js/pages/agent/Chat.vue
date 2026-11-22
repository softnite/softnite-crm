<script setup lang="ts">
/** Agent app: chat with the Admin / supervisors. */
import { Head } from '@inertiajs/vue3';
import ChatBox from '@/components/ChatBox.vue';
import type { ChatContact } from '@/components/ChatBox.vue';
import { useT } from '@/lib/i18n';

defineProps<{ contacts: ChatContact[]; openWith: number | null }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Chat')" />
    <h1 class="mb-3 text-xl">{{ t('Chat with supervisor') }}</h1>
    <ChatBox
        base="/agent/chat"
        :contacts="contacts"
        :open-with="openWith ?? (contacts.length === 1 ? contacts[0].id : null)"
    />
</template>
