<script setup lang="ts">
/** The Softnite logo. "compact" shows only the round mark (for small spaces). */
defineProps<{ compact?: boolean }>();
</script>

<template>
    <img
        v-if="compact"
        src="/brand/softnite-favicon.png"
        alt="Softnite"
        class="h-8 w-8"
    />
    <img v-else src="/brand/softnite-logo.png" alt="Softnite" class="h-7 w-auto" />
</template>
