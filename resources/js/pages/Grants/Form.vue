<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

type Option = { value: string | number; label: string };
const props = defineProps<{
    grant: any | null;
    donors: Option[];
    offices: Option[];
    currencies: Option[];
    statuses: Option[];
    baseCurrency: string;
}>();
const { t, money } = useI18n();
const g = props.grant;
const form = useForm({
    donor_id: g?.donor_id ?? '',
    office_id: g?.office_id ?? props.offices[0]?.value ?? '',
    donor_reference: g?.donor_reference ?? '',
    title: g?.title ?? '',
    amount: g?.amount ?? '',
    currency: g?.currency ?? props.baseCurrency,
    exchange_rate: g?.exchange_rate ?? '',
    start_date: g?.start_date ?? '',
    end_date: g?.end_date ?? '',
    status: g?.status ?? 'pipeline',
    conditions: g?.conditions ?? '',
});
const foreign = computed(() => form.currency !== props.baseCurrency);
const inShekels = computed(() => (foreign.value && form.amount && form.exchange_rate ? Number(form.amount) * Number(form.exchange_rate) : null));
const submit = () => (g ? form.put(`/grants/${g.id}`) : form.post('/grants'));
const title = g ? t('grant.edit') : t('grant.new');
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title: t('nav.grants'), href: '/grants' }, { title, href: '#' }]">
        <PageHeader :title="title" />
        <form class="grid max-w-3xl gap-4 rounded-xl border bg-card p-4 sm:grid-cols-2" @submit.prevent="submit">
            <Field :label="t('grant.donor')" :error="form.errors.donor_id" :hint="t('grant.donor_hint')"><SelectInput v-model="form.donor_id" :options="donors" required /></Field>
            <Field :label="t('grant.reference')" :error="form.errors.donor_reference"><Input v-model="form.donor_reference" required maxlength="60" /></Field>
            <Field class="sm:col-span-2" :label="t('grant.title')" :error="form.errors.title"><Input v-model="form.title" required maxlength="200" /></Field>
            <Field :label="t('grant.amount')" :error="form.errors.amount"><Input v-model="form.amount" type="number" min="1" step="0.01" required /></Field>
            <Field :label="t('grant.currency')" :error="form.errors.currency"><SelectInput v-model="form.currency" :options="currencies" required /></Field>
            <Field v-if="foreign" :label="t('grant.exchange_rate', { currency: form.currency })" :error="form.errors.exchange_rate" :hint="inShekels !== null ? `≈ ${money(inShekels)}` : t('grant.exchange_rate_hint')">
                <Input v-model="form.exchange_rate" type="number" min="0.000001" step="any" :required="!g" />
            </Field>
            <Field :label="t('grant.office')" :error="form.errors.office_id"><SelectInput v-model="form.office_id" :options="offices" required /></Field>
            <Field :label="t('project.start')" :error="form.errors.start_date"><Input v-model="form.start_date" type="date" required /></Field>
            <Field :label="t('project.end')" :error="form.errors.end_date"><Input v-model="form.end_date" type="date" required /></Field>
            <Field :label="t('ui.status')" :error="form.errors.status"><SelectInput v-model="form.status" :options="statuses" required /></Field>
            <Field class="sm:col-span-2" :label="t('grant.conditions')" :error="form.errors.conditions" :hint="t('grant.conditions_hint')">
                <textarea v-model="form.conditions" rows="3" maxlength="2000" class="rounded-md border bg-background p-2 text-sm" />
            </Field>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link :href="g ? `/grants/${g.id}` : '/grants'">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
    </AppLayout>
</template>
