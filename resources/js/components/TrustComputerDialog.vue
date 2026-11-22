<script setup lang="ts">
/**
 * "Trust this computer?" — asked once, right after a correct 2-step code (server flag trustOffer).
 * Yes → no automatic logout on this computer for 30 days. Server side: App\Support\TrustedDevices.
 */
import { router, usePage } from '@inertiajs/vue3';
import { CalendarCheck, LogOut, MonitorCheck, ShieldCheck, TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';
import { date } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();
const page = usePage();
const offer = computed(() => page.props.trustOffer as { days: number; until: string } | null | undefined);
const saving = ref(false);

function answer(trust: boolean) {
    saving.value = true;
    router.post('/trusted-computer', { trust }, { preserveScroll: true, onFinish: () => (saving.value = false) });
}
</script>

<template>
    <!-- No close button: the person answers Yes or Not now. -->
    <div v-if="offer" class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4">
        <div class="w-full max-w-md overflow-hidden rounded-3xl bg-white shadow-2xl" role="dialog" aria-modal="true">
            <div class="flex flex-col items-center px-6 pt-8 pb-2 text-center">
                <span class="mb-4 grid size-16 place-items-center rounded-2xl bg-brand text-white"
                    ><MonitorCheck class="size-8"
                /></span>
                <h2 class="text-xl">{{ t('Trust this computer?') }}</h2>
                <p class="mt-1 text-sm text-muted">
                    {{ t('Your code is verified. Do you want to stay logged in on this computer?') }}
                </p>
            </div>
            <div class="space-y-3 px-6 py-4 text-sm">
                <p class="flex gap-3 rounded-xl border p-3">
                    <CalendarCheck class="size-5 shrink-0 text-brand" /><span>{{
                        t('No automatic logout for :days days (until :date). No password or code needed.', {
                            days: offer.days,
                            date: date(offer.until),
                        })
                    }}</span>
                </p>
                <p class="flex gap-3 rounded-xl border p-3">
                    <ShieldCheck class="size-5 shrink-0 text-brand" /><span>{{
                        t('Only this computer. Other computers and phones still ask for the password and code.')
                    }}</span>
                </p>
                <p class="flex gap-3 rounded-xl border p-3">
                    <LogOut class="size-5 shrink-0 text-brand" /><span>{{
                        t('Clicking Log out removes the trust.')
                    }}</span>
                </p>
                <p class="flex items-center gap-2 rounded-lg bg-warn-soft px-3 py-2 text-xs text-warn">
                    <TriangleAlert class="size-4 shrink-0" /> {{ t('Do not trust a shared or public computer.') }}
                </p>
            </div>
            <div class="flex justify-end gap-2 border-t px-6 py-4">
                <button class="btn-light" :disabled="saving" @click="answer(false)">{{ t('Not now') }}</button>
                <button class="btn-primary" :disabled="saving" @click="answer(true)">
                    <MonitorCheck class="size-4" /> {{ t('Yes, trust for :days days', { days: offer.days }) }}
                </button>
            </div>
        </div>
    </div>
</template>
