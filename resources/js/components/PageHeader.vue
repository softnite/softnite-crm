<script setup lang="ts">
/** Title of a screen, a short line under it, and buttons on the right. */
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl tracking-tight md:text-[28px]">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-muted">{{ subtitle }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
