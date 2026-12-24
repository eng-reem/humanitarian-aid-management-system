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
type Deadline = { grant_id: string; donor: string; reference: string; title: string; due_date: string; state: string };
const props = defineProps<{
    grants: { data: any[]; meta: any };
    filters: Record<string, string>;
    donors: Option[];
    deadlines: Deadline[];
    can: { manage: boolean; donors: boolean };
}>();
const { t, d, money } = useI18n();
const form = reactive({ search: props.filters.search ?? '', donor: props.filters.donor ?? '', status: props.filters.status ?? '' });
const statuses = ['pipeline', 'active', 'closed'].map((s) => ({ value: s, label: t(`grant.status.${s}`) }));
const apply = () => router.get('/grants', form, { preserveState: true, replace: true });
</script>

<template>
    <Head :title="t('nav.grants')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.grants'), href: '/grants' }]">
        <PageHeader :title="t('nav.grants')" :subtitle="t('grant.index_hint')">
            <Button variant="outline" as-child><Link href="/donors">{{ t('donor.title') }}</Link></Button>
            <Button v-if="can.manage" as-child><Link href="/grants/create">{{ t('grant.new') }}</Link></Button>
        </PageHeader>

        <section v-if="deadlines.length" class="mb-4 rounded-xl border bg-card p-4 text-sm">
            <h2 class="mb-2 font-medium">{{ t('grant.deadlines') }}</h2>
            <ul class="divide-y">
                <li v-for="r in deadlines" :key="`${r.grant_id}-${r.due_date}-${r.title}`" class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                    <span><Link :href="`/grants/${r.grant_id}`" class="font-mono text-xs hover:underline">{{ r.reference }}</Link> · {{ r.donor }} · {{ r.title }}</span>
                    <span class="flex items-center gap-2"><span class="tabular-nums">{{ d(r.due_date) }}</span><StatusBadge :status="r.state" :label="t(`grant.report_state.${r.state}`)" /></span>
                </li>
            </ul>
        </section>

        <form class="mb-4 grid gap-2 sm:grid-cols-4" @submit.prevent="apply">
            <Input v-model="form.search" :placeholder="t('ui.search')" />
            <SelectInput v-model="form.donor" :options="donors" :placeholder="`${t('grant.donor')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.status" :options="statuses" :placeholder="`${t('ui.status')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('grant.reference') }}</th>
                    <th>{{ t('grant.title') }}</th>
                    <th>{{ t('grant.amount') }}</th>
                    <th>{{ t('grant.allocated') }}</th>
                    <th>{{ t('grant.period') }}</th>
                    <th>{{ t('grant.next_report') }}</th>
                    <th>{{ t('ui.status') }}</th>
                </tr>
            </template>
            <tr v-for="g in grants.data" :key="g.id" class="hover:bg-muted/40">
                <td class="whitespace-nowrap font-mono text-xs"><Link :href="`/grants/${g.id}`" class="hover:underline">{{ g.donor_reference }}</Link></td>
                <td><Link :href="`/grants/${g.id}`" class="font-medium hover:underline">{{ g.title }}</Link><div class="text-xs text-muted-foreground">{{ g.donor?.name }} · {{ g.office?.name }}</div></td>
                <td class="whitespace-nowrap tabular-nums">{{ money(g.amount, g.currency) }}</td>
                <td class="min-w-28">
                    <div class="tabular-nums">{{ g.allocated_share }}%</div>
                    <div class="h-1.5 overflow-hidden rounded bg-muted"><div class="h-full bg-emerald-500" :style="{ width: `${g.allocated_share}%` }" /></div>
                </td>
                <td class="whitespace-nowrap text-xs">{{ d(g.start_date) }} – {{ d(g.end_date) }}</td>
                <td class="whitespace-nowrap text-xs">
                    <template v-if="g.next_report">{{ d(g.next_report.due_date) }} <StatusBadge :status="g.next_report.state" :label="t(`grant.report_state.${g.next_report.state}`)" /></template>
                    <span v-else class="text-muted-foreground">—</span>
                </td>
                <td><StatusBadge :status="g.status" :label="g.status_label" /></td>
            </tr>
            <tr v-if="!grants.data.length"><td colspan="7" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="grants.meta" />
    </AppLayout>
</template>
