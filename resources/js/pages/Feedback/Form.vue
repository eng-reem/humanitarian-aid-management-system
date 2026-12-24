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
    options: {
        channels: Option[];
        categories: (Option & { sensitivity: string })[];
        priorities: Option[];
        age_groups: Option[];
        governorates: Option[];
        offices: Option[];
        projects: Option[];
        staff: Option[];
    };
    defaultOffice: number;
}>();
const { t } = useI18n();

const form = useForm({
    office_id: props.defaultOffice,
    channel: 'hotline',
    category: '',
    priority: '',
    project_id: '',
    household_reference: new URLSearchParams(window.location.search).get('household') ?? '',
    anonymous: false,
    complainant_name: '',
    complainant_phone: '',
    complainant_gender: '',
    complainant_age_group: '',
    governorate: '',
    description: '',
    concerned_user_id: '',
});
const sensitivity = computed(() => props.options.categories.find((c) => c.value === form.category)?.sensitivity ?? 'normal');
// Staff-related categories can name the staff member concerned, so the case is never assigned to them.
const aboutStaff = computed(() => ['staff_conduct', 'fraud', 'sexual_exploitation_abuse'].includes(form.category));
const submit = () =>
    form
        .transform((d) => ({
            ...d,
            concerned_user_id: aboutStaff.value ? d.concerned_user_id || null : null,
            priority: sensitivity.value === 'restricted' ? null : d.priority || null,
            ...(d.anonymous ? { complainant_name: null, complainant_phone: null } : {}),
        }))
        .post('/feedback');
</script>

<template>
    <Head :title="t('feedback.new')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.feedback'), href: '/feedback' }, { title: t('feedback.new'), href: '#' }]">
        <PageHeader :title="t('feedback.new')" />
        <form class="grid max-w-3xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="submit">
            <Field :label="t('feedback.channel')" :error="form.errors.channel"><SelectInput v-model="form.channel" :options="options.channels" /></Field>
            <Field :label="t('feedback.office')" :error="form.errors.office_id"><SelectInput v-model="form.office_id" :options="options.offices" /></Field>
            <Field :label="t('feedback.category')" :error="form.errors.category"><SelectInput v-model="form.category" :options="options.categories" placeholder="—" /></Field>
            <Field v-if="sensitivity !== 'restricted'" :label="t('feedback.priority')" :error="form.errors.priority">
                <SelectInput v-model="form.priority" :options="options.priorities" placeholder="—" />
            </Field>
            <p
                v-if="sensitivity === 'restricted'"
                class="rounded-md border border-red-300 bg-red-50 p-2 text-sm text-red-900 dark:bg-red-950 dark:text-red-200 sm:col-span-1"
            >
                {{ t('feedback.restricted_hint') }}
            </p>

            <Field class="sm:col-span-2" :label="t('feedback.description')" :error="form.errors.description">
                <textarea
                    v-model="form.description"
                    rows="5"
                    required
                    class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                />
            </Field>

            <Field v-if="aboutStaff" class="sm:col-span-2" :label="t('feedback.concerned')" :hint="t('feedback.concerned_hint')" :error="form.errors.concerned_user_id">
                <SelectInput v-model="form.concerned_user_id" :options="options.staff" placeholder="—" />
            </Field>

            <h3 class="mt-2 border-b pb-1 text-sm font-semibold sm:col-span-2">{{ t('feedback.complainant') }}</h3>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input v-model="form.anonymous" type="checkbox" />
                {{ t('feedback.anonymous') }}
            </label>
            <template v-if="!form.anonymous">
                <Field :label="t('feedback.name')" :error="form.errors.complainant_name"><Input v-model="form.complainant_name" /></Field>
                <Field :label="t('feedback.phone')" :error="form.errors.complainant_phone">
                    <Input v-model="form.complainant_phone" dir="ltr" inputmode="tel" placeholder="059X XXX XXX" />
                </Field>
            </template>
            <Field :label="t('feedback.gender')" :error="form.errors.complainant_gender">
                <SelectInput v-model="form.complainant_gender" :options="[{ value: 'f', label: t('household.f') }, { value: 'm', label: t('household.m') }]" placeholder="—" />
            </Field>
            <Field :label="t('feedback.age_group')" :error="form.errors.complainant_age_group">
                <SelectInput v-model="form.complainant_age_group" :options="options.age_groups" placeholder="—" />
            </Field>
            <Field :label="t('feedback.governorate')" :error="form.errors.governorate">
                <SelectInput v-model="form.governorate" :options="options.governorates" placeholder="—" />
            </Field>
            <Field :label="t('feedback.household_reference')" :error="form.errors.household_reference">
                <Input v-model="form.household_reference" dir="ltr" placeholder="HH-GZ-000000" />
            </Field>
            <Field class="sm:col-span-2" :label="t('feedback.project')" :error="form.errors.project_id">
                <SelectInput v-model="form.project_id" :options="options.projects" placeholder="—" />
            </Field>

            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link href="/feedback">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
    </AppLayout>
</template>
