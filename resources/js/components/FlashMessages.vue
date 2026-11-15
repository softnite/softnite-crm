<script setup lang="ts">
/** Green / red message after saving ("Saved.", "3 leads transferred."). Hides itself after a few seconds. */
import { usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert, X } from '@lucide/vue';
import { ref, watch } from 'vue';

const page = usePage();
const message = ref<{ type: 'success' | 'error'; text: string } | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => page.props.flash,
    (flash) => {
        const text = flash?.error ?? flash?.success;
        if (!text) {
            return;
        }
        message.value = { type: flash?.error ? 'error' : 'success', text };
        clearTimeout(timer);
        timer = setTimeout(() => (message.value = null), 5000);
    },
    { immediate: true, deep: true },
);
</script>

<template>
    <Transition
        enter-from-class="translate-y-3 opacity-0"
        leave-to-class="translate-y-3 opacity-0"
        enter-active-class="transition duration-200"
        leave-active-class="transition duration-200"
    >
        <div
            v-if="message"
            class="fixed inset-x-4 bottom-24 z-50 mx-auto flex max-w-md items-start gap-3 rounded-2xl border bg-white p-4 shadow-[var(--shadow-lift)] md:bottom-6"
            :class="message.type === 'error' ? 'border-brand/30' : 'border-ok/30'"
            role="status"
        >
            <CircleAlert v-if="message.type === 'error'" class="mt-0.5 size-5 shrink-0 text-brand" />
            <CircleCheck v-else class="mt-0.5 size-5 shrink-0 text-ok" />
            <p class="flex-1 text-sm text-ink">{{ message.text }}</p>
            <button class="text-muted hover:text-ink" aria-label="Close" @click="message = null">
                <X class="size-4" />
            </button>
        </div>
    </Transition>
</template>
