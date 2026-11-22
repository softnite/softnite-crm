<script setup lang="ts">
/** Agent home: banners, today's numbers, call-backs due now, new leads, leads to try again and later call-backs. */
import { Head, router } from '@inertiajs/vue3';
import { BellRing, Clock, RotateCcw, Sparkles } from '@lucide/vue';
import { computed } from 'vue';
import AgentLeadList from '@/components/AgentLeadList.vue';
import { useT } from '@/lib/i18n';
import { duration } from '@/lib/format';
import type { AgentLead } from '@/types';

defineProps<{
    due: AgentLead[];
    fresh: AgentLead[];
    again: AgentLead[];
    later: AgentLead[];
    campaigns: { id: number; name: string }[];
    campaignId: number | null;
    adverts: { id: number; title: string; kind: string; url: string }[];
    today: { calls: number; talk_seconds: number; done: number };
}>();

const { t } = useT();
const hour = new Date().getHours();
const greeting = computed(() => (hour < 12 ? t('Good morning') : hour < 17 ? t('Good afternoon') : t('Good evening')));

function choose(event: Event) {
    const campaign = (event.target as HTMLSelectElement).value;
    router.get('/agent', campaign ? { campaign } : {}, { preserveState: true });
}
</script>

<template>
    <Head :title="t('My leads')" />

    <div v-if="adverts.length" class="-mx-4 mb-5 flex snap-x gap-3 overflow-x-auto px-4">
        <template v-for="advert in adverts" :key="advert.id">
            <video
                v-if="advert.kind === 'video'"
                :src="advert.url"
                controls
                muted
                playsinline
                preload="metadata"
                class="h-40 w-full shrink-0 snap-center rounded-2xl bg-black object-contain"
            />
            <img
                v-else
                :src="advert.url"
                :alt="advert.title"
                class="h-40 w-full shrink-0 snap-center rounded-2xl object-cover"
            />
        </template>
    </div>

    <h1 class="text-2xl">{{ greeting }} 👋</h1>
    <p class="text-muted">{{ t('Here is your work for today.') }}</p>

    <div class="mt-5 grid grid-cols-3 gap-3">
        <div class="card p-3 text-center">
            <p class="text-2xl font-medium text-ink tabular-nums">{{ today.calls }}</p>
            <p class="text-[11px] text-muted">{{ t('Calls today') }}</p>
        </div>
        <div class="card p-3 text-center">
            <p class="py-1 text-lg font-medium whitespace-nowrap text-ink tabular-nums">
                {{ duration(today.talk_seconds) }}
            </p>
            <p class="text-[11px] text-muted">{{ t('Talk time') }}</p>
        </div>
        <div class="card p-3 text-center">
            <p class="text-2xl font-medium text-ok tabular-nums">{{ today.done }}</p>
            <p class="text-[11px] text-muted">{{ t('Leads done') }}</p>
        </div>
    </div>

    <select v-if="campaigns.length > 1" class="mt-5 input" :value="campaignId ?? ''" @change="choose">
        <option value="">{{ t('All campaigns') }}</option>
        <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
    </select>

    <AgentLeadList :title="t('Call back now')" :icon="BellRing" :leads="due" accent />
    <AgentLeadList :title="t('New leads')" :icon="Sparkles" :leads="fresh" />
    <AgentLeadList :title="t('Try again')" :icon="RotateCcw" :leads="again" />
    <AgentLeadList :title="t('Call back later')" :icon="Clock" :leads="later" />

    <div v-if="!due.length && !fresh.length && !again.length && !later.length" class="mt-8 card p-8 text-center">
        <Sparkles class="mx-auto size-8 text-brand" />
        <p class="mt-3 font-medium text-ink">{{ t('No leads right now') }}</p>
        <p class="mt-1 text-sm text-muted">{{ t('Stay Available — incoming calls will pop up here.') }}</p>
    </div>
</template>
