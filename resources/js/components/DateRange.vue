<script setup lang="ts">
/** From / to dates for reports; reloads the page with ?from=…&to=… when changed. */
import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps<{ url: string; from: string; to: string }>();
const range = reactive({ from: props.from, to: props.to });

function apply() {
    router.get(props.url, range, { preserveState: true, replace: true });
}
</script>

<template>
    <div class="flex min-w-0 items-center gap-2">
        <input v-model="range.from" type="date" class="input w-38 min-w-0 px-3 py-2" @change="apply" />
        <span class="text-muted">→</span>
        <input v-model="range.to" type="date" class="input w-38 min-w-0 px-3 py-2" @change="apply" />
    </div>
</template>
