<script setup lang="ts">
/**
 * Choose several from a long list: chips of the chosen ones, a box to type and search, a list to tick.
 *   v-model = chosen ids, in the order they were chosen
 */
import { Check, Search, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useT } from '@/lib/i18n';

type Option = { id: number; name: string; hint?: string | null };
const props = defineProps<{ options: Option[]; placeholder?: string; emptyText?: string }>();
const model = defineModel<number[]>({ default: () => [] });
const { t } = useT();

const open = ref(false);
const query = ref('');
const box = ref<HTMLElement | null>(null);

// A click anywhere else closes the list.
const closeOutside = (e: Event) => {
    if (!box.value?.contains(e.target as Node)) {
        open.value = false;
    }
};
onMounted(() => document.addEventListener('mousedown', closeOutside));
onBeforeUnmount(() => document.removeEventListener('mousedown', closeOutside));

const chosen = computed(() =>
    model.value.map((id) => props.options.find((o) => o.id === id)).filter((o): o is Option => !!o),
);
const shown = computed(() => {
    const q = query.value.trim().toLowerCase();

    return (
        q ? props.options.filter((o) => `${o.name} ${o.hint ?? ''}`.toLowerCase().includes(q)) : props.options
    ).slice(0, 100);
});

function toggle(id: number) {
    model.value = model.value.includes(id) ? model.value.filter((x) => x !== id) : [...model.value, id];
}
</script>

<template>
    <div ref="box" class="relative">
        <div v-if="chosen.length" class="mb-1.5 flex flex-wrap gap-1.5">
            <span
                v-for="o in chosen"
                :key="o.id"
                class="flex items-center gap-1 rounded-full bg-brand-soft py-1 pr-1.5 pl-3 text-sm text-brand"
            >
                {{ o.name }}
                <button type="button" :aria-label="t('Remove')" @click="toggle(o.id)"><X class="size-3.5" /></button>
            </span>
        </div>
        <label class="flex input items-center gap-2">
            <Search class="size-4 shrink-0 text-muted" />
            <input
                v-model="query"
                class="w-full bg-transparent outline-none"
                :placeholder="placeholder ?? t('Type to search')"
                @focus="open = true"
                @click="open = true"
                @input="open = true"
                @keydown.esc.stop="open = false"
            />
        </label>
        <div
            v-if="open"
            class="absolute z-30 mt-1 max-h-60 w-full overflow-y-auto rounded-xl border bg-white p-1 shadow-lg"
        >
            <button
                v-for="o in shown"
                :key="o.id"
                type="button"
                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-50"
                @click="toggle(o.id)"
            >
                <span
                    class="grid size-4 shrink-0 place-items-center rounded border"
                    :class="model.includes(o.id) && 'border-brand bg-brand text-white'"
                    ><Check v-if="model.includes(o.id)" class="size-3"
                /></span>
                <span class="flex-1">{{ o.name }}</span>
                <span v-if="o.hint" class="text-xs text-muted">{{ o.hint }}</span>
            </button>
            <p v-if="!shown.length" class="px-3 py-2 text-sm text-muted">
                {{ query ? t('Nothing found') : (emptyText ?? t('Nothing found')) }}
            </p>
        </div>
    </div>
</template>
