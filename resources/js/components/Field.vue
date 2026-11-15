<script setup lang="ts">
/** A form row: label on top, the input (slot), and the error message under it. */
defineProps<{ label: string; error?: string; hint?: string }>();
</script>

<template>
    <div>
        <label class="label">{{ label }}</label>
        <slot />
        <p v-if="error" class="mt-1 text-xs text-brand">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-xs text-muted">{{ hint }}</p>
    </div>
</template>
