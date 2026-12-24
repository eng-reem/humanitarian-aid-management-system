<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n, usePermissions } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps<{ households: { data: any[]; meta: any }; filters: Record<string, string>; governorates: { value: string; label: string }[]; can: { create: boolean } }>();
const { t, n } = useI18n();
const form = reactive({
    search: props.filters.search ?? '',
    governorate: props.filters.governorate ?? '',
    origin: props.filters.origin ?? '',
    displacement: props.filters.displacement ?? '',
    min_score: props.filters.min_score ?? '',
});
const { can: allowed } = usePermissions();
// Export uses the filters currently applied on the page.
const exportUrl = () => `/exports/households?${new URLSearchParams(props.filters as Record<string, string>).toString()}`;
const apply = () => router.get('/households', form, { preserveState: true, replace: true });
</script>

<template>
    <Head :title="t('nav.households')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.households'), href: '/households' }]">
        <PageHeader :title="t('nav.households')">
            <Button v-if="allowed('reports.export')" variant="outline" as-child><a :href="exportUrl()">{{ t('export.csv') }}</a></Button>
            <Button v-if="can.create" variant="outline" as-child><Link href="/households/import">{{ t('import.title') }}</Link></Button>
            <Button v-if="can.create" as-child><Link href="/households/create">{{ t('household.new') }}</Link></Button>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="apply">
            <Input v-model="form.search" :placeholder="t('household.search_hint')" />
            <SelectInput v-model="form.governorate" :options="governorates" :placeholder="`${t('household.current_governorate')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.origin" :options="governorates" :placeholder="`${t('household.origin_governorate')}: ${t('ui.all')}`" />
            <SelectInput
                v-model="form.displacement"
                :options="['displaced', 'resident'].map((s) => ({ value: s, label: t(`displacement.${s}`) }))"
                :placeholder="`${t('household.displacement_status')}: ${t('ui.all')}`"
            />
            <Input v-model="form.min_score" type="number" min="0" max="100" :placeholder="t('household.min_score')" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('household.reference') }}</th>
                    <th>{{ t('household.head') }}</th>
                    <th>{{ t('household.phone') }}</th>
                    <th>{{ t('household.current') }}</th>
                    <th>{{ t('household.origin') }}</th>
                    <th>{{ t('household.size') }}</th>
                    <th>{{ t('household.score') }}</th>
                </tr>
            </template>
            <tr v-for="h in households.data" :key="h.id" class="hover:bg-muted/40">
                <td class="font-mono text-xs"><Link :href="`/households/${h.id}`" class="hover:underline">{{ h.reference }}</Link></td>
                <td>
                    <Link :href="`/households/${h.id}`" class="hover:underline">{{ h.head_name }}</Link>
                    <span class="ms-1 text-xs text-muted-foreground">({{ t(`household.${h.head_gender}`) }}, {{ n(h.head_age) }})</span>
                </td>
                <td dir="ltr" class="text-start font-mono text-xs">{{ h.phone_masked ?? '—' }}</td>
                <td>
                    {{ h.current_locality_label }}
                    <div class="text-xs text-muted-foreground">
                        {{ h.current_governorate_label }}<span v-if="h.shelter_label"> · {{ h.shelter_label }}</span>
                    </div>
                </td>
                <td>
                    <span v-if="h.displacement_status === 'displaced'" class="rounded bg-amber-100 px-1 text-xs text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">{{ h.displacement_label }}</span>
                    <div class="text-xs text-muted-foreground">{{ h.district_label }}, {{ h.governorate_label }}</div>
                </td>
                <td class="tabular-nums">{{ n(h.size) }}</td>
                <td>
                    <div class="flex items-center gap-2">
                        <div class="h-1.5 w-16 overflow-hidden rounded-full bg-muted"><div class="h-full bg-amber-500" :style="{ width: `${h.vulnerability_score}%` }" /></div>
                        <span class="tabular-nums text-xs">{{ n(h.vulnerability_score) }}</span>
                    </div>
                </td>
            </tr>
            <tr v-if="!households.data.length"><td colspan="7" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="households.meta" />
    </AppLayout>
</template>
