<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ surveys: { data: any[]; links: any[]; total: number; from: number; to: number }; myPending: number }>();
const { t, n, d } = useI18n();
const pct = (v: number | null) => (v === null ? '—' : `${n(v)}%`);
</script>

<template>
    <Head :title="t('nav.monitoring')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.monitoring'), href: '/monitoring' }]">
        <PageHeader :title="t('nav.monitoring')" :subtitle="t('pdm.subtitle')" />
        <p v-if="myPending" class="mb-4 rounded-md bg-primary/10 px-3 py-2 text-sm">{{ t('pdm.my_pending', { count: n(myPending) }) }}</p>
        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('report.round') }}</th><th>{{ t('ui.status') }}</th>
                    <th class="text-end">{{ t('pdm.response_rate') }}</th><th class="text-end">{{ t('pdm.received_full') }}</th>
                    <th class="text-end">{{ t('pdm.satisfaction') }}</th><th class="text-end">{{ t('pdm.asked_to_pay') }}</th>
                </tr>
            </template>
            <tr v-for="s in surveys.data" :key="s.id">
                <td>
                    <Link :href="`/monitoring/${s.id}`" class="font-mono text-xs hover:underline">{{ s.distribution.code }}</Link>
                    <span class="block text-xs text-muted-foreground">{{ s.project }} · {{ s.distribution.modality }}</span>
                </td>
                <td class="text-xs">{{ t(`pdm.survey_status.${s.status}`) }}<span v-if="s.status === 'open'" class="block text-muted-foreground">{{ t('pdm.due') }} {{ d(s.due_date) }}</span></td>
                <td class="text-end tabular-nums"><span dir="ltr">{{ n(s.results.completed) }} / {{ n(s.results.sampled) }}</span> <span class="block text-xs text-muted-foreground">{{ pct(s.results.response_rate) }}</span></td>
                <td class="text-end tabular-nums">{{ pct(s.results.received_full) }}</td>
                <td class="text-end tabular-nums"><span dir="ltr">{{ s.results.satisfaction === null ? '—' : `${n(s.results.satisfaction)} / 5` }}</span></td>
                <td :class="['text-end tabular-nums', s.results.asked_to_pay ? 'font-semibold text-red-600' : '']">{{ n(s.results.asked_to_pay) }}</td>
            </tr>
            <tr v-if="!surveys.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('pdm.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="surveys" />
    </AppLayout>
</template>
