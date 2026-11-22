<script setup lang="ts">
/** Button "Group video call": choose people of the chat list, then the call starts. */
import { usePage } from '@inertiajs/vue3';
import { Video } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { ChatContact } from '@/components/ChatBox.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import { startGroupCall } from '@/lib/groupCall';
import { useT } from '@/lib/i18n';

const props = defineProps<{ contacts: ChatContact[] }>();
const { t } = useT();
const videoEnabled = computed(() => Boolean(usePage().props.videoEnabled));

const open = ref(false);
const chosen = ref<number[]>([]);
const error = ref<string | null>(null);
const busy = ref(false);
const people = computed(() =>
    props.contacts.filter((c) => !c.group).map((c) => ({ id: c.id, name: c.name, hint: c.code })),
);

async function start() {
    busy.value = true;
    error.value = await startGroupCall({ user_ids: chosen.value });
    busy.value = false;
    if (error.value === null) {
        open.value = false;
        chosen.value = [];
    }
}
</script>

<template>
    <button v-if="videoEnabled" class="btn-light" @click="open = true">
        <Video class="size-4" /> {{ t('Group video call') }}
    </button>
    <Modal :open="open" :title="t('Group video call')" @close="open = false">
        <!-- Tall enough for the open list of people -->
        <form class="min-h-80 space-y-4" @submit.prevent="start">
            <MultiSelect v-model="chosen" :options="people" :placeholder="t('Choose people…')" />
            <p v-if="error" class="rounded-2xl bg-brand-soft px-4 py-3 text-sm text-brand">{{ t(error) }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = false">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="busy || !chosen.length">
                    <Video class="size-4" /> {{ t('Call') }}
                </button>
            </div>
        </form>
    </Modal>
</template>
