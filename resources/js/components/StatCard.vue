<script setup lang="ts">
/** A number tile on dashboards: label, big value, small hint. "tone" colours the icon circle. */
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        hint?: string;
        icon?: Component;
        tone?: 'red' | 'green' | 'amber' | 'blue';
    }>(),
    { tone: 'red' },
);

const tones = {
    red: 'bg-brand-soft text-brand',
    green: 'bg-ok-soft text-ok',
    amber: 'bg-warn-soft text-warn',
    blue: 'bg-info-soft text-info',
};
</script>

<template>
    <div class="card p-5">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm text-muted">{{ label }}</p>
            <span v-if="icon" class="grid size-9 place-items-center rounded-xl" :class="tones[tone]">
                <component :is="icon" class="size-[18px]" />
            </span>
        </div>
        <p class="mt-2 text-3xl font-medium tracking-tight text-ink tabular-nums">{{ value }}</p>
        <p v-if="hint" class="mt-1 text-xs text-muted">{{ hint }}</p>
    </div>
</template>
