<script setup lang="ts">
/** Admin answers something a partner sent: a new status with a remark the partner sees. */
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import { useT } from '@/lib/i18n';

const props = defineProps<{ url: string | null; status: string; statusLabel: string; title: string }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useT();
const form = useForm({ status: '', admin_remark: '' });

watch(
    () => props.url,
    () => {
        form.reset();
        form.clearErrors();
    },
);

function save() {
    form.status = props.status;
    form.put(props.url ?? '', { preserveScroll: true, onSuccess: () => emit('close') });
}
</script>

<template>
    <Modal :open="url !== null" :title="`${title} → ${t(statusLabel)}`" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <Field :label="t('Remark')" :error="form.errors.admin_remark">
                <textarea v-model="form.admin_remark" class="input" rows="3" required maxlength="500" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="emit('close')">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
