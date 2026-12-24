<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Option = { value: string; label: string };
type Allocation = { project_id: string; code: string; name: string; status: string; status_label: string; amount: number; shekels: number; visible: boolean };
type Report = { id: string; type: string; type_label: string; title: string; due_date: string; state: string; submitted_at: string | null; submitted_by: string | null };
const props = defineProps<{
    grant: any;
    allocations: Allocation[];
    reports: Report[];
    projects: Option[];
    reportTypes: Option[];
    can: { manage: boolean };
}>();
const { t, d, dt, money } = useI18n();
const g = props.grant;
const open = g.status !== 'closed';

const allocForm = useForm({ project_id: '', amount: '' as string | number });
const editAllocation = (a: Allocation) => {
    allocForm.project_id = a.project_id;
    allocForm.amount = a.amount;
};
const saveAllocation = () => allocForm.post(`/grants/${g.id}/allocations`, { preserveScroll: true, onSuccess: () => allocForm.reset() });
const removeAllocation = (a: Allocation) => {
    if (confirm(t('grant.remove_allocation_confirm', { project: a.code }))) router.delete(`/grants/${g.id}/allocations/${a.project_id}`, { preserveScroll: true });
};

const addingReport = ref(false);
const reportForm = useForm({ type: 'combined', title: '', due_date: '' });
const saveReport = () => reportForm.post(`/grants/${g.id}/reports`, { preserveScroll: true, onSuccess: () => { reportForm.reset(); addingReport.value = false; } });
const submitReport = (r: Report) => confirm(t('grant.submit_report_confirm', { title: r.title })) && router.post(`/grant-reports/${r.id}/submit`, {}, { preserveScroll: true });
const removeReport = (r: Report) => confirm(t('ui.confirm')) && router.delete(`/grant-reports/${r.id}`, { preserveScroll: true });
</script>

<template>
    <Head :title="g.donor_reference" />
    <AppLayout :breadcrumbs="[{ title: t('nav.grants'), href: '/grants' }, { title: g.donor_reference, href: `/grants/${g.id}` }]">
        <PageHeader :title="g.title" :subtitle="`${g.donor?.name} · ${g.donor_reference}`">
            <StatusBadge :status="g.status" :label="g.status_label" />
            <Button v-if="can.manage" size="sm" variant="outline" as-child><Link :href="`/grants/${g.id}/edit`">{{ t('ui.edit') }}</Link></Button>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-3">
            <dl class="grid grid-cols-2 gap-3 rounded-xl border bg-card p-4 text-sm lg:col-span-2">
                <div><dt class="text-muted-foreground">{{ t('grant.amount') }}</dt><dd class="tabular-nums">{{ money(g.amount, g.currency) }}<span v-if="g.currency !== 'ILS'" class="text-xs text-muted-foreground"> ≈ {{ money(g.amount_ils) }} ({{ g.exchange_rate }})</span></dd></div>
                <div><dt class="text-muted-foreground">{{ t('grant.office') }}</dt><dd>{{ g.office?.name }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.start') }}</dt><dd>{{ d(g.start_date) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.end') }}</dt><dd>{{ d(g.end_date) }}</dd></div>
                <div class="col-span-2"><dt class="text-muted-foreground">{{ t('grant.conditions') }}</dt><dd class="whitespace-pre-line">{{ g.conditions || '—' }}</dd></div>
            </dl>
            <div class="rounded-xl border bg-card p-4 text-sm">
                <h2 class="mb-2 font-medium">{{ t('grant.allocated') }}</h2>
                <div class="mb-1 flex justify-between"><span>{{ t('grant.allocated') }}</span><span class="tabular-nums">{{ money(g.allocated, g.currency) }}</span></div>
                <div class="mb-2 flex justify-between"><span>{{ t('grant.available') }}</span><span class="font-medium tabular-nums">{{ money(g.available, g.currency) }}</span></div>
                <div class="h-2 overflow-hidden rounded bg-muted"><div class="h-full bg-emerald-500" :style="{ width: `${g.allocated_share}%` }" /></div>
                <p class="mt-1 text-xs text-muted-foreground">{{ g.allocated_share }}%</p>
            </div>
        </div>

        <section class="mt-6 rounded-xl border bg-card p-4 text-sm">
            <h2 class="mb-3 font-medium">{{ t('grant.allocations') }}</h2>
            <table v-if="allocations.length" class="mb-3 w-full">
                <thead class="text-xs text-muted-foreground"><tr><th class="py-1 text-start font-normal">{{ t('project.code') }}</th><th class="text-start font-normal">{{ t('project.name') }}</th><th class="text-start font-normal">{{ t('ui.status') }}</th><th class="text-end font-normal">{{ t('grant.amount') }}</th><th v-if="can.manage && open" /></tr></thead>
                <tbody>
                    <tr v-for="a in allocations" :key="a.project_id" class="border-t">
                        <td class="py-1.5 font-mono text-xs"><Link v-if="a.visible" :href="`/projects/${a.project_id}`" class="hover:underline">{{ a.code }}</Link><span v-else>{{ a.code }}</span></td>
                        <td>{{ a.name }}</td>
                        <td><StatusBadge :status="a.status" :label="a.status_label" /></td>
                        <td class="text-end tabular-nums">{{ money(a.amount, g.currency) }}<div v-if="g.currency !== 'ILS'" class="text-xs text-muted-foreground">≈ {{ money(a.shekels) }}</div></td>
                        <td v-if="can.manage && open" class="whitespace-nowrap text-end">
                            <template v-if="a.visible && !['closed', 'cancelled'].includes(a.status)">
                                <Button size="sm" variant="ghost" @click="editAllocation(a)">{{ t('ui.edit') }}</Button>
                                <Button size="sm" variant="ghost" class="text-red-600" @click="removeAllocation(a)">{{ t('ui.remove') }}</Button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="mb-3 text-muted-foreground">{{ t('grant.no_allocations') }}</p>
            <form v-if="can.manage && open && projects.length" class="grid gap-2 sm:grid-cols-[2fr_1fr_auto] sm:items-end" @submit.prevent="saveAllocation">
                <Field :label="t('grant.project')" :error="allocForm.errors.project_id"><SelectInput v-model="allocForm.project_id" :options="projects" required /></Field>
                <Field :label="`${t('grant.amount')} (${g.currency})`" :error="allocForm.errors.amount" :hint="`${t('grant.available')}: ${money(g.available, g.currency)}`">
                    <Input v-model="allocForm.amount" type="number" min="0.01" step="0.01" required />
                </Field>
                <Button type="submit" :disabled="allocForm.processing" class="sm:mb-6">{{ t('grant.allocate') }}</Button>
            </form>
        </section>

        <section class="mt-6 rounded-xl border bg-card p-4 text-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-medium">{{ t('grant.reports') }}</h2>
                <Button v-if="can.manage && open && !addingReport" size="sm" variant="outline" @click="addingReport = true">{{ t('grant.add_report') }}</Button>
            </div>
            <form v-if="addingReport" class="mb-3 grid gap-2 sm:grid-cols-4 sm:items-end" @submit.prevent="saveReport">
                <Field :label="t('grant.report_type_label')" :error="reportForm.errors.type"><SelectInput v-model="reportForm.type" :options="reportTypes" required /></Field>
                <Field :label="t('grant.report_title')" :error="reportForm.errors.title"><Input v-model="reportForm.title" required maxlength="150" /></Field>
                <Field :label="t('grant.due_date')" :error="reportForm.errors.due_date"><Input v-model="reportForm.due_date" type="date" required /></Field>
                <div class="flex gap-2 sm:mb-6">
                    <Button type="submit" size="sm" :disabled="reportForm.processing">{{ t('ui.save') }}</Button>
                    <Button type="button" size="sm" variant="outline" @click="addingReport = false">{{ t('ui.cancel') }}</Button>
                </div>
            </form>
            <table v-if="reports.length" class="w-full">
                <thead class="text-xs text-muted-foreground"><tr><th class="py-1 text-start font-normal">{{ t('grant.report_title') }}</th><th class="text-start font-normal">{{ t('grant.report_type_label') }}</th><th class="text-start font-normal">{{ t('grant.due_date') }}</th><th class="text-start font-normal">{{ t('ui.status') }}</th><th /></tr></thead>
                <tbody>
                    <tr v-for="r in reports" :key="r.id" class="border-t">
                        <td class="py-1.5">{{ r.title }}</td>
                        <td>{{ r.type_label }}</td>
                        <td class="tabular-nums">{{ d(r.due_date) }}</td>
                        <td>
                            <StatusBadge :status="r.state" :label="t(`grant.report_state.${r.state}`)" />
                            <div v-if="r.submitted_at" class="text-xs text-muted-foreground">{{ dt(r.submitted_at) }} · {{ r.submitted_by }}</div>
                        </td>
                        <td class="whitespace-nowrap text-end">
                            <template v-if="can.manage && !r.submitted_at">
                                <Button size="sm" variant="ghost" @click="submitReport(r)">{{ t('grant.mark_submitted') }}</Button>
                                <Button size="sm" variant="ghost" class="text-red-600" @click="removeReport(r)">{{ t('ui.remove') }}</Button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="text-muted-foreground">{{ t('grant.no_reports') }}</p>
        </section>
    </AppLayout>
</template>
