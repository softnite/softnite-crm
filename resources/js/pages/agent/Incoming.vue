<script setup lang="ts">
/** Agent app → Incoming: callers given to me, call-backs, and the last results. */
import { Head } from '@inertiajs/vue3';
import { BellRing, CheckCheck, Clock, PhoneIncoming } from '@lucide/vue';
import AgentLeadList from '@/components/AgentLeadList.vue';
import { useT } from '@/lib/i18n';
import type { AgentLead } from '@/types';

defineProps<{ due: AgentLead[]; open: AgentLead[]; later: AgentLead[]; done: AgentLead[] }>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Incoming leads')" />
    <h1 class="text-2xl">{{ t('Incoming leads') }}</h1>
    <p class="text-muted">{{ t('People who called on your number.') }}</p>

    <AgentLeadList :title="t('Call back now')" :icon="BellRing" :leads="due" accent />
    <AgentLeadList :title="t('Result not written yet')" :icon="PhoneIncoming" :leads="open" />
    <AgentLeadList :title="t('Call back later')" :icon="Clock" :leads="later" />
    <AgentLeadList :title="t('Done')" :icon="CheckCheck" :leads="done" />

    <p
        v-if="!due.length && !open.length && !later.length && !done.length"
        class="mt-6 card p-8 text-center text-sm text-muted"
    >
        {{ t('No incoming calls yet.') }}
    </p>
</template>
