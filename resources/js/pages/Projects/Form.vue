<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

type Option = { value: string | number; label: string };
const props = defineProps<{ project: { data: any } | null; options: { sectors: Option[]; offices: Option[] } }>();
const { t } = useI18n();
const p = props.project?.data;

const form = useForm({
    name: p?.name ?? '',
    office_id: p?.office?.id ?? props.options.offices[0]?.value ?? '',
    sector: p?.sector ?? 'food_security',
    start_date: p?.start_date ?? '',
    end_date: p?.end_date ?? '',
    budget: p?.budget.amount ?? '',
    description: p?.description ?? '',
});
const submit = () => (p ? form.put(`/projects/${p.id}`) : form.post('/projects'));
const title = p ? t('project.edit') : t('project.new');
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title: t('nav.projects'), href: '/projects' }, { title, href: '#' }]">
        <PageHeader :title="title" :subtitle="p?.code" />
        <form class="grid max-w-3xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="submit">
            <Field class="sm:col-span-2" :label="t('project.name')" :error="form.errors.name"><Input v-model="form.name" required /></Field>
            <Field :label="t('project.office')" :error="form.errors.office_id"><SelectInput v-model="form.office_id" :options="options.offices" /></Field>
            <Field :label="t('project.sector')" :error="form.errors.sector"><SelectInput v-model="form.sector" :options="options.sectors" /></Field>
            <p class="text-xs text-muted-foreground sm:col-span-2">{{ t('grant.project_form_hint') }}</p>
            <Field :label="t('project.start')" :error="form.errors.start_date"><Input v-model="form.start_date" type="date" required /></Field>
            <Field :label="t('project.end')" :error="form.errors.end_date"><Input v-model="form.end_date" type="date" required /></Field>
            <Field :label="`${t('project.budget')} (₪)`" :error="form.errors.budget"><Input v-model="form.budget" type="number" min="0" step="0.01" required /></Field>
            <Field class="sm:col-span-2" :label="t('project.description')" :error="form.errors.description">
                <textarea v-model="form.description" rows="3" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
            </Field>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link :href="p ? `/projects/${p.id}` : '/projects'">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
    </AppLayout>
</template>
