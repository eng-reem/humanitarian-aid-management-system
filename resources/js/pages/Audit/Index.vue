<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps<{ logs: { data: any[]; links: any[]; from: number; to: number; total: number }; filters: Record<string, string> }>();
const { t, dt } = useI18n();
const form = reactive({ action: props.filters.action ?? '', channel: props.filters.channel ?? '' });
const apply = () => router.get('/audit', form, { preserveState: true, replace: true });
</script>

<template>
    <Head :title="t('nav.audit')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.audit'), href: '/audit' }]">
        <PageHeader :title="t('nav.audit')" />
        <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <Input v-model="form.action" placeholder="household. / distribution. / project." dir="ltr" />
            <SelectInput v-model="form.channel" :options="[{ value: 'web', label: 'web' }, { value: 'api', label: 'api' }]" :placeholder="`${t('distribution.channel')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>
        <DataTable>
            <template #head>
                <tr><th>{{ t('audit.time') }}</th><th>{{ t('audit.user') }}</th><th>{{ t('audit.action') }}</th><th>{{ t('audit.subject') }}</th><th>{{ t('distribution.channel') }}</th><th>{{ t('audit.details') }}</th></tr>
            </template>
            <tr v-for="l in logs.data" :key="l.id">
                <td class="whitespace-nowrap">{{ dt(l.created_at) }}</td>
                <td>{{ l.user ?? '—' }}</td>
                <td class="font-mono text-xs">{{ l.action }}</td>
                <td class="font-mono text-xs">{{ l.subject }}</td>
                <td>{{ l.channel }}</td>
                <td dir="ltr" class="max-w-xs truncate text-start font-mono text-xs text-muted-foreground">{{ l.properties ? JSON.stringify(l.properties) : '' }}</td>
            </tr>
        </DataTable>
        <Pagination :meta="{ from: logs.from, to: logs.to, total: logs.total, links: logs.links }" />
    </AppLayout>
</template>
