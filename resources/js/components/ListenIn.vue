<script setup lang="ts">
/** A call recording with "other language": choose a language, then read the call and hear it in that language. */
import { usePage } from '@inertiajs/vue3';
import { Languages, LoaderCircle } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import { requestJson } from '@/lib/http';
import { useT } from '@/lib/i18n';

type Voice = {
    status: 'working' | 'done' | 'failed';
    lines: { who: string; text: string }[] | null;
    audio: string | null;
    error: string | null;
};
const props = defineProps<{ callId: number; recordingUrl: string }>();
const { t } = useT();
const page = usePage();

const open = ref(false);
const language = ref(page.props.locale);
const voice = ref<Voice | null>(null);
const message = ref('');
const info = ref<{ ready: string[]; price: number | null }>({ ready: [], price: null });
const isReady = computed(() => info.value.ready.includes(language.value));
const working = computed(() => voice.value?.status === 'working');
let timer: ReturnType<typeof setTimeout> | undefined;

function stop() {
    clearTimeout(timer);
}

async function show() {
    voice.value = null;
    message.value = '';
    open.value = true;
    const answer = await requestJson<{ ready: string[]; price: number | null }>(`/call-voices/${props.callId}`);
    if (answer.ok) {
        info.value = answer.data;
    }
}

function close() {
    open.value = false;
    stop();
}

async function ask() {
    stop();
    message.value = '';
    voice.value = { status: 'working', lines: null, audio: null, error: null };
    const answer = await requestJson<Voice>(`/call-voices/${props.callId}`, 'POST', { language: language.value });
    if (!answer.ok) {
        voice.value = null;
        message.value = answer.message ?? t('That did not work. Try again.');

        return;
    }
    take(answer.data);
}

/** Shows the answer and asks again while the server still works on it. */
function take(answer: Voice) {
    voice.value = answer;
    if (answer.status === 'working' && open.value) {
        timer = setTimeout(async () => {
            const next = await requestJson<Voice>(`/call-voices/${props.callId}/${language.value}`);
            take(next.ok ? next.data : answer);
        }, 4000);
    }
}

onBeforeUnmount(stop);
</script>

<template>
    <div class="flex items-center gap-1">
        <audio :src="recordingUrl" controls preload="none" class="h-8 w-44" />
        <button
            type="button"
            class="btn-ghost btn-sm"
            :title="t('In another language')"
            :aria-label="t('In another language')"
            @click="show"
        >
            <Languages class="size-4" />
        </button>

        <Modal :open="open" :title="t('Recording in another language')" @close="close">
            <form class="flex items-end gap-2" @submit.prevent="ask">
                <Field :label="t('Language')" class="flex-1">
                    <select v-model="language" class="input" :disabled="working">
                        <option v-for="l in page.props.languages" :key="l.code" :value="l.code">
                            {{ l.name }} · {{ l.english }}
                        </option>
                    </select>
                </Field>
                <button class="btn-primary" :disabled="working">{{ t('Listen') }}</button>
            </form>

            <p v-if="!voice && info.price" class="mt-2 text-xs text-muted">
                {{
                    isReady
                        ? t('Ready in this language. Hearing it again is free.')
                        : t('₹:price is taken from the wallet, once for this language.', { price: info.price })
                }}
            </p>
            <p v-if="message || voice?.error" class="mt-4 rounded-2xl bg-brand-soft px-4 py-3 text-sm text-brand">
                {{ message || voice?.error }}
            </p>
            <p v-if="working" class="mt-4 flex items-center gap-2 text-sm text-muted">
                <LoaderCircle class="size-4 animate-spin" />
                {{ t('This takes about a minute the first time. After that it opens at once.') }}
            </p>
            <audio v-if="voice?.audio" :src="voice.audio" controls autoplay class="mt-4 w-full" />
            <p v-else-if="voice?.status === 'done'" class="mt-4 text-sm text-muted">
                {{ t('The text is below. The original recording is in this language, or it has no voice yet.') }}
            </p>
            <div v-if="voice?.lines" class="mt-4 max-h-96 space-y-2 overflow-y-auto rounded-2xl bg-gray-50 p-4">
                <p v-for="(line, i) in voice.lines" :key="i" class="text-sm whitespace-pre-line text-ink">
                    <span v-if="line.who !== ''" class="mr-1 pill-grey">{{ Number(line.who) + 1 }}</span
                    >{{ line.text }}
                </p>
            </div>
        </Modal>
    </div>
</template>
