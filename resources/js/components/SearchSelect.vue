<script setup lang="ts" generic="Id extends number | string">
/**
 * A dropdown you can type in to search (e.g. pick a partner from a long list).
 *   v-model = the chosen id (or null);  options = [{ id, name, hint? }]
 * Type to filter, arrow keys + Enter to pick, Esc to close. "—" clears the choice.
 */
import { ChevronDown, X } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { useT } from '@/lib/i18n';

type Option = { id: Id; name: string; hint?: string | null };
const props = defineProps<{ options: Option[]; placeholder?: string }>();
const model = defineModel<Id | null>({ default: null });
const { t } = useT();

const open = ref(false);
const query = ref('');
const active = ref(0);
const input = ref<HTMLInputElement | null>(null);

const chosen = computed(() => props.options.find((o) => o.id === model.value) ?? null);
const shown = computed(() => {
    const q = query.value.trim().toLowerCase();

    return (
        q ? props.options.filter((o) => `${o.name} ${o.hint ?? ''}`.toLowerCase().includes(q)) : props.options
    ).slice(0, 50);
});

async function show() {
    open.value = true;
    query.value = '';
    active.value = 0;
    await nextTick();
    input.value?.focus();
}

function pick(o: Option | null) {
    model.value = o?.id ?? null;
    open.value = false;
}

function key(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
        active.value = Math.min(active.value + 1, shown.value.length - 1);
    } else if (e.key === 'ArrowUp') {
        active.value = Math.max(active.value - 1, 0);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (shown.value[active.value]) {
            pick(shown.value[active.value]);
        }
    } else if (e.key === 'Escape') {
        open.value = false;
    }
}
</script>

<template>
    <div class="relative">
        <button
            type="button"
            class="flex input items-center justify-between gap-2 text-left"
            @click="open ? (open = false) : show()"
        >
            <span :class="chosen ? 'text-ink' : 'text-muted'">{{ chosen?.name ?? placeholder ?? t('Choose…') }}</span>
            <span class="flex items-center gap-1">
                <X
                    v-if="chosen"
                    class="size-4 text-muted hover:text-brand"
                    :aria-label="t('Clear')"
                    @click.stop="pick(null)"
                />
                <ChevronDown class="size-4 text-muted" />
            </span>
        </button>
        <div v-if="open" class="absolute z-30 mt-1 w-full rounded-xl border bg-white p-1 shadow-lg">
            <input
                ref="input"
                v-model="query"
                class="mb-1 input py-1.5 text-sm"
                :placeholder="t('Type to search')"
                @keydown="key"
                @input="active = 0"
            />
            <div class="max-h-56 overflow-y-auto">
                <button
                    v-for="(o, i) in shown"
                    :key="o.id"
                    type="button"
                    class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-sm"
                    :class="i === active ? 'bg-brand-soft text-brand' : 'hover:bg-gray-50'"
                    @mouseenter="active = i"
                    @click="pick(o)"
                >
                    <span>{{ o.name }}</span
                    ><span v-if="o.hint" class="text-xs text-muted">{{ o.hint }}</span>
                </button>
                <p v-if="!shown.length" class="px-3 py-2 text-sm text-muted">{{ t('Nothing found') }}</p>
            </div>
        </div>
        <div v-if="open" class="fixed inset-0 z-20" @click="open = false" />
    </div>
</template>
