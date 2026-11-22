<script setup lang="ts">
/** Agent: notices from the Admin. Opening this screen marks them read. */
import { Head } from '@inertiajs/vue3';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';

defineProps<{
    notices: {
        id: number;
        title: string;
        body: string;
        important: boolean;
        by: string | null;
        at: string;
        new: boolean;
    }[];
}>();
const { t } = useT();
</script>

<template>
    <Head :title="t('Notices')" />
    <h1 class="mb-4 text-2xl">{{ t('Notices') }}</h1>
    <div class="space-y-3">
        <div
            v-for="n in notices"
            :key="n.id"
            class="card p-4"
            :class="n.important && 'border-brand/40 bg-brand-soft/40'"
        >
            <p class="font-medium text-ink">
                <span v-if="n.new" class="mr-1 pill-blue">{{ t('New') }}</span
                ><span v-if="n.important" class="mr-1 pill-red">{{ t('Important') }}</span
                >{{ n.title }}
            </p>
            <p class="mt-2 text-sm whitespace-pre-line text-body">{{ n.body }}</p>
            <p class="mt-2 text-xs text-muted">{{ n.by }} · {{ dateTime(n.at) }}</p>
        </div>
        <p v-if="!notices.length" class="card p-10 text-center text-sm text-muted">{{ t('No notices yet.') }}</p>
    </div>
</template>
