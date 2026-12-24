<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Banknote, Droplets, Package } from 'lucide-vue-next';
import { computed, watch } from 'vue';

const props = defineProps<{
    project: { id: string; code: string; name: string; start_date: string; end_date: string; currency: string };
    options: { modalities: { value: string; label: string }[]; areas: { value: string; label: string; localities: { value: string; label: string }[] }[] };
}>();
const { t } = useI18n();
const icons: Record<string, any> = { food_parcel: Package, hygiene_kit: Droplets, cash: Banknote };

const form = useForm({
    title: '',
    modality: 'food_parcel',
    planned_date: '',
    location: '',
    items_per_household: 1 as number | null,
    cash_amount: '' as string | number,
    codes_expire_at: '',
    target_governorate: '',
    target_localities: [] as string[],
});
const localities = computed(() => props.options.areas.find((a) => a.value === form.target_governorate)?.localities ?? []);
watch(() => form.target_governorate, () => (form.target_localities = []));
const submit = () => form.post(`/projects/${props.project.id}/distributions`);
</script>

<template>
    <Head :title="t('distribution.new')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.projects'), href: '/projects' }, { title: project.code, href: `/projects/${project.id}` }, { title: t('distribution.new'), href: '#' }]">
        <PageHeader :title="t('distribution.new')" :subtitle="`${project.code} — ${project.name}`" />
        <form class="grid max-w-3xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="submit">
            <div class="grid gap-2 sm:col-span-2 sm:grid-cols-3">
                <button
                    v-for="m in options.modalities"
                    :key="m.value"
                    type="button"
                    :class="['flex items-center gap-2 rounded-lg border p-3 text-start text-sm', form.modality === m.value ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-muted']"
                    @click="form.modality = m.value"
                >
                    <component :is="icons[m.value]" class="size-5" />
                    {{ m.label }}
                </button>
            </div>
            <Field class="sm:col-span-2" :label="t('distribution.title')" :error="form.errors.title"><Input v-model="form.title" required /></Field>
            <Field :label="t('distribution.date')" :error="form.errors.planned_date"><Input v-model="form.planned_date" type="date" :min="project.start_date" :max="project.end_date" required /></Field>
            <Field :label="t('distribution.location')" :error="form.errors.location"><Input v-model="form.location" required /></Field>
            <Field v-if="form.modality !== 'cash'" :label="t('distribution.items')" :error="form.errors.items_per_household"><Input v-model="form.items_per_household" type="number" min="1" /></Field>
            <template v-else>
                <Field :label="`${t('distribution.cash_amount')} (₪)`" :error="form.errors.cash_amount"><Input v-model="form.cash_amount" type="number" min="1" step="0.01" /></Field>
                <Field :label="t('distribution.expires')" :error="form.errors.codes_expire_at"><Input v-model="form.codes_expire_at" type="date" /></Field>
            </template>
            <Field class="sm:col-span-2" :label="t('distribution.area')" :error="form.errors.target_governorate || form.errors.target_localities">
                <select v-model="form.target_governorate" class="h-9 rounded-md border bg-background px-3 text-sm">
                    <option value="">{{ t('distribution.area_all') }}</option>
                    <option v-for="a in options.areas" :key="a.value" :value="a.value">{{ a.label }}</option>
                </select>
                <div v-if="localities.length" class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <label v-for="l in localities" :key="l.value" class="flex items-center gap-1.5">
                        <input v-model="form.target_localities" type="checkbox" :value="l.value" class="size-4" /> {{ l.label }}
                    </label>
                </div>
                <p class="mt-1 text-xs text-muted-foreground">{{ t('distribution.area_hint') }}</p>
            </Field>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link :href="`/projects/${project.id}`">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
    </AppLayout>
</template>
