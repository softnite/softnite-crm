<script setup lang="ts">
/** Admin → New registrations from the website: partners and agents, status with a remark, follow-up time. */
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { BellRing, FileSpreadsheet, UserPlus } from '@lucide/vue';
import { reactive, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import Field from '@/components/Field.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { dateTime } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = {
    id: number;
    type: string;
    name: string;
    mobile: string;
    email: string | null;
    city: string | null;
    address: string | null;
    state: string | null;
    company: string | null;
    agents_needed: number | null;
    experience: string | null;
    languages: string[] | null;
    message: string | null;
    status: string;
    remark: string | null;
    follow_up_at: string | null;
    status_at: string | null;
    created_at: string;
};
const props = defineProps<{
    type: 'partner' | 'agent';
    requests: Paginated<Row>;
    statuses: Record<string, string>;
    filters: { search?: string; status?: string };
    due: number;
    openCounts: Record<string, number>;
}>();
const { t } = useT();

const filter = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' });
const used = () =>
    Object.fromEntries(Object.entries({ type: props.type, ...filter }).filter(([, v]) => v)) as Record<string, string>;
const apply = () => router.get('/admin/requests', used(), { preserveState: true, replace: true });
const exportUrl = () => `/admin/requests/export?${new URLSearchParams(used())}`;
const changing = ref<Row | null>(null);
const form = useForm({ status: '', remark: '', follow_up_at: '' });
const pills: Record<string, string> = {
    open: 'pill-blue',
    registered: 'pill-green',
    joined: 'pill-green',
    cancelled: 'pill-grey',
    rescheduled: 'pill-amber',
};
const isDue = (r: Row) => r.status === 'rescheduled' && !!r.follow_up_at && new Date(r.follow_up_at) <= new Date();

function start(row: Row, status: string) {
    changing.value = row;
    form.defaults({ status, remark: '', follow_up_at: '' });
    form.reset();
    form.clearErrors();
}

function save() {
    form.put(`/admin/requests/${changing.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (changing.value = null),
    });
}
</script>

<template>
    <Head :title="t('New registrations')" />
    <PageHeader :title="t('New registrations')" :subtitle="t('From your website.')">
        <a :href="exportUrl()" class="btn-light"><FileSpreadsheet class="size-4" /> {{ t('Export to Excel') }}</a>
    </PageHeader>

    <p v-if="due" class="mb-4 flex items-center gap-2 rounded-2xl bg-warn-soft px-4 py-3 text-sm text-warn">
        <BellRing class="size-4" /> {{ t(':count follow-ups are due now.', { count: due }) }}
    </p>

    <div class="mb-4 flex flex-wrap gap-2">
        <Link
            v-for="[key, label] in [
                ['partner', 'New partners'],
                ['agent', 'New agents'],
            ]"
            :key="key"
            :href="`/admin/requests?type=${key}`"
            class="btn-light"
            :class="type === key && 'border-brand text-brand'"
            >{{ t(label) }} <span v-if="openCounts[key]" class="pill-red">{{ openCounts[key] }}</span></Link
        >
        <input
            v-model="filter.search"
            class="input w-auto flex-1"
            :placeholder="t('Name, mobile, email, state')"
            @change="apply"
        />
        <select v-model="filter.status" class="input w-auto" @change="apply">
            <option value="">{{ t('All') }}</option>
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ t(label) }}</option>
        </select>
    </div>

    <div class="overflow-hidden card">
        <EmptyState v-if="!requests.data.length" :title="t('No registrations here')" :icon="UserPlus" />
        <ul v-else class="divide-y">
            <li v-for="r in requests.data" :key="r.id" class="px-5 py-4" :class="isDue(r) && 'bg-warn-soft/50'">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-ink">{{ r.name }}</span
                    ><span v-if="r.company" class="text-sm">{{ r.company }}</span
                    ><span class="text-sm tabular-nums">{{ r.mobile }}</span
                    ><span class="ml-auto" :class="pills[r.status]">{{ t(statuses[r.status] ?? r.status) }}</span>
                </div>
                <p class="mt-1 text-xs text-muted">
                    {{
                        [
                            r.email,
                            r.address,
                            r.city,
                            r.state,
                            r.agents_needed && t(':count agents needed', { count: r.agents_needed }),
                            r.experience,
                            (r.languages ?? []).join(', '),
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                    · {{ dateTime(r.created_at) }}
                </p>
                <p v-if="r.message" class="mt-1 text-sm">{{ r.message }}</p>
                <p v-if="r.remark" class="mt-1 text-sm text-ink">
                    “{{ r.remark }}”
                    <span class="text-xs text-muted"
                        >{{ dateTime(r.status_at)
                        }}<template v-if="r.follow_up_at">
                            · {{ t('follow up :date', { date: dateTime(r.follow_up_at) }) }}</template
                        ></span
                    >
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <template v-for="(label, key) in statuses" :key="key"
                        ><button
                            v-if="key !== 'open' && (key !== r.status || key === 'rescheduled')"
                            class="btn-light btn-sm"
                            @click="start(r, String(key))"
                        >
                            {{ t(label) }}
                        </button></template
                    >
                </div>
            </li>
        </ul>
        <Pagination :page="requests" />
    </div>

    <Modal
        :open="!!changing"
        :title="`${changing?.name ?? ''} → ${t(statuses[form.status] ?? '')}`"
        @close="changing = null"
    >
        <form class="space-y-4" @submit.prevent="save">
            <Field v-if="form.status === 'rescheduled'" :label="t('Follow up on')" :error="form.errors.follow_up_at"
                ><input v-model="form.follow_up_at" type="datetime-local" class="input" required
            /></Field>
            <Field :label="t('Remark')" :error="form.errors.remark">
                <textarea v-model="form.remark" class="input" rows="3" required maxlength="1000" />
            </Field>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-light" @click="changing = null">{{ t('Cancel') }}</button
                ><button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
            </div>
        </form>
    </Modal>
</template>
