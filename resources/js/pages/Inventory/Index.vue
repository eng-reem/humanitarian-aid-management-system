<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

type Item = { code: string; name: string; unit: string; low: number; pipeline: number };
const props = defineProps<{
    items: Item[];
    canCreate: boolean;
    warehouses: { id: string; code: string; name: string; office: string; location: string; active: boolean; balances: Record<string, number> }[];
}>();
const { t, n } = useI18n();
const total = (code: string) => props.warehouses.reduce((s, w) => s + (w.balances[code] ?? 0), 0);
const lowCount = computed(() => props.warehouses.reduce((c, w) => c + props.items.filter((i) => w.active && (w.balances[i.code] ?? 0) < i.low).length, 0));
</script>

<template>
    <Head :title="t('nav.inventory')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.inventory'), href: '/inventory' }]">
        <PageHeader :title="t('nav.inventory')" :subtitle="t('stock.subtitle')">
            <Button v-if="canCreate" as-child><Link href="/inventory/warehouses/create">{{ t('warehouse.new') }}</Link></Button>
        </PageHeader>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <div v-for="i in items" :key="i.code" class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">{{ i.name }}</p>
                <p class="text-2xl font-semibold tabular-nums">{{ n(total(i.code)) }} <span class="text-sm font-normal text-muted-foreground">{{ i.unit }}</span></p>
                <p class="mt-1 text-xs" :class="i.pipeline > total(i.code) ? 'text-red-600' : 'text-muted-foreground'">
                    {{ t('stock.pipeline', { count: n(i.pipeline) }) }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">{{ t('stock.low_lines') }}</p>
                <p :class="['text-2xl font-semibold tabular-nums', lowCount ? 'text-amber-600' : 'text-emerald-600']">{{ n(lowCount) }}</p>
            </div>
        </div>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('stock.warehouse') }}</th>
                    <th>{{ t('stock.location') }}</th>
                    <th v-for="i in items" :key="i.code" class="text-end">{{ i.name }}</th>
                </tr>
            </template>
            <tr v-for="w in warehouses" :key="w.id" :class="!w.active && 'opacity-60'">
                <td>
                    <Link :href="`/inventory/${w.id}`" class="font-medium hover:underline">{{ w.code }} · {{ w.name }}</Link>
                    <span class="block text-xs text-muted-foreground">{{ w.office }}<template v-if="!w.active"> · {{ t('warehouse.closed') }}</template></span>
                </td>
                <td class="text-xs">{{ w.location }}</td>
                <td v-for="i in items" :key="i.code" class="text-end tabular-nums">
                    {{ n(w.balances[i.code] ?? 0) }}
                    <span v-if="w.active && (w.balances[i.code] ?? 0) < i.low" class="ms-1 rounded bg-amber-100 px-1 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{{ t('stock.low') }}</span>
                </td>
            </tr>
            <tr v-if="!warehouses.length"><td :colspan="2 + items.length" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
    </AppLayout>
</template>
