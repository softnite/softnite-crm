<script setup lang="ts">
/** One day: each agent's available, break, talk and idle time inside office hours. */
import { Head, router } from '@inertiajs/vue3';
import { Bot } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { duration } from '@/lib/format';

const props = defineProps<{
    report: {
        office: { start: string; end: string; work_seconds: number };
        rows: { agent: string; kind: string; available_seconds: number; break_seconds: number; talk_seconds: number; idle_seconds: number; used_pct: number; calls: number }[];
    };
    date: string;
}>();

function pick(e: Event) {
    router.get('/admin/reports/productivity', { date: (e.target as HTMLInputElement).value }, { preserveState: true });
}

const pct = (s: number) => `${Math.min(100, (s * 100) / Math.max(1, props.report.office.work_seconds))}%`;
</script>

<template>
    <Head title="Productivity" />
    <PageHeader title="Productivity & idle time" :subtitle="`Office ${report.office.start}–${report.office.end}, working time ${duration(report.office.work_seconds)}`">
        <input :value="date" type="date" class="input py-2" @change="pick" />
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Agent</th><th class="w-[34%]">Day</th><th class="text-right">Available</th><th class="text-right">Talk</th><th class="text-right">Idle</th><th class="text-right">Break</th><th class="text-right">Calls</th><th class="text-right">Used</th></tr></thead>
                <tbody>
                    <tr v-for="r in report.rows" :key="r.agent">
                        <td class="font-medium text-ink"><Bot v-if="r.kind === 'ai'" class="mr-1 inline size-4 text-info" />{{ r.agent }}</td>
                        <td>
                            <div class="flex h-2.5 overflow-hidden rounded-full bg-gray-100">
                                <div class="bg-ok" :style="{ width: pct(r.talk_seconds) }" title="Talk" />
                                <div class="bg-ok/30" :style="{ width: pct(r.idle_seconds) }" title="Idle" />
                                <div class="bg-warn" :style="{ width: pct(r.break_seconds) }" title="Break" />
                            </div>
                        </td>
                        <td class="text-right tabular-nums">{{ duration(r.available_seconds) }}</td>
                        <td class="text-right tabular-nums text-ok">{{ duration(r.talk_seconds) }}</td>
                        <td class="text-right tabular-nums">{{ duration(r.idle_seconds) }}</td>
                        <td class="text-right tabular-nums text-warn">{{ duration(r.break_seconds) }}</td>
                        <td class="text-right tabular-nums">{{ r.calls }}</td>
                        <td class="text-right font-medium tabular-nums">{{ r.used_pct }}%</td>
                    </tr>
                    <tr v-if="!report.rows.length"><td colspan="8" class="py-10 text-center text-muted">No agents.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-4 border-t px-5 py-3 text-xs text-muted">
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-ok" /> Talk</span>
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-ok/30" /> Idle (available, not talking)</span>
            <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-warn" /> Break</span>
        </div>
    </div>
</template>
