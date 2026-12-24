<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

const props = defineProps<{
    enrolments: { data: any[]; meta: any };
    filters: { status: string; project: string | null };
    statuses: { value: string; label: string }[];
    projects: { ulid: string; code: string; name: string }[];
    can: { verify: boolean; decide: boolean };
    currentUserName: string;
}>();
const { t, n } = useI18n();
const form = reactive({ status: props.filters.status, project: props.filters.project ?? '' });
const apply = () => router.get('/enrolments', form, { preserveState: true, replace: true });

const verify = (id: string, verified: boolean) => router.post(`/enrolments/${id}/verify`, { verified }, { preserveScroll: true });
const decide = (id: string, eligible: boolean) => {
    const note = eligible ? null : prompt(t('ui.reason'));
    if (!eligible && !note) return;
    router.post(`/enrolments/${id}/decide`, { eligible, note }, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('enrolment.title')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.enrolments'), href: '/enrolments' }]">
        <PageHeader :title="t('enrolment.title')" :subtitle="t('enrolment.two_step')" />

        <form class="mb-4 grid gap-2 sm:grid-cols-3" @submit.prevent="apply">
            <SelectInput v-model="form.status" :options="[{ value: 'all', label: t('ui.all') }, ...statuses]" />
            <SelectInput v-model="form.project" :options="projects.map((p) => ({ value: p.ulid, label: `${p.code} — ${p.name}` }))" :placeholder="`${t('nav.projects')}: ${t('ui.all')}`" />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('household.reference') }}</th>
                    <th>{{ t('household.head') }}</th>
                    <th>{{ t('household.score') }}</th>
                    <th>{{ t('nav.projects') }}</th>
                    <th>{{ t('ui.status') }}</th>
                    <th>{{ t('enrolment.verified_by') }}</th>
                    <th>{{ t('ui.actions') }}</th>
                </tr>
            </template>
            <tr v-for="e in enrolments.data" :key="e.id">
                <td class="font-mono text-xs"><Link :href="`/households/${e.household.id}`" class="hover:underline">{{ e.household.reference }}</Link></td>
                <td>{{ e.household.head_name }} <span class="text-xs text-muted-foreground">({{ n(e.household.size) }})</span></td>
                <td class="tabular-nums">{{ n(e.household.vulnerability_score) }}</td>
                <td class="whitespace-nowrap">{{ e.project.code }}</td>
                <td><StatusBadge :status="e.status" :label="e.status_label" /></td>
                <td>{{ e.verified_by ?? '—' }}</td>
                <td class="whitespace-nowrap">
                    <div v-if="e.status === 'pending_verification' && can.verify" class="flex gap-1">
                        <Button size="sm" @click="verify(e.id, true)">{{ t('enrolment.verify') }}</Button>
                        <Button size="sm" variant="outline" @click="verify(e.id, false)">{{ t('enrolment.reject') }}</Button>
                    </div>
                    <template v-else-if="e.status === 'verified' && can.decide">
                        <span v-if="e.verified_by === currentUserName" class="text-xs text-muted-foreground">{{ t('enrolment.sod_hint') }}</span>
                        <div v-else class="flex gap-1">
                            <Button size="sm" @click="decide(e.id, true)">{{ t('enrolment.eligible_btn') }}</Button>
                            <Button size="sm" variant="destructive" @click="decide(e.id, false)">{{ t('enrolment.ineligible_btn') }}</Button>
                        </div>
                    </template>
                </td>
            </tr>
            <tr v-if="!enrolments.data.length"><td colspan="7" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="enrolments.meta" />
    </AppLayout>
</template>
