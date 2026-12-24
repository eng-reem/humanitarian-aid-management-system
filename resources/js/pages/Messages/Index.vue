<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps<{
    messages: { data: any[]; links: any[]; total: number; from: number; to: number };
    filters: Record<string, string>;
    totals: Record<string, number>;
}>();
const { t, n, dt } = useI18n();
const form = reactive({ status: props.filters.status ?? '', template: props.filters.template ?? '', distribution: props.filters.distribution ?? '' });
const apply = () => router.get('/messages', form, { preserveState: true, replace: true });
const tone: Record<string, string> = {
    queued: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    sent: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
};
</script>

<template>
    <Head :title="t('nav.messages')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.messages'), href: '/messages' }]">
        <PageHeader :title="t('nav.messages')" :subtitle="t('sms.log_hint')">
            <span v-for="(count, status) in totals" :key="status" :class="['rounded-full px-2 py-0.5 text-xs', tone[status]]">
                {{ t(`sms.status.${status}`) }}: {{ n(count) }}
            </span>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <SelectInput
                v-model="form.template"
                :options="['notice', 'code'].map((v) => ({ value: v, label: t(`sms.template.${v}`) }))"
                :placeholder="`${t('ui.all')}`"
            />
            <SelectInput
                v-model="form.status"
                :options="['queued', 'sent', 'failed'].map((v) => ({ value: v, label: t(`sms.status.${v}`) }))"
                :placeholder="`${t('ui.status')}: ${t('ui.all')}`"
            />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('audit.time') }}</th>
                    <th>{{ t('household.reference') }}</th>
                    <th>{{ t('sms.phone') }}</th>
                    <th>{{ t('sms.body') }}</th>
                    <th>{{ t('ui.status') }}</th>
                </tr>
            </template>
            <tr v-for="m in messages.data" :key="m.id">
                <td class="whitespace-nowrap text-xs">{{ dt(m.created_at) }}</td>
                <td class="text-xs">
                    <Link v-if="m.household" :href="`/households/${m.household.id}`" class="font-mono hover:underline">{{ m.household.reference }}</Link>
                    <Link v-if="m.distribution" :href="`/distributions/${m.distribution.id}`" class="block font-mono text-muted-foreground hover:underline">{{
                        m.distribution.code
                    }}</Link>
                </td>
                <td dir="ltr" class="text-start font-mono text-xs">{{ m.phone }}</td>
                <td class="max-w-md text-sm">
                    <span class="me-1 rounded bg-muted px-1 text-xs">{{ m.template_label }}</span>{{ m.body }}
                </td>
                <td>
                    <span :class="['rounded-full px-2 py-0.5 text-xs', tone[m.status]]">{{ m.status_label }}</span>
                    <span v-if="m.error" class="block text-xs text-red-600">{{ m.error }}</span>
                </td>
            </tr>
            <tr v-if="!messages.data.length"><td colspan="5" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="messages" />
    </AppLayout>
</template>
