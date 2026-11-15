<script setup lang="ts">
/** Page numbers under a long table. */
import { Link } from '@inertiajs/vue3';
import type { Paginated } from '@/types';
import { useT } from '@/lib/i18n';

const { t } = useT();

defineProps<{ page: Paginated<unknown> }>();

function label(text: string): string {
    return text.replace('&laquo;', '‹').replace('&raquo;', '›').replace(' Previous', '').replace('Next ', '');
}
</script>

<template>
    <div v-if="page.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-sm">
        <p class="text-muted">{{ page.from }}–{{ page.to }} of {{ page.total }}</p>
        <div class="flex flex-wrap gap-1">
            <template v-for="(link, i) in page.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    class="min-w-9 rounded-full px-3 py-1.5 text-center transition"
                    :class="link.active ? 'bg-brand text-white' : 'text-body hover:bg-brand-soft hover:text-brand'"
                >
                    {{ label(link.label) }}
                </Link>
                <span v-else class="min-w-9 px-3 py-1.5 text-center text-muted/50">{{ label(link.label) }}</span>
            </template>
        </div>
    </div>
</template>
