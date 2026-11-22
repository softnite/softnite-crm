<script setup lang="ts">
/** A recorded message (mp3 / wav) instead of the spoken text. v-model = stored path or null. */
import { usePage } from '@inertiajs/vue3';
import { Mic, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import { useT } from '@/lib/i18n';

const model = defineModel<string | null>({ default: null });
const { t } = useT();
const page = usePage();
const busy = ref(false);
const problem = ref('');

const url = () => `${String(page.props.audioBase ?? '/storage/').replace(/\/?$/, '/')}${model.value}`;

async function upload(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) {
        return;
    }
    const body = new FormData();
    body.append('audio', file);
    busy.value = true;
    problem.value = '';
    try {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
        const res = await fetch('/admin/call-flows/audio', { method: 'POST', body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
        if (!res.ok) {
            throw new Error();
        }
        model.value = (await res.json()).path;
    } catch {
        problem.value = t('Upload an mp3 or wav file up to 5 MB.');
    }
    busy.value = false;
    input.value = '';
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-2 text-xs">
        <template v-if="model">
            <audio :src="url()" controls class="h-8 max-w-56" />
            <button type="button" class="btn-ghost btn-sm" @click="model = null"><Trash2 class="size-3.5" /> {{ t('Remove recording') }}</button>
        </template>
        <label v-else class="flex cursor-pointer items-center gap-1 text-muted hover:text-brand"><Mic class="size-3.5" /> {{ busy ? t('Uploading…') : t('Use a recording (mp3 / wav)') }}<input type="file" accept=".mp3,.wav,.ogg" class="hidden" @change="upload" /></label>
        <span v-if="problem" class="text-brand">{{ problem }}</span>
    </div>
</template>
