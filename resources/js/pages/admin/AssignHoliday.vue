<script setup lang="ts">
/** Admin → Assign holiday: weekly off days and holidays for the ticked agents. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarPlus, FileSpreadsheet, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Agent = {
    id: number;
    name: string;
    agent_code: string;
    grade: string | null;
    price: number | null;
    weekly_off: number[];
    holidays: { id: number; date: string; name: string }[];
};
const props = defineProps<{ agents: Agent[]; days: Record<string, string> }>();
const { t } = useT();

const search = ref('');
const chosen = ref<number[]>([]);
const weekly = useForm({ agent_ids: [] as number[], days: [7] as number[] });
const holiday = useForm({ agent_ids: [] as number[], date: '', name: '' });
const open = ref<'weekly' | 'holiday' | null>(null);

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q
        ? props.agents.filter((a) => `${a.name} ${a.agent_code} ${a.grade ?? ''}`.toLowerCase().includes(q))
        : props.agents;
});
const allChosen = computed(() => shown.value.length > 0 && shown.value.every((a) => chosen.value.includes(a.id)));

function toggleAll() {
    chosen.value = allChosen.value ? [] : shown.value.map((a) => a.id);
}

function saveWeekly() {
    weekly.agent_ids = chosen.value;
    weekly.put('/admin/holidays/weekly-off', { preserveScroll: true, onSuccess: () => (open.value = null) });
}

function saveHoliday() {
    holiday.agent_ids = chosen.value;
    holiday.post('/admin/holidays', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = null;
            holiday.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('Assign holiday')" />
    <PageHeader :title="t('Assign holiday')" :subtitle="t('Tick agents, then give a weekly off or a holiday.')">
        <a href="/admin/holidays/export" class="btn-light">
            <FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}
        </a>
        <button class="btn-light" :disabled="!chosen.length" @click="open = 'weekly'">{{ t('Weekly off') }}</button>
        <button class="btn-primary" :disabled="!chosen.length" @click="open = 'holiday'">
            <CalendarPlus class="size-4" /> {{ t('Give holiday') }}
        </button>
    </PageHeader>

    <input v-model="search" class="mb-4 input" :placeholder="t('Type to search')" />
    <div class="overflow-hidden card">
        <div class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>
                            <input
                                type="checkbox"
                                class="size-4 accent-brand"
                                :checked="allChosen"
                                @change="toggleAll"
                            />
                        </th>
                        <th>{{ t('Agent') }}</th>
                        <th>{{ t('Grade') }}</th>
                        <th class="text-right">{{ t('Price') }}</th>
                        <th>{{ t('Weekly off') }}</th>
                        <th>{{ t('Holidays') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in shown" :key="a.id">
                        <td><input v-model="chosen" type="checkbox" :value="a.id" class="size-4 accent-brand" /></td>
                        <td>
                            <p class="font-medium text-ink">{{ a.name }}</p>
                            <p class="text-xs text-muted">{{ a.agent_code }}</p>
                        </td>
                        <td>{{ a.grade ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ a.price !== null ? `₹${number(a.price)}` : '—' }}</td>
                        <td>{{ a.weekly_off.map((day) => t(days[day])).join(', ') }}</td>
                        <td>
                            <span v-for="h in a.holidays" :key="h.id" class="mr-1 mb-1 pill-blue">
                                {{ date(h.date) }} {{ h.name }}
                                <button
                                    :aria-label="t('Remove')"
                                    @click="router.delete(`/admin/holidays/${h.id}`, { preserveScroll: true })"
                                >
                                    <X class="size-3" />
                                </button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!shown.length">
                        <td colspan="6" class="py-10 text-center text-muted">{{ t('No agents yet') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <Modal
        :open="open === 'weekly'"
        :title="t('Weekly off for :count agents', { count: chosen.length })"
        @close="open = null"
    >
        <form class="space-y-4" @submit.prevent="saveWeekly">
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="(name, day) in days"
                    :key="day"
                    class="cursor-pointer rounded-full border px-3 py-1.5 text-sm"
                    :class="weekly.days.includes(Number(day)) && 'border-brand bg-brand-soft text-brand'"
                >
                    <input v-model="weekly.days" type="checkbox" :value="Number(day)" class="hidden" /> {{ t(name) }}
                </label>
            </div>
            <p v-if="weekly.errors.days" class="text-sm text-brand">{{ weekly.errors.days }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="weekly.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>

    <Modal
        :open="open === 'holiday'"
        :title="t('Holiday for :count agents', { count: chosen.length })"
        @close="open = null"
    >
        <form class="space-y-4" @submit.prevent="saveHoliday">
            <Field :label="t('Date')" :error="holiday.errors.date">
                <input v-model="holiday.date" type="date" class="input" required />
            </Field>
            <Field :label="t('Name')" :error="holiday.errors.name">
                <input v-model="holiday.name" class="input" required maxlength="80" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="open = null">{{ t('Cancel') }}</button>
                <button class="btn-primary" :disabled="holiday.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
