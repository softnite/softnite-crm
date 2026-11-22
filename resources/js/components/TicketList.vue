<script setup lang="ts">
/** List of tickets (service requests). Used by both the admin and the partner screens. */
import { Link, router } from '@inertiajs/vue3';
import { LifeBuoy, MessageSquare } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import { relative } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated, TicketRow } from '@/types';

const props = defineProps<{
    tickets: Paginated<TicketRow>;
    categories: Record<string, string>;
    base: string;
    status?: string;
    showPartner?: boolean;
}>();
const { t } = useT();

const statusPill: Record<string, string> = { open: 'pill-red', in_progress: 'pill-amber', closed: 'pill-green' };
const statusLabel: Record<string, string> = { open: 'Open', in_progress: 'In progress', closed: 'Closed' };

function filter(status: string) {
    router.get(`${props.base}/tickets`, status ? { status } : {}, { preserveState: true });
}
</script>

<template>
    <div class="mb-4 flex flex-wrap gap-2">
        <button
            v-for="s in ['', 'open', 'in_progress', 'closed']"
            :key="s"
            class="rounded-full border px-3.5 py-1.5 text-sm"
            :class="(status ?? '') === s ? 'border-brand bg-brand text-white' : 'bg-white hover:border-brand/40'"
            @click="filter(s)"
        >
            {{ s ? t(statusLabel[s]) : t('All') }}
        </button>
    </div>
    <div class="overflow-hidden card">
        <EmptyState v-if="!tickets.data.length" :title="t('No tickets')" :icon="LifeBuoy" />
        <ul v-else class="divide-y">
            <li v-for="tk in tickets.data" :key="tk.id">
                <Link
                    :href="`${base}/tickets/${tk.id}`"
                    class="flex items-center gap-4 px-5 py-4 transition hover:bg-brand-soft/30"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-ink">#{{ tk.id }} · {{ tk.subject }}</p>
                        <p class="mt-0.5 text-xs text-muted">
                            <span v-if="showPartner && tk.partner">{{ tk.partner.name }} · </span
                            >{{ t(categories[tk.category] ?? tk.category)
                            }}<span v-if="tk.campaign"> · {{ tk.campaign.name }}</span> · {{ relative(tk.updated_at) }}
                        </p>
                    </div>
                    <span v-if="tk.priority === 'high'" class="pill-red">{{ t('High') }}</span>
                    <span class="flex items-center gap-1 text-xs text-muted"
                        ><MessageSquare class="size-4" />{{ tk.replies_count }}</span
                    >
                    <span :class="statusPill[tk.status]">{{ t(statusLabel[tk.status]) }}</span>
                </Link>
            </li>
        </ul>
        <Pagination :page="tickets" />
    </div>
</template>
