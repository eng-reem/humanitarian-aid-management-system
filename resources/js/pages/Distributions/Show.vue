<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatCard from '@/components/shared/StatCard.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    distribution: { data: any };
    recipients: { data: any[]; meta: any };
    filters: Record<string, string>;
    governorates: { value: string; label: string }[];
    movedAway: number;
    coordination: boolean;
    can: { manage: boolean; lifecycle: boolean; record: boolean; offline: boolean; vouchers: boolean; sms: boolean; resend: boolean };
    sms: Record<string, Record<string, number>>;
    pdm: { survey: string | null; can_create: boolean };
    stock: null | {
        item: string; required: number; dispatched: number; delivered: number; missing: number;
        warehouse: { id: string; code: string; name: string } | null;
        options: { value: string; label: string; balance: number }[];
        can_dispatch: boolean;
    };
}>();
const { t, n, d, dt, money } = useI18n();
const x = computed(() => props.distribution.data);
const filter = reactive({ status: props.filters.status ?? '', search: props.filters.search ?? '' });
const minScore = ref(0);
const targetGovernorate = ref('');
const skipPartner = ref(true);
const apply = () => router.get(`/distributions/${x.value.id}`, filter, { preserveState: true, replace: true, preserveScroll: true });
const pct = computed(() => (x.value.stats?.recipients ? Math.round((x.value.stats.received * 100) / x.value.stats.recipients) : 0));
const entitlement = computed(() =>
    x.value.cash ? money(x.value.cash.amount, x.value.cash.currency) : `${n(x.value.items_per_household)} ${t('distribution.parcels')}`,
);

const dispatchForm = reactive({ warehouse: props.stock?.warehouse?.id ?? props.stock?.options[0]?.value ?? '', quantity: '' as string | number, reference: '' });
const chosenBalance = computed(() => props.stock?.options.find((o) => o.value === dispatchForm.warehouse)?.balance ?? 0);
const sendStock = () =>
    router.post(`/distributions/${x.value.id}/dispatch`, { ...dispatchForm, quantity: dispatchForm.quantity || null }, { preserveScroll: true, onSuccess: () => (dispatchForm.quantity = '') });
const post = (url: string, data: Record<string, unknown> = {}) => router.post(url, data, { preserveScroll: true });
const generate = () => confirm(t('ui.confirm')) && post(`/distributions/${x.value.id}/generate-list`, { min_score: minScore.value, governorate: targetGovernorate.value || null, skip_partner_assisted: props.coordination && skipPartner.value });
const transition = (name: string) => {
    if (name === 'cancel') {
        const reason = prompt(t('ui.reason'));
        if (reason) post(`/distributions/${x.value.id}/cancel`, { reason });
        return;
    }
    if (confirm(name === 'close' ? t('distribution.close_hint') : t('ui.confirm'))) post(`/distributions/${x.value.id}/${name}`);
};
const sendSms = (template: string) => confirm(t('sms.confirm_bulk')) && post(`/distributions/${x.value.id}/sms`, { template });
const resendCode = (id: string) => confirm(t('ui.confirm')) && post(`/distributions/${x.value.id}/recipients/${id}/sms`);
const markReceived = (id: string, proxy = false) => {
    const proxy_name = proxy ? prompt(t('distribution.proxy')) : null;
    if (proxy && !proxy_name) return;
    post(`/distributions/${x.value.id}/recipients/${id}/receipt`, { proxy_name });
};
</script>

<template>
    <Head :title="x.title" />
    <AppLayout
        :breadcrumbs="[
            { title: t('nav.distributions'), href: '/distributions' },
            { title: x.code, href: `/distributions/${x.id}` },
        ]"
    >
        <PageHeader :title="x.title" :subtitle="`${x.code} · ${x.project?.code} — ${x.project?.name}`">
            <StatusBadge :status="x.status" :label="x.status_label" />
            <Button v-if="can.manage && x.stats?.recipients" size="sm" variant="outline" as-child><a :href="`/exports/distributions/${x.id}/recipients`">{{ t('export.csv') }}</a></Button>
            <Button v-if="pdm.survey" size="sm" variant="outline" as-child><Link :href="`/monitoring/${pdm.survey}`">{{ t('pdm.title') }}</Link></Button>
            <Button v-else-if="pdm.can_create && x.stats?.received" size="sm" variant="outline" @click="confirm(t('pdm.create_confirm')) && post(`/distributions/${x.id}/pdm`)">{{ t('pdm.create') }}</Button>
            <Button v-if="can.sms && x.stats?.recipients" size="sm" variant="outline" @click="sendSms('notice')">{{ t('sms.send_notice') }}</Button>
            <Button v-if="can.sms && x.modality === 'cash' && x.stats?.recipients" size="sm" variant="outline" @click="sendSms('code')">{{ t('sms.send_codes') }}</Button>
            <Button v-if="can.vouchers" size="sm" variant="outline" as-child><Link :href="`/distributions/${x.id}/vouchers`">{{ t('distribution.vouchers') }}</Link></Button>
            <Button v-if="can.offline" size="sm" variant="outline" as="a" :href="`/distributions/${x.id}/offline`">{{ t('offline.title') }}</Button>
            <Button v-if="can.record" size="sm" variant="outline" as-child><Link :href="`/distributions/${x.id}/redeem`">{{ t('distribution.redeem') }}</Link></Button>
            <Button v-if="can.lifecycle && x.status === 'planned'" size="sm" @click="transition('start')">{{ t('distribution.start') }}</Button>
            <Button v-if="can.lifecycle && x.status === 'in_progress'" size="sm" @click="transition('close')">{{ t('distribution.close') }}</Button>
            <Button v-if="can.lifecycle && ['draft', 'planned'].includes(x.status)" size="sm" variant="destructive" @click="transition('cancel')">{{ t('distribution.cancel') }}</Button>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <StatCard :label="t('distribution.modality')" :value="x.modality_label" :hint="`${d(x.planned_date)} · ${x.location}${x.target_area ? ` · ${x.target_area}` : ''}`" />
            <StatCard :label="t('distribution.entitlement')" :value="entitlement" :hint="x.codes_expire_at ? `${t('distribution.expires')}: ${d(x.codes_expire_at)}` : undefined" />
            <StatCard :label="t('distribution.recipients')" :value="n(x.stats?.recipients)" />
            <StatCard :label="t('distribution.received')" :value="`${n(x.stats?.received)} (${n(pct)}%)`" />
            <StatCard :label="t('distribution.absent')" :value="n(x.stats?.absent)" />
        </div>

        <section v-if="stock" class="mt-4 rounded-xl border bg-card p-4 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ t('stock.panel') }} · {{ stock.item }}</h2>
                <Link v-if="stock.warehouse" :href="`/inventory/${stock.warehouse.id}`" class="text-primary hover:underline">{{ stock.warehouse.code }} · {{ stock.warehouse.name }}</Link>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div><p class="text-xs text-muted-foreground">{{ t('stock.required') }}</p><p class="text-lg font-semibold tabular-nums">{{ n(stock.required) }}</p></div>
                <div><p class="text-xs text-muted-foreground">{{ t('stock.dispatched_label') }}</p><p class="text-lg font-semibold tabular-nums">{{ n(stock.dispatched) }}</p></div>
                <div><p class="text-xs text-muted-foreground">{{ t('stock.delivered') }}</p><p class="text-lg font-semibold tabular-nums">{{ n(stock.delivered) }}</p></div>
                <div>
                    <p class="text-xs text-muted-foreground">{{ t('stock.missing') }}</p>
                    <p :class="['text-lg font-semibold tabular-nums', stock.missing ? 'text-amber-600' : 'text-emerald-600']">{{ n(stock.missing) }}</p>
                </div>
            </div>
            <p v-if="stock.missing && ['planned', 'in_progress'].includes(x.status)" class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ t('stock.missing_hint') }}</p>
            <form v-if="stock.can_dispatch && stock.options.length" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="sendStock">
                <label class="grid gap-1 text-xs">{{ t('stock.warehouse') }}
                    <select v-model="dispatchForm.warehouse" :disabled="!!stock.warehouse" class="rounded-md border bg-background px-2 py-1.5 text-sm">
                        <option v-for="o in stock.options" :key="o.value" :value="o.value">{{ o.label }} ({{ t('stock.balance') }}: {{ n(o.balance) }})</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs">{{ t('stock.quantity') }}
                    <input v-model="dispatchForm.quantity" type="number" min="1" :placeholder="String(stock.missing || '')" class="w-28 rounded-md border bg-background px-2 py-1.5 text-sm" />
                </label>
                <label class="grid gap-1 text-xs">{{ t('stock.waybill') }}
                    <input v-model="dispatchForm.reference" maxlength="60" class="w-36 rounded-md border bg-background px-2 py-1.5 text-sm" />
                </label>
                <Button size="sm" type="submit" :disabled="!chosenBalance">{{ t('stock.dispatch') }}</Button>
            </form>
        </section>

        <div v-if="Object.keys(sms).length" class="mt-3 flex flex-wrap gap-3 text-xs text-muted-foreground">
            <span v-for="(counts, template) in sms" :key="template" class="rounded-md border px-2 py-1">
                {{ t(`sms.template.${template}`) }}:
                <template v-for="(count, status) in counts" :key="status"> {{ t(`sms.status.${status}`) }} {{ n(count) }} </template>
            </span>
            <Link v-if="can.manage" :href="`/messages?distribution=${x.id}`" class="py-1 text-primary hover:underline">{{ t('nav.messages') }}</Link>
        </div>

        <p v-if="movedAway" class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            {{ t('distribution.moved_away', { count: n(movedAway) }) }}
        </p>

        <div v-if="can.manage && ['draft', 'planned'].includes(x.status)" class="mt-4 flex flex-wrap items-end gap-2 rounded-xl border border-dashed p-4">
            <label class="grid gap-1 text-sm">
                <span>{{ t('household.min_score') }}</span>
                <Input v-model="minScore" type="number" min="0" max="100" class="w-28" />
            </label>
            <p v-if="x.target_area" class="self-center text-sm">{{ t('distribution.area_lists', { area: x.target_area }) }}</p>
            <label v-else class="grid gap-1 text-sm">
                <span>{{ t('distribution.target_governorate') }}</span>
                <SelectInput v-model="targetGovernorate" :options="governorates" :placeholder="t('ui.all')" class="w-56" />
            </label>
            <label v-if="coordination" class="flex items-center gap-1.5 self-center text-sm">
                <input v-model="skipPartner" type="checkbox" class="size-4" /> {{ t('coord.skip_option') }}
            </label>
            <Button @click="generate">{{ x.status === 'draft' ? t('distribution.generate') : t('distribution.regenerate') }}</Button>
        </div>

        <form class="mb-3 mt-6 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <Input v-model="filter.search" :placeholder="t('household.reference')" />
            <SelectInput
                v-model="filter.status"
                :options="['listed', 'received', 'absent'].map((s) => ({ value: s, label: t(`recipient.${s}`) }))"
                :placeholder="`${t('ui.status')}: ${t('ui.all')}`"
            />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>
        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('household.reference') }}</th>
                    <th>{{ t('household.head') }}</th>
                    <th>{{ t('household.current') }}</th>
                    <th>{{ t('household.size') }}</th>
                    <th>{{ t('ui.status') }}</th>
                    <th>{{ t('audit.time') }}</th>
                    <th>{{ t('distribution.channel') }}</th>
                    <th v-if="can.record || can.resend">{{ t('ui.actions') }}</th>
                </tr>
            </template>
            <tr v-for="r in recipients.data" :key="r.id">
                <td class="font-mono text-xs"><Link :href="`/households/${r.household.id}`" class="hover:underline">{{ r.household.reference }}</Link></td>
                <td>{{ r.household.head_name }}<span v-if="r.proxy_name" class="block text-xs text-muted-foreground">{{ t('distribution.proxy') }}: {{ r.proxy_name }}</span></td>
                <td class="text-xs">{{ r.household.current_location }}<span v-if="r.household.displaced" class="ms-1 rounded bg-amber-100 px-1 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{{ t('displacement.displaced') }}</span></td>
                <td class="tabular-nums">{{ n(r.household.size) }}</td>
                <td><StatusBadge :status="r.status" :label="r.status_label" /></td>
                <td class="whitespace-nowrap">{{ dt(r.received_at) }} <span v-if="r.received_by" class="block text-xs text-muted-foreground">{{ r.received_by }}</span></td>
                <td>{{ r.receipt_channel ?? '—' }}</td>
                <td v-if="can.record || can.resend" class="whitespace-nowrap">
                    <template v-if="can.record && r.status === 'listed' && x.modality !== 'cash'">
                        <Button size="sm" @click="markReceived(r.id)">{{ t('distribution.mark_received') }}</Button>
                        <Button size="sm" variant="ghost" @click="markReceived(r.id, true)">{{ t('distribution.proxy') }}</Button>
                    </template>
                    <Button v-if="can.resend && r.status === 'listed'" size="sm" variant="ghost" @click="resendCode(r.id)">{{ t('sms.resend_code') }}</Button>
                </td>
            </tr>
            <tr v-if="!recipients.data.length"><td colspan="7" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="recipients.meta" />
    </AppLayout>
</template>
