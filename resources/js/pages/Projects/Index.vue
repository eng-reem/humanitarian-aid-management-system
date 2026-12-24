<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n, usePermissions } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Option = { value: string | number; label: string };
const props = defineProps<{
    projects: { data: any[]; meta: any };
    filters: Record<string, string>;
    options: { statuses: Option[]; sectors: Option[]; offices: Option[]; donors: Option[] };
}>();
const { t, n, d } = useI18n();
const { can } = usePermissions();
const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    sector: props.filters.sector ?? '',
    donor: props.filters.donor ?? '',
});
const apply = () => router.get('/projects', form, { preserveState: true, replace: true });
</script>

<template>
    <Head :title="t('nav.projects')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.projects'), href: '/projects' }]">
        <PageHeader :title="t('nav.projects')">
            <Button v-if="can('projects.create')" as-child><Link href="/projects/create">{{ t('project.new') }}</Link></Button>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-5" @submit.prevent="apply">
            <Input v-model="form.search" :placeholder="t('ui.search')" />
            <SelectInput v-model="form.status" :options="options.statuses" :placeholder="`${t('ui.status')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.sector" :options="options.sectors" :placeholder="`${t('project.sector')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.donor" :options="options.donors" :placeholder="`${t('grant.donor')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('project.code') }}</th>
                    <th>{{ t('project.name') }}</th>
                    <th>{{ t('project.sector') }}</th>
                    <th>{{ t('project.office') }}</th>
                    <th>{{ t('project.start') }} – {{ t('project.end') }}</th>
                    <th>{{ t('project.households') }}</th>
                    <th>{{ t('ui.status') }}</th>
                </tr>
            </template>
            <tr v-for="p in projects.data" :key="p.id" class="hover:bg-muted/40">
                <td class="whitespace-nowrap font-mono text-xs"><Link :href="`/projects/${p.id}`" class="hover:underline">{{ p.code }}</Link></td>
                <td><Link :href="`/projects/${p.id}`" class="font-medium hover:underline">{{ p.name }}</Link><div class="text-xs text-muted-foreground">{{ p.donor_name }}</div></td>
                <td>{{ p.sector_label }}</td>
                <td>{{ p.office?.name }}</td>
                <td class="whitespace-nowrap">{{ d(p.start_date) }} – {{ d(p.end_date) }}</td>
                <td class="tabular-nums">{{ n(p.households_enrolled) }}</td>
                <td><StatusBadge :status="p.status" :label="p.status_label" /></td>
            </tr>
            <tr v-if="!projects.data.length"><td colspan="7" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="projects.meta" />
    </AppLayout>
</template>
