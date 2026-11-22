<script setup lang="ts">
/** Agent app: one block of leads (title, count, cards). Numbers are masked. */
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { relative, statusLabel, statusPill } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { AgentLead } from '@/types';

defineProps<{ title: string; icon: unknown; leads: AgentLead[]; accent?: boolean }>();
const { t } = useT();
</script>

<template>
    <section v-if="leads.length" class="mt-7">
        <h2 class="mb-3 flex items-center gap-2 text-base" :class="accent && 'text-brand'">
            <component :is="icon" class="size-4" /> {{ title }}
            <span :class="accent ? 'pill-red' : 'pill-grey'">{{ leads.length }}</span>
        </h2>
        <div class="space-y-2.5">
            <Link
                v-for="lead in leads"
                :key="lead.id"
                :href="`/agent/leads/${lead.id}`"
                class="flex items-center gap-3 card p-4 transition active:scale-[0.99]"
                :class="accent && 'border-brand/30'"
            >
                <span
                    class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-base font-medium text-brand"
                >
                    {{ lead.name.charAt(0) }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium text-ink">{{ lead.name }}</p>
                    <p class="truncate text-xs text-muted tabular-nums">
                        {{ lead.phone }} · {{ lead.city ?? lead.state ?? lead.campaign ?? '' }}
                    </p>
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        <span :class="statusPill(lead.status)">{{ t(statusLabel(lead.status)) }}</span>
                        <span v-if="lead.reschedule_at" class="pill-amber">{{ relative(lead.reschedule_at) }}</span>
                        <span v-if="lead.language" class="pill-grey uppercase">{{ lead.language }}</span>
                    </div>
                </div>
                <ChevronRight class="size-5 text-muted" />
            </Link>
        </div>
    </section>
</template>
