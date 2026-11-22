<script setup lang="ts">
/**
 * Admin → Virtual numbers: the numbers Softnite gave this Admin.
 * An incoming number follows a call flow (or rings one department). Agents get their numbers on the Agents screen.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { PhoneCall, PhoneIncoming, PhoneOutgoing, Workflow } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useT } from '@/lib/i18n';

type VNumber = {
    id: number;
    number: string;
    direction: 'in' | 'out';
    label: string | null;
    group_id: number | null;
    call_flow_id: number | null;
    is_active: boolean;
    agents: string[];
};
defineProps<{
    numbers: VNumber[];
    departments: { id: number; name: string }[];
    flows: { id: number; name: string }[];
}>();
const { t } = useT();

function update(n: VNumber, changes: Partial<VNumber>) {
    router.put(
        `/admin/numbers/${n.id}`,
        { label: n.label, group_id: n.group_id, call_flow_id: n.call_flow_id, ...changes },
        { preserveScroll: true },
    );
}

/** The choice "where calls go" is one list: "f3" = call flow 3, "d2" = department 2, "" = the number's agents. */
const goesTo = (n: VNumber) => (n.call_flow_id ? `f${n.call_flow_id}` : n.group_id ? `d${n.group_id}` : '');
function setGoesTo(n: VNumber, e: Event) {
    const value = (e.target as HTMLSelectElement).value;
    const id = Number(value.slice(1)) || null;
    update(n, { call_flow_id: value.startsWith('f') ? id : null, group_id: value.startsWith('d') ? id : null });
}
</script>

<template>
    <Head :title="t('Virtual numbers')" />
    <PageHeader
        :title="t('Virtual numbers')"
        :subtitle="t('Numbers Softnite gave you. For more numbers, ask Softnite.')"
    >
        <Link href="/admin/call-flows" class="btn-primary"><Workflow class="size-4" /> {{ t('Incoming calls') }}</Link>
    </PageHeader>

    <div class="overflow-hidden card">
        <EmptyState
            v-if="!numbers.length"
            :title="t('No numbers yet')"
            :text="t('Softnite gives you incoming and outgoing numbers. They appear here.')"
            :icon="PhoneCall"
        />
        <div v-else class="overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ t('Number') }}</th>
                        <th>{{ t('Label') }}</th>
                        <th>{{ t('Calls go to') }}</th>
                        <th>{{ t('Agents') }}</th>
                        <th>{{ t('Status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="n in numbers" :key="n.id">
                        <td>
                            <p class="font-medium text-ink tabular-nums">{{ n.number }}</p>
                            <p class="flex items-center gap-1 text-xs text-muted">
                                <component
                                    :is="n.direction === 'in' ? PhoneIncoming : PhoneOutgoing"
                                    class="size-3.5"
                                />
                                {{ n.direction === 'in' ? t('Incoming') : t('Outgoing') }}
                            </p>
                        </td>
                        <td>
                            <input
                                :value="n.label"
                                class="input py-1.5"
                                :placeholder="t('e.g. Main incoming')"
                                maxlength="80"
                                @change="update(n, { label: ($event.target as HTMLInputElement).value })"
                            />
                        </td>
                        <td>
                            <select
                                v-if="n.direction === 'in'"
                                :value="goesTo(n)"
                                class="input py-1.5"
                                @change="setGoesTo(n, $event)"
                            >
                                <option value="">{{ t('The agents of this number') }}</option>
                                <optgroup v-if="flows.length" :label="t('Call flow (welcome, keys)')">
                                    <option v-for="f in flows" :key="f.id" :value="`f${f.id}`">{{ f.name }}</option>
                                </optgroup>
                                <optgroup v-if="departments.length" :label="t('Department')">
                                    <option v-for="d in departments" :key="d.id" :value="`d${d.id}`">
                                        {{ d.name }}
                                    </option>
                                </optgroup>
                            </select>
                            <span v-else class="text-xs text-muted">{{ t('Agents call leads with it') }}</span>
                        </td>
                        <td class="text-xs">
                            <Link href="/admin/agents" class="hover:text-brand">{{
                                n.agents.join(', ') || t('Choose in Agents')
                            }}</Link>
                        </td>
                        <td>
                            <span :class="n.is_active ? 'pill-green' : 'pill-grey'">{{
                                n.is_active ? t('Active') : t('Off')
                            }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
