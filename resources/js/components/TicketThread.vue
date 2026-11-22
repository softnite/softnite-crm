<script setup lang="ts">
/** One ticket's conversation + reply box. The call center can also change the status. */
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Send } from '@lucide/vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { TicketDetail } from '@/types';

const props = defineProps<{
    ticket: TicketDetail;
    categories: Record<string, string>;
    base: string;
    canChangeStatus: boolean;
}>();
const { t } = useT();
const page = usePage();
const form = useForm({ body: '', status: props.ticket.status });

function send() {
    form.post(`${props.base}/tickets/${props.ticket.id}/reply`, {
        preserveScroll: true,
        onSuccess: () => form.reset('body'),
    });
}
</script>

<template>
    <Link :href="`${base}/tickets`" class="mb-3 inline-flex items-center gap-1 text-sm text-muted hover:text-brand"
        ><ArrowLeft class="size-4" /> {{ t('Tickets') }}</Link
    >
    <div class="mb-6">
        <h1 class="text-2xl">#{{ ticket.id }} · {{ ticket.subject }}</h1>
        <p class="mt-1 text-sm text-muted">
            <span v-if="ticket.partner">{{ ticket.partner.name }} · </span
            >{{ t(categories[ticket.category] ?? ticket.category)
            }}<span v-if="ticket.campaign"> · {{ ticket.campaign.name }}</span>
        </p>
    </div>

    <div class="max-w-3xl space-y-3">
        <div
            v-for="r in ticket.replies"
            :key="r.id"
            class="flex"
            :class="r.user?.id === page.props.auth.user?.id ? 'justify-end' : ''"
        >
            <div
                class="max-w-[85%] rounded-2xl px-4 py-3"
                :class="r.user?.id === page.props.auth.user?.id ? 'bg-brand text-white' : 'card'"
            >
                <p class="text-xs" :class="r.user?.id === page.props.auth.user?.id ? 'text-white/80' : 'text-muted'">
                    {{ r.user?.name ?? t('System') }} · {{ dateTime(r.created_at) }}
                </p>
                <p class="mt-1 whitespace-pre-line">{{ r.body }}</p>
            </div>
        </div>

        <form class="mt-6 space-y-3 card p-4" @submit.prevent="send">
            <textarea v-model="form.body" class="input" rows="3" :placeholder="t('Write a reply…')" required />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <select v-if="canChangeStatus" v-model="form.status" class="input w-auto py-2">
                    <option value="open">{{ t('Open') }}</option>
                    <option value="in_progress">{{ t('In progress') }}</option>
                    <option value="closed">{{ t('Closed') }}</option>
                </select>
                <span v-else />
                <button class="btn-primary" :disabled="form.processing"><Send class="size-4" /> {{ t('Send') }}</button>
            </div>
        </form>
    </div>
</template>
