<script setup lang="ts">
/** Shown when a list is empty: an icon, a sentence, and what to do next (slot). */
import type { Component } from 'vue';

defineProps<{ title: string; text?: string; icon?: Component }>();
</script>

<template>
    <div class="flex flex-col items-center px-6 py-14 text-center">
        <span v-if="icon" class="mb-4 grid size-12 place-items-center rounded-2xl bg-brand-soft text-brand">
            <component :is="icon" class="size-6" />
        </span>
        <p class="font-medium text-ink">{{ title }}</p>
        <p v-if="text" class="mt-1 max-w-sm text-sm text-muted">{{ text }}</p>
        <div class="mt-5"><slot /></div>
    </div>
</template>
