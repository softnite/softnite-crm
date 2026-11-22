<script setup lang="ts">
/** A pop-up box. On phones it slides up from the bottom; on computers it sits in the middle. */
import { X } from '@lucide/vue';
import { onBeforeUnmount, watch } from 'vue';

const props = withDefaults(defineProps<{ open: boolean; title: string; wide?: boolean }>(), { wide: false });
const emit = defineEmits<{ close: [] }>();

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        emit('close');
    }
}

watch(
    () => props.open,
    (open) => {
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) {
            window.addEventListener('keydown', onKey);
        } else {
            window.removeEventListener('keydown', onKey);
        }
    },
);
onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKey);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition"
            leave-active-class="transition"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-40 flex items-end justify-center bg-ink/40 backdrop-blur-[2px] md:items-center md:p-6"
                @click.self="emit('close')"
            >
                <div
                    class="max-h-[92vh] w-full overflow-y-auto rounded-t-3xl bg-white shadow-[var(--shadow-lift)] md:rounded-3xl"
                    :class="wide ? 'md:max-w-3xl' : 'md:max-w-lg'"
                    role="dialog"
                    :aria-label="title"
                >
                    <div class="sticky top-0 z-10 flex items-center justify-between border-b bg-white px-6 py-4">
                        <h2 class="text-lg">{{ title }}</h2>
                        <button class="btn-ghost p-2" aria-label="Close" @click="emit('close')">
                            <X class="size-5" />
                        </button>
                    </div>
                    <div class="p-6">
                        <slot />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
