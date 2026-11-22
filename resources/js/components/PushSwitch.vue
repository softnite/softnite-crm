<script setup lang="ts">
/** Switch: notifications on this phone / browser, also when the app is closed. */
import { BellRing } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { useT } from '@/lib/i18n';
import { pushState, turnPushOff, turnPushOn } from '@/lib/push';
import type { PushState } from '@/lib/push';

const { t } = useT();
const state = ref<PushState | null>(null);
const busy = ref(false);

async function toggle() {
    busy.value = true;
    state.value = state.value === 'on' ? await turnPushOff() : await turnPushOn();
    busy.value = false;
}

onMounted(async () => (state.value = await pushState()));
</script>

<template>
    <div v-if="state" class="mb-4 flex items-center gap-3 card px-4 py-3">
        <BellRing class="size-5 shrink-0 text-brand" />
        <div class="min-w-0 flex-1">
            <p class="text-sm text-ink">{{ t('Notifications on this phone') }}</p>
            <p class="text-xs text-muted">
                <template v-if="state === 'on'">{{ t('On, also when the app is closed.') }}</template>
                <template v-else-if="state === 'off'">{{ t('Off. You see them only in the open app.') }}</template>
                <template v-else-if="state === 'blocked'">
                    {{ t('Blocked. Allow notifications for this site in the browser settings.') }}
                </template>
                <template v-else>
                    {{ t('This browser cannot do it. On an iPhone, add the app to the home screen first.') }}
                </template>
            </p>
        </div>
        <button
            v-if="state === 'on' || state === 'off'"
            :class="state === 'on' ? 'btn-light btn-sm' : 'btn-primary btn-sm'"
            :disabled="busy"
            @click="toggle"
        >
            {{ state === 'on' ? t('Turn off') : t('Turn on') }}
        </button>
    </div>
</template>
