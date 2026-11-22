<script setup lang="ts">
/** Marks for one call: 1 to 20 for each point. Incoming calls: "call missing" is counted by the software. */
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Modal from '@/components/Modal.vue';
import { useT } from '@/lib/i18n';

export type ScorableCall = {
    id: number;
    direction: string;
    has_recording: boolean;
    points: string[];
    marks?: Record<string, number> | null;
    remarks?: string | null;
};
const props = defineProps<{ call: ScorableCall | null; base: string; title: string; names: Record<string, string> }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useT();

const form = useForm({ marks: {} as Record<string, number>, remarks: '' });
const total = computed(() => Object.values(form.marks).reduce((sum, mark) => sum + (Number(mark) || 0), 0));
const best = computed(() => (props.call?.points.length ?? 5) * 20);

watch(
    () => props.call,
    (call) => {
        if (call) {
            form.marks = Object.fromEntries(call.points.map((point) => [point, call.marks?.[point] ?? 15]));
            form.remarks = call.remarks ?? '';
            form.clearErrors();
        }
    },
);

function save() {
    form.post(`${props.base}/${props.call?.id}/score`, { preserveScroll: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <Modal :open="!!call" :title="title" @close="emit('close')">
        <form v-if="call" class="space-y-5" @submit.prevent="save">
            <audio v-if="call.has_recording" :src="`${base}/${call.id}/recording`" controls class="w-full" />
            <div v-for="point in call.points" :key="point">
                <div class="mb-1 flex justify-between text-sm">
                    <span class="text-ink">{{ t(names[point]) }}</span>
                    <span class="font-medium text-brand tabular-nums">{{ form.marks[point] }} / 20</span>
                </div>
                <input
                    v-model.number="form.marks[point]"
                    type="range"
                    min="1"
                    max="20"
                    class="w-full accent-brand"
                    :aria-label="names[point]"
                />
            </div>
            <p v-if="call.direction === 'in'" class="text-xs text-muted">
                {{ t('Call missing is counted by the software (20 marks).') }}
            </p>
            <textarea
                v-model="form.remarks"
                class="input"
                rows="2"
                maxlength="1000"
                :placeholder="t('Remarks for the agent')"
            />
            <div class="flex items-center justify-between">
                <p class="text-2xl font-medium text-ink">
                    {{ total }} <span class="text-sm text-muted">/ {{ best }}</span>
                </p>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save score') }}</button>
            </div>
        </form>
    </Modal>
</template>
