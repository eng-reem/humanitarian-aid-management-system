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
const props = defineProps<{
    cases: { data: any[]; meta: any };
    filters: Record<string, string>;
    options: { statuses: Option[]; categories: Option[]; sensitivities: Option[] };
    can: { create: boolean };
}>();
const { t, d } = useI18n();
const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    category: props.filters.category ?? '',
    sensitivity: props.filters.sensitivity ?? '',
    overdue: props.filters.overdue ?? '',
});
const apply = () => router.get('/feedback', form, { preserveState: true, replace: true });
const sensitivityTone: Record<string, string> = {
    normal: 'text-muted-foreground',
    sensitive: 'rounded bg-orange-100 px-1.5 text-orange-800 dark:bg-orange-900/40 dark:text-orange-200',
    restricted: 'rounded bg-red-100 px-1.5 text-red-800 dark:bg-red-900/40 dark:text-red-200',
};
</script>

<template>
    <Head :title="t('feedback.title')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.feedback'), href: '/feedback' }]">
        <PageHeader :title="t('feedback.title')">
            <Button v-if="options.sensitivities.length" variant="outline" as-child><a href="/exports/feedback">{{ t('export.csv') }}</a></Button>
            <Button v-if="can.create" as-child><Link href="/feedback/create">{{ t('feedback.new') }}</Link></Button>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="apply">
            <Input v-model="form.search" placeholder="CFM-GZ-…" dir="ltr" />
            <SelectInput
                v-model="form.status"
                :options="[{ value: 'open', label: t('feedback.open') }, ...options.statuses]"
                :placeholder="`${t('feedback.status')}: ${t('ui.all')}`"
            />
            <SelectInput v-model="form.category" :options="options.categories" :placeholder="`${t('feedback.category')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.sensitivity" :options="options.sensitivities" :placeholder="`${t('feedback.sensitivity')}: ${t('ui.all')}`" />
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.overdue" type="checkbox" true-value="1" false-value="" />
                {{ t('feedback.overdue_only') }}
            </label>
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('household.reference') }}</th>
                    <th>{{ t('feedback.category') }}</th>
                    <th>{{ t('feedback.priority') }}</th>
                    <th>{{ t('feedback.status') }}</th>
                    <th>{{ t('feedback.assignee') }}</th>
                    <th>{{ t('feedback.resolve_due') }}</th>
                </tr>
            </template>
            <tr v-for="c in cases.data" :key="c.id" class="hover:bg-muted/40">
                <td class="font-mono text-xs"><Link :href="`/feedback/${c.id}`" class="hover:underline">{{ c.reference }}</Link></td>
                <td>
                    {{ c.category_label }}
                    <div class="text-xs">
                        <span :class="sensitivityTone[c.sensitivity]">{{ c.sensitivity_label }}</span>
                        <span class="text-muted-foreground"> · {{ c.channel_label }}<template v-if="c.governorate_label"> · {{ c.governorate_label }}</template></span>
                    </div>
                </td>
                <td :class="c.priority === 'urgent' ? 'font-semibold text-red-600' : c.priority === 'high' ? 'text-orange-600' : ''">{{ c.priority_label }}</td>
                <td><StatusBadge :status="`f-${c.status}`" :label="c.status_label" /></td>
                <td class="text-sm">{{ c.assignee?.name ?? '—' }}</td>
                <td class="whitespace-nowrap text-sm">
                    <span :class="c.overdue ? 'font-semibold text-red-600' : ''">{{ d(c.resolve_due_at) }}</span>
                    <span v-if="c.overdue" class="ms-1 rounded bg-red-100 px-1 text-xs text-red-700 dark:bg-red-900/40 dark:text-red-200">{{ t('feedback.overdue') }}</span>
                </td>
            </tr>
            <tr v-if="!cases.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="cases.meta" />
    </AppLayout>
</template>
