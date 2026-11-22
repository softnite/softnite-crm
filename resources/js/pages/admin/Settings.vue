<script setup lang="ts">
/** Operator + webhook URLs, office hours, Facebook lead forms, DND list and holidays. */
import { Head, router, useForm } from '@inertiajs/vue3';
import { Bot, CalendarDays, Copy, Inbox, Megaphone, PhoneCall, ShieldBan, Timer, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Field from '@/components/Field.vue';
import PageHeader from '@/components/PageHeader.vue';
import { date, number } from '@/lib/format';
import { useT } from '@/lib/i18n';

const { t } = useT();

const props = defineProps<{
    settings: {
        operator: string;
        work_start: string;
        work_end: string;
        lunch_minutes: number;
        facebook_verify_token: string | null;
        facebook_campaign_id: number | null;
        facebook_token_saved: boolean;
        facebook_secret_saved: boolean;
        pt_amount: number;
        pt_from: number;
        indiamart_key_saved: boolean;
        indiamart_campaign_id: number | null;
        justdial_campaign_id: number | null;
        webhook_campaign_id: number | null;
        google_campaign_id: number | null;
        google_key_saved: boolean;
        call_control_saved: boolean;
        call_control_method: string;
        click_to_call_saved: boolean;
        click_to_call_method: string;
        ai_scoring_enabled: boolean;
        deepgram_key_saved: boolean;
        sarvam_key_saved: boolean;
        anthropic_key_saved: boolean;
    };
    justdialWebhook: string;
    leadsWebhook: string;
    googleWebhook: string;
    operators: string[];
    canDialOut: boolean;
    webhooks: Record<string, string>;
    facebookWebhook: string;
    campaigns: { id: number; name: string }[];
    dndCount: number;
    holidays: { id: number; date: string; name: string }[];
}>();

const form = useForm({
    ...props.settings,
    facebook_page_token: '',
    facebook_app_secret: '',
    indiamart_crm_key: '',
    google_lead_key: '',
    click_to_call_url: '',
    click_to_call_clear: false,
    call_control_url: '',
    call_control_clear: false,
    deepgram_api_key: '',
    sarvam_api_key: '',
    anthropic_api_key: '',
});
const dnd = useForm({ numbers: '' });
const holiday = useForm({ date: '', name: '' });
const copied = ref('');

async function copy(text: string) {
    await navigator.clipboard.writeText(text);
    copied.value = text;
    setTimeout(() => (copied.value = ''), 1500);
}

const eventLabels: Record<string, string> = {
    dial: 'Dial call (agent ringing)',
    attended: 'Attended call',
    post: 'Post call (every call + recording)',
    missed: 'Missed call',
};
</script>

<template>
    <Head :title="t('Settings')" />
    <PageHeader :title="t('Settings')" :subtitle="t('Connect your operator and lead sources.')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <!-- Operator -->
        <div class="card p-6 lg:col-span-2">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"
                    ><PhoneCall class="size-5"
                /></span>
                <div>
                    <h2 class="text-lg">{{ t('Operator webhooks') }}</h2>
                    <p class="text-sm text-muted">
                        {{
                            t('Give these 4 URLs to your operator (Vodafone Idea). They can call them by GET or POST.')
                        }}
                    </p>
                </div>
            </div>
            <div class="space-y-2">
                <div
                    v-for="(url, event) in webhooks"
                    :key="event"
                    class="flex flex-col gap-1 rounded-xl border bg-gray-50/60 p-3 md:flex-row md:items-center md:gap-3"
                >
                    <span class="w-64 shrink-0 text-sm font-medium text-ink">{{ t(eventLabels[event]) }}</span>
                    <code class="flex-1 truncate text-xs text-body">{{ url }}</code>
                    <button class="btn-ghost shrink-0 btn-sm" @click="copy(url)">
                        <Copy class="size-4" /> {{ copied === url ? t('Copied') : t('Copy') }}
                    </button>
                </div>
            </div>
            <p class="mt-3 text-xs text-muted">
                {{
                    t(
                        'The long code in the URL is secret — it tells us it is your account. Ask the operator for their server IPs and put them in VI_ALLOWED_IPS on the server.',
                    )
                }}
                <span v-if="!canDialOut" class="mt-1 block text-warn">{{
                    t('"Call Now" from the agent app is off until the operator gives the click-to-call API.')
                }}</span>
            </p>

            <!-- Call Now (click-to-call) -->
            <form
                class="mt-5 space-y-3 border-t pt-5"
                @submit.prevent="
                    form.put('/admin/settings', {
                        preserveScroll: true,
                        onSuccess: () => form.reset('click_to_call_url', 'click_to_call_clear'),
                    })
                "
            >
                <div class="flex items-center gap-2">
                    <p class="font-medium text-ink">{{ t('Call Now (click-to-call)') }}</p>
                    <span :class="canDialOut ? 'pill-green' : 'pill-grey'">{{ canDialOut ? t('On') : t('Off') }}</span>
                </div>
                <p class="text-xs text-muted">
                    {{
                        t(
                            'Paste the click-to-call address your operator gives. Use {agent}, {customer} and {number} where the agent mobile, customer number and virtual number go. The agent never sees the customer number.',
                        )
                    }}
                </p>
                <div class="grid gap-3 md:grid-cols-[1fr_8rem_auto]">
                    <Field
                        :label="
                            settings.click_to_call_saved ? t('Address (saved — paste only to change)') : t('Address')
                        "
                        :error="form.errors.click_to_call_url"
                    >
                        <input
                            v-model="form.click_to_call_url"
                            type="password"
                            class="input"
                            autocomplete="off"
                            placeholder="https://…?agent={agent}&cust={customer}&did={number}"
                        />
                    </Field>
                    <Field :label="t('Method')"
                        ><select v-model="form.click_to_call_method" class="input">
                            <option>GET</option>
                            <option>POST</option>
                        </select></Field
                    >
                    <div class="flex items-end gap-2">
                        <label v-if="settings.click_to_call_saved" class="flex items-center gap-1.5 pb-2.5 text-xs"
                            ><input v-model="form.click_to_call_clear" type="checkbox" class="accent-brand" />
                            {{ t('Switch off') }}</label
                        >
                        <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
                    </div>
                </div>
            </form>

            <!-- Hold and transfer of a live call -->
            <form
                class="mt-5 space-y-3 border-t pt-5"
                @submit.prevent="
                    form.put('/admin/settings', {
                        preserveScroll: true,
                        onSuccess: () => form.reset('call_control_url', 'call_control_clear'),
                    })
                "
            >
                <h3 class="font-medium text-ink">
                    {{ t('Hold and transfer') }}
                    <span :class="settings.call_control_saved ? 'pill-green' : 'pill-grey'">{{
                        settings.call_control_saved ? t('Connected') : t('Off')
                    }}</span>
                </h3>
                <p class="text-xs text-muted">
                    {{
                        t(
                            "Web address from your operator. Place-holders: {action} = hold / resume / transfer, {callid}, {agent} = next agent's phone, {audio} = hold music.",
                        )
                    }}
                </p>
                <div class="grid gap-3 md:grid-cols-[1fr_8rem_auto]">
                    <Field
                        :label="
                            settings.call_control_saved ? t('Address (saved — paste only to change)') : t('Address')
                        "
                        :error="form.errors.call_control_url"
                    >
                        <input
                            v-model="form.call_control_url"
                            type="password"
                            class="input"
                            autocomplete="off"
                            placeholder="https://…?do={action}&call={callid}&to={agent}&music={audio}"
                        />
                    </Field>
                    <Field :label="t('Method')"
                        ><select v-model="form.call_control_method" class="input">
                            <option>GET</option>
                            <option>POST</option>
                        </select></Field
                    >
                    <div class="flex items-end gap-2">
                        <label v-if="settings.call_control_saved" class="flex items-center gap-1.5 pb-2.5 text-xs"
                            ><input v-model="form.call_control_clear" type="checkbox" class="accent-brand" />
                            {{ t('Switch off') }}</label
                        >
                        <button class="btn-primary" :disabled="form.processing">{{ t('Save') }}</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Phase 2: more lead sources -->
        <form
            class="space-y-4 card p-6 lg:col-span-2"
            @submit.prevent="form.put('/admin/settings', { preserveScroll: true })"
        >
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-info-soft text-info"
                    ><Inbox class="size-5"
                /></span>
                <div>
                    <h2 class="text-lg">{{ t('More lead sources') }}</h2>
                    <p class="text-sm text-muted">
                        {{
                            t(
                                'IndiaMART, JustDial, Privyr, Google Ads and website forms — leads come in and go to agents automatically.',
                            )
                        }}
                    </p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="space-y-3 rounded-2xl border p-4">
                    <p class="font-medium text-ink">IndiaMART</p>
                    <Field
                        :label="
                            settings.indiamart_key_saved ? t('CRM key (saved — paste only to change)') : t('CRM key')
                        "
                        :hint="t('IndiaMART seller panel → Lead Manager → CRM API. Checked every 10 minutes.')"
                        ><input v-model="form.indiamart_crm_key" type="password" class="input" autocomplete="off"
                    /></Field>
                    <Field :label="t('Put leads in campaign')"
                        ><select v-model="form.indiamart_campaign_id" class="input">
                            <option :value="null">{{ t('None') }}</option>
                            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select></Field
                    >
                </div>
                <div class="space-y-3 rounded-2xl border p-4">
                    <p class="font-medium text-ink">JustDial</p>
                    <p class="text-xs text-muted">{{ t('Give this URL to JustDial for lead push:') }}</p>
                    <div class="flex items-center gap-2 rounded-xl bg-gray-50 p-2 text-xs">
                        <code class="flex-1 truncate">{{ justdialWebhook }}</code
                        ><button type="button" class="btn-ghost btn-sm" @click="copy(justdialWebhook)">
                            <Copy class="size-4" />
                        </button>
                    </div>
                    <Field :label="t('Put leads in campaign')"
                        ><select v-model="form.justdial_campaign_id" class="input">
                            <option :value="null">{{ t('None') }}</option>
                            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select></Field
                    >
                </div>
                <div class="space-y-3 rounded-2xl border p-4">
                    <p class="font-medium text-ink">Privyr · {{ t('Website') }} · Zapier</p>
                    <p class="text-xs text-muted">{{ t('POST name, phone, email, city, state to:') }}</p>
                    <div class="flex items-center gap-2 rounded-xl bg-gray-50 p-2 text-xs">
                        <code class="flex-1 truncate">{{ leadsWebhook }}</code
                        ><button type="button" class="btn-ghost btn-sm" @click="copy(leadsWebhook)">
                            <Copy class="size-4" />
                        </button>
                    </div>
                    <Field :label="t('Put leads in campaign')"
                        ><select v-model="form.webhook_campaign_id" class="input">
                            <option :value="null">{{ t('None') }}</option>
                            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select></Field
                    >
                </div>
                <div class="space-y-3 rounded-2xl border p-4">
                    <p class="font-medium text-ink">Google Ads</p>
                    <p class="text-xs text-muted">{{ t('Lead form → Webhook URL:') }}</p>
                    <div class="flex items-center gap-2 rounded-xl bg-gray-50 p-2 text-xs">
                        <code class="flex-1 truncate">{{ googleWebhook }}</code
                        ><button type="button" class="btn-ghost btn-sm" @click="copy(googleWebhook)">
                            <Copy class="size-4" />
                        </button>
                    </div>
                    <Field
                        :label="
                            settings.google_key_saved
                                ? t('Key (saved — paste only to change)')
                                : t('Key (type the same key in Google Ads)')
                        "
                        ><input v-model="form.google_lead_key" type="password" class="input" autocomplete="off"
                    /></Field>
                    <Field :label="t('Put leads in campaign')"
                        ><select v-model="form.google_campaign_id" class="input">
                            <option :value="null">{{ t('None') }}</option>
                            <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select></Field
                    >
                </div>
            </div>

            <div class="flex items-center gap-3 border-t pt-4">
                <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"
                    ><Bot class="size-5"
                /></span>
                <div>
                    <h2 class="text-lg">{{ t('AI call review') }}</h2>
                    <p class="text-sm text-muted">
                        {{
                            t(
                                'Every recorded call is turned into text, scored on the same 5 points and summarised in 2 lines.',
                            )
                        }}
                    </p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <label class="flex items-center gap-2 self-center text-sm"
                    ><input v-model="form.ai_scoring_enabled" type="checkbox" class="size-4 accent-brand" />
                    {{ t('Switch on AI review') }}</label
                >
                <Field
                    :label="
                        settings.deepgram_key_saved
                            ? t('Deepgram key (saved — paste only to change)')
                            : t('Deepgram key (speech to text)')
                    "
                    ><input v-model="form.deepgram_api_key" type="password" class="input" autocomplete="off"
                /></Field>
                <Field
                    :label="
                        settings.sarvam_key_saved
                            ? t('Sarvam key (saved — paste only to change)')
                            : t('Sarvam key (recordings in another language)')
                    "
                >
                    <input v-model="form.sarvam_api_key" type="password" class="input" autocomplete="off" />
                </Field>
                <Field
                    :label="
                        settings.anthropic_key_saved
                            ? t('Claude API key (saved — paste only to change)')
                            : t('Claude API key (scoring)')
                    "
                    ><input v-model="form.anthropic_api_key" type="password" class="input" autocomplete="off"
                /></Field>
            </div>
            <p class="text-xs text-muted">
                {{ t('Each provider bills you for what you use. Calls shorter than 20 seconds are skipped.') }}
            </p>
            <div class="flex justify-end">
                <button class="btn-primary" :disabled="form.processing">{{ t('Save settings') }}</button>
            </div>
        </form>
        <!-- Office hours + Facebook -->
        <form class="space-y-4 card p-6" @submit.prevent="form.put('/admin/settings', { preserveScroll: true })">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-xl bg-info-soft text-info"
                    ><Timer class="size-5"
                /></span>
                <div>
                    <h2 class="text-lg">{{ t('Office hours') }}</h2>
                    <p class="text-sm text-muted">{{ t('Used for productivity and idle time.') }}</p>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <Field :label="t('Start')" :error="form.errors.work_start"
                    ><input v-model="form.work_start" type="time" class="input"
                /></Field>
                <Field :label="t('End')" :error="form.errors.work_end"
                    ><input v-model="form.work_end" type="time" class="input"
                /></Field>
                <Field :label="t('Lunch (min)')"
                    ><input v-model.number="form.lunch_minutes" type="number" min="0" class="input"
                /></Field>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <Field :label="t('Professional tax (₹ / month)')" :hint="t('0 if your state has none (e.g. Rajasthan)')"
                    ><input v-model.number="form.pt_amount" type="number" min="0" class="input"
                /></Field>
                <Field :label="t('PT when salary is at least (₹)')"
                    ><input v-model.number="form.pt_from" type="number" min="0" class="input"
                /></Field>
            </div>
            <Field :label="t('Operator')">
                <select v-model="form.operator" class="input">
                    <option v-for="o in operators" :key="o" :value="o">{{ o === 'vi' ? 'Vodafone Idea' : o }}</option>
                </select>
            </Field>

            <div class="flex items-center gap-3 border-t pt-4">
                <span class="grid size-10 place-items-center rounded-xl bg-info-soft text-info"
                    ><Megaphone class="size-5"
                /></span>
                <div>
                    <h2 class="text-lg">{{ t('Facebook lead forms') }}</h2>
                    <p class="text-sm text-muted">{{ t('New form leads come in and go to agents automatically.') }}</p>
                </div>
            </div>
            <div class="rounded-xl border bg-gray-50/60 p-3 text-xs">
                <p class="mb-1 font-medium text-ink">{{ t('Callback URL for your Facebook app') }}</p>
                <div class="flex items-center gap-2">
                    <code class="flex-1 truncate">{{ facebookWebhook }}</code
                    ><button type="button" class="btn-ghost btn-sm" @click="copy(facebookWebhook)">
                        <Copy class="size-4" />
                    </button>
                </div>
            </div>
            <Field :label="t('Verify token')" :hint="t('Type the same text in Facebook. Empty = we make one.')"
                ><input v-model="form.facebook_verify_token" class="input"
            /></Field>
            <Field
                :label="
                    settings.facebook_token_saved
                        ? t('Page access token (saved — paste only to change)')
                        : t('Page access token')
                "
                ><input v-model="form.facebook_page_token" type="password" class="input" autocomplete="off"
            /></Field>
            <Field
                :label="
                    settings.facebook_secret_saved ? t('App Secret (saved — paste only to change)') : t('App Secret')
                "
                :hint="t('From your Facebook app → Settings → Basic. Leads are refused without it.')"
                ><input v-model="form.facebook_app_secret" type="password" class="input" autocomplete="off"
            /></Field>
            <Field :label="t('Put Facebook leads in campaign')">
                <select v-model="form.facebook_campaign_id" class="input">
                    <option :value="null">{{ t('None') }}</option>
                    <option v-for="c in campaigns" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </Field>
            <button class="btn-primary w-full" :disabled="form.processing">{{ t('Save settings') }}</button>
        </form>

        <div class="space-y-6">
            <!-- DND -->
            <form
                class="space-y-3 card p-6"
                @submit.prevent="
                    dnd.post('/admin/settings/dnd', { preserveScroll: true, onSuccess: () => dnd.reset() })
                "
            >
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-brand-soft text-brand"
                        ><ShieldBan class="size-5"
                    /></span>
                    <div>
                        <h2 class="text-lg">{{ t('Do-not-call list') }}</h2>
                        <p class="text-sm text-muted">
                            {{ t(':count numbers. These are never given to agents.', { count: number(dndCount) }) }}
                        </p>
                    </div>
                </div>
                <textarea
                    v-model="dnd.numbers"
                    class="input"
                    rows="4"
                    :placeholder="t('Paste numbers, one per line or comma separated')"
                />
                <button class="btn-light w-full" :disabled="!dnd.numbers || dnd.processing">
                    {{ t('Add to list') }}
                </button>
            </form>

            <!-- Holidays -->
            <div class="space-y-3 card p-6">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-warn-soft text-warn"
                        ><CalendarDays class="size-5"
                    /></span>
                    <div>
                        <h2 class="text-lg">{{ t('Holidays') }}</h2>
                        <p class="text-sm text-muted">{{ t('No attendance expected on these days.') }}</p>
                    </div>
                </div>
                <form
                    class="flex gap-2"
                    @submit.prevent="
                        holiday.post('/admin/settings/holidays', {
                            preserveScroll: true,
                            onSuccess: () => holiday.reset(),
                        })
                    "
                >
                    <input v-model="holiday.date" type="date" class="input" required />
                    <input v-model="holiday.name" class="input" :placeholder="t('Diwali')" required />
                    <button class="btn-light shrink-0">{{ t('Add') }}</button>
                </form>
                <p v-if="holiday.errors.date" class="text-xs text-brand">{{ holiday.errors.date }}</p>
                <ul class="divide-y text-sm">
                    <li v-for="h in holidays" :key="h.id" class="flex items-center justify-between py-2">
                        <span
                            ><b class="font-medium text-ink">{{ h.name }}</b> · {{ date(h.date) }}</span
                        >
                        <button
                            class="btn-ghost p-1.5"
                            :aria-label="t('Remove')"
                            @click="router.delete(`/admin/settings/holidays/${h.id}`, { preserveScroll: true })"
                        >
                            <Trash2 class="size-4" />
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
