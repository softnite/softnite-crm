<script setup lang="ts">
/** Agent app → Campaigns: choose one, read or download its script and Q&A, open its leads. */
import { Head, Link, router } from '@inertiajs/vue3';
import { Contact, Download, MessageCircleQuestion } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useT } from '@/lib/i18n';

type Script = { language: string; text: string; qa: { q: string; a: string }[] };
const props = defineProps<{
    campaigns: { id: number; name: string }[];
    chosen: { id: number; name: string; description: string | null } | null;
    scripts: Script[];
    language: string | null;
}>();
const { t } = useT();

const language = ref(props.language);
watch(
    () => props.chosen?.id,
    () => (language.value = props.language),
);
const script = computed(() => props.scripts.find((s) => s.language === language.value) ?? null);

function choose(event: Event) {
    router.get('/agent/campaigns', { campaign: (event.target as HTMLSelectElement).value }, { preserveState: true });
}
</script>

<template>
    <Head :title="t('Campaigns')" />
    <h1 class="mb-4 text-2xl">{{ t('Campaigns') }}</h1>

    <p v-if="!chosen" class="card p-8 text-center text-sm text-muted">{{ t('No campaigns yet') }}</p>
    <template v-else>
        <select class="input" :value="chosen.id" :aria-label="t('Campaign')" @change="choose">
            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
        <p v-if="chosen.description" class="mt-2 text-sm text-muted">{{ chosen.description }}</p>
        <Link :href="`/agent?campaign=${chosen.id}`" class="mt-3 btn-primary w-full">
            <Contact class="size-4" /> {{ t('Leads of this campaign') }}
        </Link>

        <div class="mt-4 card p-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base">{{ t('What to say') }}</h2>
                <div class="flex gap-1">
                    <button
                        v-for="s in scripts"
                        :key="s.language"
                        class="uppercase"
                        :class="s.language === language ? 'pill-red' : 'pill-grey'"
                        @click="language = s.language"
                    >
                        {{ s.language }}
                    </button>
                </div>
            </div>
            <p v-if="!script" class="text-sm text-muted">{{ t('No script written yet.') }}</p>
            <template v-else>
                <p class="leading-relaxed whitespace-pre-line text-ink">{{ script.text }}</p>
                <div v-if="script.qa.length" class="mt-4 space-y-3 border-t pt-4">
                    <p class="flex items-center gap-2 text-sm font-medium text-ink">
                        <MessageCircleQuestion class="size-4 text-brand" /> {{ t('If the customer asks') }}
                    </p>
                    <div v-for="(item, i) in script.qa" :key="i">
                        <p class="text-sm font-medium text-ink">{{ item.q }}</p>
                        <p class="text-sm">{{ item.a }}</p>
                    </div>
                </div>
                <a :href="`/agent/campaigns/${chosen.id}/script/${script.language}`" class="mt-5 btn-light w-full">
                    <Download class="size-4" /> {{ t('Download script and Q&A') }}
                </a>
            </template>
        </div>
    </template>
</template>
