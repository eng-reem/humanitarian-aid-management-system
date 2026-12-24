<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Option = { value: string; label: string };
const props = defineProps<{ distributions: { data: any[]; meta: any }; filters: Record<string, string>; options: { statuses: Option[]; modalities: Option[] } }>();
const { t, n, d } = useI18n();
const form = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '', modality: props.filters.modality ?? '' });
const apply = () => router.get('/distributions', form, { preserveState: true, replace: true });
const pct = (s: any) => (s?.recipients ? Math.round((s.received * 100) / s.recipients) : 0);
</script>

<template>
    <Head :title="t('nav.distributions')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.distributions'), href: '/distributions' }]">
        <PageHeader :title="t('nav.distributions')" />
        <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <Input v-model="form.search" :placeholder="t('ui.search')" />
            <SelectInput v-model="form.modality" :options="options.modalities" :placeholder="`${t('distribution.modality')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.status" :options="options.statuses" :placeholder="`${t('ui.status')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>
        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('project.code') }}</th>
                    <th>{{ t('distribution.title') }}</th>
                    <th>{{ t('distribution.modality') }}</th>
                    <th>{{ t('distribution.date') }}</th>
                    <th>{{ t('distribution.progress') }}</th>
                    <th>{{ t('ui.status') }}</th>
                </tr>
            </template>
            <tr v-for="x in distributions.data" :key="x.id" class="hover:bg-muted/40">
                <td class="whitespace-nowrap font-mono text-xs"><Link :href="`/distributions/${x.id}`" class="hover:underline">{{ x.code }}</Link></td>
                <td><Link :href="`/distributions/${x.id}`" class="hover:underline">{{ x.title }}</Link><div class="text-xs text-muted-foreground">{{ x.project?.code }} · {{ x.location }}</div></td>
                <td>{{ x.modality_label }}</td>
                <td class="whitespace-nowrap">{{ d(x.planned_date) }}</td>
                <td class="min-w-36">
                    <div class="mb-0.5 text-xs tabular-nums text-muted-foreground">{{ n(x.stats?.received) }} / {{ n(x.stats?.recipients) }}</div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-muted"><div class="h-full bg-emerald-500" :style="{ width: `${pct(x.stats)}%` }" /></div>
                </td>
                <td><StatusBadge :status="x.status" :label="x.status_label" /></td>
            </tr>
            <tr v-if="!distributions.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="distributions.meta" />
    </AppLayout>
</template>
