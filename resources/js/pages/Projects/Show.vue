<script setup lang="ts">
import FundingPanel from '@/components/shared/FundingPanel.vue';
import TargetsPanel from '@/components/shared/TargetsPanel.vue';
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import StatusBadge from '@/components/shared/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useI18n, usePermissions } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Input } from '@/components/ui/input';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    project: { data: any };
    distributions: { data: any[] };
    enrolmentStats: Record<string, number>;
    funding: any;
    targets: {
        items: any[];
        elapsed: number;
        values: Record<string, number>;
        catalogue: { value: string; label: string; type: string; unit: string | null }[];
        editable: boolean;
    };
    can: { report: boolean; update: boolean; transition: boolean; grants: boolean; createDistribution: boolean };
}>();
const { t, n, d, money } = useI18n();
const { can: has } = usePermissions();
const p = props.project.data;
const editingTargets = ref(false);
const targetForm = useForm({ targets: Object.fromEntries(props.targets.catalogue.map((c) => [c.value, props.targets.values[c.value] ?? null])) as Record<string, number | null> });
const saveTargets = () => targetForm.post(`/projects/${p.id}/targets`, { preserveScroll: true, onSuccess: () => (editingTargets.value = false) });

// Which permission each transition needs, to hide buttons the user cannot use.
const needs: Record<string, string> = { approve: 'projects.approve', cancel: 'projects.approve' };
const transition = (name: string) => {
    let reason: string | null = null;
    if (name === 'cancel') {
        reason = prompt(t('ui.reason'));
        if (!reason) return;
    } else if (!confirm(t('ui.confirm'))) return;
    router.post(`/projects/${p.id}/${name}`, { reason }, { preserveScroll: true });
};
</script>

<template>
    <Head :title="p.name" />
    <AppLayout :breadcrumbs="[{ title: t('nav.projects'), href: '/projects' }, { title: p.code, href: `/projects/${p.id}` }]">
        <PageHeader :title="p.name" :subtitle="`${p.code} · ${p.office?.name}`">
            <StatusBadge :status="p.status" :label="p.status_label" />
            <template v-if="can.transition">
                <Button
                    v-for="tr in p.available_transitions.filter((x: string) => has(needs[x] ?? 'projects.lifecycle'))"
                    :key="tr"
                    size="sm"
                    :variant="tr === 'cancel' ? 'destructive' : 'default'"
                    @click="transition(tr)"
                    >{{ t(`transition.${tr}`) }}</Button
                >
            </template>
            <Button v-if="can.report" size="sm" variant="outline" as-child><Link :href="`/projects/${p.id}/report`">{{ t('report.title') }}</Link></Button>
            <Button v-if="can.update" size="sm" variant="outline" as-child><Link :href="`/projects/${p.id}/edit`">{{ t('ui.edit') }}</Link></Button>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-3">
            <dl class="grid grid-cols-2 gap-3 rounded-xl border bg-card p-4 text-sm lg:col-span-2">
                <div><dt class="text-muted-foreground">{{ t('project.sector') }}</dt><dd>{{ p.sector_label }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.donor') }}</dt><dd>{{ p.donor_name || '—' }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.start') }}</dt><dd>{{ d(p.start_date) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.end') }}</dt><dd>{{ d(p.end_date) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.budget') }}</dt><dd class="tabular-nums">{{ money(p.budget.amount, p.budget.currency) }}</dd></div>
                <div><dt class="text-muted-foreground">{{ t('project.households') }}</dt><dd class="tabular-nums">{{ n(p.households_enrolled) }}</dd></div>
                <div class="col-span-2"><dt class="text-muted-foreground">{{ t('project.description') }}</dt><dd>{{ p.description || '—' }}</dd></div>
            </dl>
            <div class="rounded-xl border bg-card p-4 text-sm">
                <h2 class="mb-2 font-medium">{{ t('project.enrolment_stats') }}</h2>
                <ul class="space-y-1.5">
                    <li v-for="(count, status) in enrolmentStats" :key="status" class="flex justify-between">
                        <Link :href="`/enrolments?status=${status}&project=${p.id}`" class="hover:underline">{{ t(`enrolment.${status}`) }}</Link>
                        <span class="tabular-nums">{{ n(count) }}</span>
                    </li>
                </ul>
            </div>
        </div>

        <section class="mt-6 rounded-xl border bg-card p-4">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-medium">{{ t('grant.funding') }}</h2>
                <Button v-if="can.grants" size="sm" variant="outline" as-child><Link href="/grants">{{ t('grant.manage') }}</Link></Button>
            </div>
            <FundingPanel :funding="funding" link-grants />
        </section>

        <section class="mt-6 rounded-xl border bg-card p-4">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-medium">{{ t('target.title') }}</h2>
                <Button v-if="targets.editable && !editingTargets" size="sm" variant="outline" @click="editingTargets = true">{{ t('target.edit') }}</Button>
            </div>
            <form v-if="editingTargets" class="grid gap-3 sm:grid-cols-3" @submit.prevent="saveTargets">
                <label v-for="c in targets.catalogue" :key="c.value" class="grid gap-1 text-sm">
                    <span>{{ c.label }}<span v-if="c.type === 'percent'" class="text-muted-foreground"> (%)</span><span v-else-if="c.unit" class="text-muted-foreground"> (₪)</span></span>
                    <Input v-model="targetForm.targets[c.value]" type="number" min="0" :max="c.type === 'percent' ? 100 : undefined" step="any" :placeholder="t('target.not_used')" />
                    <span v-if="(targetForm.errors as any)[`targets.${c.value}`]" class="text-xs text-red-600">{{ (targetForm.errors as any)[`targets.${c.value}`] }}</span>
                </label>
                <div class="flex gap-2 sm:col-span-3">
                    <Button type="submit" size="sm" :disabled="targetForm.processing">{{ t('ui.save') }}</Button>
                    <Button type="button" size="sm" variant="outline" @click="editingTargets = false">{{ t('ui.cancel') }}</Button>
                </div>
            </form>
            <TargetsPanel v-else-if="targets.items.length" :items="targets.items" :elapsed="targets.elapsed" />
            <p v-else class="text-sm text-muted-foreground">{{ t('target.none') }}</p>
        </section>

        <div class="mb-2 mt-6 flex items-center justify-between">
            <h2 class="font-medium">{{ t('project.distributions') }}</h2>
            <Button v-if="can.createDistribution" size="sm" as-child><Link :href="`/projects/${p.id}/distributions/create`">{{ t('project.new_distribution') }}</Link></Button>
        </div>
        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('project.code') }}</th>
                    <th>{{ t('distribution.title') }}</th>
                    <th>{{ t('distribution.modality') }}</th>
                    <th>{{ t('distribution.date') }}</th>
                    <th>{{ t('ui.status') }}</th>
                </tr>
            </template>
            <tr v-for="dist in distributions.data" :key="dist.id" class="hover:bg-muted/40">
                <td class="font-mono text-xs"><Link :href="`/distributions/${dist.id}`" class="hover:underline">{{ dist.code }}</Link></td>
                <td>{{ dist.title }}</td>
                <td>{{ dist.modality_label }}</td>
                <td>{{ d(dist.planned_date) }}</td>
                <td><StatusBadge :status="dist.status" :label="dist.status_label" /></td>
            </tr>
            <tr v-if="!distributions.data.length"><td colspan="5" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
    </AppLayout>
</template>
