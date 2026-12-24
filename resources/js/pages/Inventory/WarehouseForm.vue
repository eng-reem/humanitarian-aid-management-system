<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

type Opt = { value: string | number; label: string };
const props = defineProps<{
    warehouse: { id: string; code: string; name: string; office_id: number; governorate: string; locality: string; is_active: boolean } | null;
    options: { offices: Opt[]; governorates: (Opt & { localities: Opt[] })[] };
}>();
const { t } = useI18n();
const w = props.warehouse;
const form = useForm({
    code: w?.code ?? 'WH-', name: w?.name ?? '', office_id: w?.office_id ?? (props.options.offices[0]?.value ?? ''),
    governorate: w?.governorate ?? '', locality: w?.locality ?? '', is_active: w?.is_active ?? true,
});
const localities = computed(() => props.options.governorates.find((g) => g.value === form.governorate)?.localities ?? []);
watch(() => form.governorate, () => { if (!localities.value.some((l) => l.value === form.locality)) form.locality = ''; });
const submit = () => (w ? form.put(`/inventory/${w.id}`) : form.post('/inventory/warehouses'));
const cls = 'rounded-md border bg-background px-2 py-1.5 text-sm';
const title = w ? t('warehouse.edit') : t('warehouse.new');
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title: t('nav.inventory'), href: '/inventory' }, { title, href: '#' }]">
        <PageHeader :title="title" />
        <form class="grid max-w-2xl gap-4 rounded-xl border bg-card p-4 text-sm sm:grid-cols-2" @submit.prevent="submit">
            <label class="grid gap-1">{{ t('warehouse.code') }}
                <input v-model="form.code" dir="ltr" required maxlength="20" :class="cls" @input="form.code = form.code.toUpperCase()" />
                <span class="text-xs text-muted-foreground">{{ t('warehouse.code_hint') }}</span>
                <span class="text-xs text-red-600">{{ form.errors.code }}</span>
            </label>
            <label class="grid gap-1">{{ t('warehouse.name') }}<input v-model="form.name" required maxlength="120" :class="cls" /><span class="text-xs text-red-600">{{ form.errors.name }}</span></label>
            <label class="grid gap-1 sm:col-span-2">{{ t('warehouse.office') }}
                <select v-model="form.office_id" required :class="cls"><option v-for="o in options.offices" :key="o.value" :value="o.value">{{ o.label }}</option></select>
                <span class="text-xs text-red-600">{{ form.errors.office_id }}</span>
            </label>
            <label class="grid gap-1">{{ t('household.governorate') }}
                <select v-model="form.governorate" required :class="cls"><option value="" disabled>—</option><option v-for="g in options.governorates" :key="g.value" :value="g.value">{{ g.label }}</option></select>
                <span class="text-xs text-red-600">{{ form.errors.governorate }}</span>
            </label>
            <label class="grid gap-1">{{ t('household.district') }}
                <select v-model="form.locality" required :class="cls"><option value="" disabled>—</option><option v-for="l in localities" :key="l.value" :value="l.value">{{ l.label }}</option></select>
                <span class="text-xs text-red-600">{{ form.errors.locality }}</span>
            </label>
            <label v-if="w" class="flex items-start gap-2 sm:col-span-2">
                <input v-model="form.is_active" type="checkbox" class="mt-1" />
                <span>{{ t('warehouse.active') }}<span class="block text-xs text-muted-foreground">{{ t('warehouse.close_rule') }}</span></span>
            </label>
            <div class="sm:col-span-2"><Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button></div>
        </form>
    </AppLayout>
</template>
