<script setup lang="ts">
/**
 * The logo in every frame. When the Master Admin set a logo for this Admin, that logo is shown to the Admin,
 * its sub-admins, partners and agents; otherwise the Softnite logo. "compact" = small square for tight spaces.
 */
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{ compact?: boolean }>();
const page = usePage();
const brand = computed(() => (page.props.brandLogo as string | null | undefined) ?? null);
const name = computed(() => String(page.props.company ?? 'Softnite'));
</script>

<template>
    <template v-if="brand">
        <img
            :src="brand"
            :alt="name"
            :class="compact ? 'h-8 w-8 rounded-lg object-contain' : 'h-8 w-auto max-w-40 object-contain'"
        />
    </template>
    <template v-else>
        <img v-if="compact" src="/brand/softnite-favicon.png" alt="Softnite" class="h-8 w-8" />
        <img v-else src="/brand/softnite-logo.png" alt="Softnite" class="h-7 w-auto" />
    </template>
</template>
