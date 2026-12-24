<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

type Item = { code: string; name: string; unit: string; low: number; balance: number };
const props = defineProps<{
    warehouse: { id: string; code: string; name: string; office: string; location: string; active: boolean };
    items: Item[];
    movements: { data: any[]; links: any[]; total: number; from: number; to: number };
    filters: Record<string, string>;
    can: { manage: boolean; export: boolean; edit: boolean };
}>();
const { t, n, dt } = useI18n();
const types = ['receipt', 'dispatch', 'return', 'loss', 'adjustment'];
const filter = reactive({ type: props.filters.type ?? '', item: props.filters.item ?? '' });
const apply = () => router.get(`/inventory/${props.warehouse.id}`, filter, { preserveState: true, replace: true });
const panel = ref<'' | 'receive' | 'writeoff'>('');
const receive = useForm({ item: props.items[0]?.code ?? '', quantity: '', reference: '', source: '', occurred_at: '' });
const writeoff = useForm({ item: props.items[0]?.code ?? '', type: 'loss', quantity: '', note: '' });
const done = () => (panel.value = '');
const submitReceive = () => receive.post(`/inventory/${props.warehouse.id}/receipts`, { preserveScroll: true, onSuccess: () => (receive.reset(), done()) });
const submitWriteoff = () => writeoff.post(`/inventory/${props.warehouse.id}/write-offs`, { preserveScroll: true, onSuccess: () => (writeoff.reset(), done()) });
const inputCls = 'rounded-md border bg-background px-2 py-1.5 text-sm';
</script>

<template>
    <Head :title="`${warehouse.code} · ${t('nav.inventory')}`" />
    <AppLayout :breadcrumbs="[{ title: t('nav.inventory'), href: '/inventory' }, { title: warehouse.code, href: `/inventory/${warehouse.id}` }]">
        <PageHeader :title="`${warehouse.code} · ${warehouse.name}`" :subtitle="`${warehouse.office} · ${warehouse.location}`">
            <Button v-if="can.manage" size="sm" @click="panel = panel === 'receive' ? '' : 'receive'">{{ t('stock.receive') }}</Button>
            <Button v-if="can.manage" size="sm" variant="outline" @click="panel = panel === 'writeoff' ? '' : 'writeoff'">{{ t('stock.write_off') }}</Button>
            <Button v-if="can.edit" size="sm" variant="outline" as-child><Link :href="`/inventory/${warehouse.id}/edit`">{{ t('ui.edit') }}</Link></Button>
            <Button v-if="can.export" size="sm" variant="outline" as-child><a :href="`/exports/inventory/${warehouse.id}`">{{ t('export.csv') }}</a></Button>
        </PageHeader>

        <p v-if="!warehouse.active" class="mb-3 rounded-md bg-muted px-3 py-2 text-sm">{{ t('warehouse.closed_hint') }}</p>
        <div class="mb-4 grid gap-3 sm:grid-cols-2">
            <div v-for="i in items" :key="i.code" class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">{{ i.name }}</p>
                <p :class="['text-3xl font-semibold tabular-nums', i.balance < i.low ? 'text-amber-600' : '']">{{ n(i.balance) }}</p>
                <p class="text-xs text-muted-foreground">{{ i.unit }} · {{ t('stock.low_threshold', { count: n(i.low) }) }}</p>
            </div>
        </div>

        <form v-if="panel === 'receive'" class="mb-4 grid gap-3 rounded-xl border bg-card p-4 text-sm sm:grid-cols-3" @submit.prevent="submitReceive">
            <p class="font-medium sm:col-span-3">{{ t('stock.receive') }}</p>
            <label class="grid gap-1">{{ t('stock.item') }}<select v-model="receive.item" :class="inputCls"><option v-for="i in items" :key="i.code" :value="i.code">{{ i.name }}</option></select></label>
            <label class="grid gap-1">{{ t('stock.quantity') }}<input v-model="receive.quantity" type="number" min="1" required :class="inputCls" /><span class="text-xs text-red-600">{{ receive.errors.quantity }}</span></label>
            <label class="grid gap-1">{{ t('stock.date') }}<input v-model="receive.occurred_at" type="date" :class="inputCls" /></label>
            <label class="grid gap-1">{{ t('stock.grn') }}<input v-model="receive.reference" required maxlength="60" :class="inputCls" /><span class="text-xs text-red-600">{{ receive.errors.reference }}</span></label>
            <label class="grid gap-1 sm:col-span-2">{{ t('stock.source') }}<input v-model="receive.source" required maxlength="120" :class="inputCls" /><span class="text-xs text-red-600">{{ receive.errors.source }}</span></label>
            <div class="sm:col-span-3"><Button type="submit" :disabled="receive.processing">{{ t('ui.save') }}</Button></div>
        </form>

        <form v-if="panel === 'writeoff'" class="mb-4 grid gap-3 rounded-xl border bg-card p-4 text-sm sm:grid-cols-3" @submit.prevent="submitWriteoff">
            <p class="font-medium sm:col-span-3">{{ t('stock.write_off') }}</p>
            <label class="grid gap-1">{{ t('stock.item') }}<select v-model="writeoff.item" :class="inputCls"><option v-for="i in items" :key="i.code" :value="i.code">{{ i.name }}</option></select></label>
            <label class="grid gap-1">{{ t('stock.type') }}
                <select v-model="writeoff.type" :class="inputCls"><option value="loss">{{ t('stock.type.loss') }}</option><option value="adjustment">{{ t('stock.type.adjustment') }}</option></select>
            </label>
            <label class="grid gap-1">{{ t('stock.quantity') }}<input v-model="writeoff.quantity" type="number" required :class="inputCls" />
                <span class="text-xs text-muted-foreground">{{ writeoff.type === 'loss' ? t('stock.loss_hint') : t('stock.adjustment_hint') }}</span>
                <span class="text-xs text-red-600">{{ writeoff.errors.quantity }}</span>
            </label>
            <label class="grid gap-1 sm:col-span-3">{{ t('stock.note') }}<textarea v-model="writeoff.note" required maxlength="500" rows="2" :class="inputCls" /><span class="text-xs text-red-600">{{ writeoff.errors.note }}</span></label>
            <div class="sm:col-span-3"><Button type="submit" :disabled="writeoff.processing">{{ t('ui.save') }}</Button></div>
        </form>

        <form class="mb-3 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <SelectInput v-model="filter.type" :options="types.map((v) => ({ value: v, label: t(`stock.type.${v}`) }))" :placeholder="`${t('stock.type')}: ${t('ui.all')}`" />
            <SelectInput v-model="filter.item" :options="items.map((i) => ({ value: i.code, label: i.name }))" :placeholder="`${t('stock.item')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('audit.time') }}</th>
                    <th>{{ t('stock.type') }}</th>
                    <th>{{ t('stock.item') }}</th>
                    <th class="text-end">{{ t('stock.quantity') }}</th>
                    <th>{{ t('stock.details') }}</th>
                    <th>{{ t('stock.by') }}</th>
                </tr>
            </template>
            <tr v-for="m in movements.data" :key="m.id">
                <td class="whitespace-nowrap text-xs">{{ dt(m.at) }}</td>
                <td>{{ m.type_label }}</td>
                <td>{{ m.item }}</td>
                <td dir="ltr" :class="['text-end font-medium tabular-nums', m.quantity < 0 ? 'text-red-600' : 'text-emerald-600']">{{ m.quantity > 0 ? '+' : '' }}{{ n(m.quantity) }}</td>
                <td class="text-xs">
                    <Link v-if="m.distribution" :href="`/distributions/${m.distribution.id}`" class="font-mono hover:underline">{{ m.distribution.code }}</Link>
                    <span v-if="m.reference" class="block font-mono text-muted-foreground">{{ m.reference }}</span>
                    <span v-if="m.type === 'return'" class="block text-muted-foreground">{{ t('stock.return_hint') }}</span>
                    <span v-if="m.source" class="block text-muted-foreground">{{ m.source }}</span>
                    <span v-if="m.note" class="block text-muted-foreground">{{ m.note }}</span>
                </td>
                <td class="text-xs">{{ m.by }}</td>
            </tr>
            <tr v-if="!movements.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="movements" />
    </AppLayout>
</template>
