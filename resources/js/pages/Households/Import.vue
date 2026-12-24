<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

type Summary = { id: string; filename: string; office: string; by: string; status: string; status_label: string; total: number; valid: number; errors: number; duplicates: number; imported: number; at: string };
const props = defineProps<{
    offices: { value: number; label: string }[];
    recent: Summary[];
    guide: { governorates: { name: string; origin_only: boolean; localities: string[] }[]; shelters: string[]; max_rows: number };
}>();
const { t, n, dt } = useI18n();
const form = useForm<{ file: File | null; office_id: number | string }>({ file: null, office_id: props.offices.length === 1 ? props.offices[0].value : '' });
const pick = (e: Event) => (form.file = (e.target as HTMLInputElement).files?.[0] ?? null);
const submit = () => form.post('/households/import', { forceFormData: true });
const cls = 'rounded-md border bg-background px-2 py-1.5 text-sm';
</script>

<template>
    <Head :title="t('import.title')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.households'), href: '/households' }, { title: t('import.title'), href: '/households/import' }]">
        <PageHeader :title="t('import.title')" :subtitle="t('import.subtitle')">
            <Button variant="outline" as-child><a href="/households/import/template">{{ t('import.template') }}</a></Button>
        </PageHeader>

        <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
            <form class="space-y-4 rounded-xl border bg-card p-4 text-sm" @submit.prevent="submit">
                <ol class="list-decimal space-y-1 ps-5 text-muted-foreground">
                    <li>{{ t('import.step1') }}</li>
                    <li>{{ t('import.step2') }}</li>
                    <li>{{ t('import.step3') }}</li>
                </ol>
                <label class="grid gap-1">{{ t('import.office') }}
                    <select v-model="form.office_id" required :class="cls">
                        <option value="" disabled>—</option>
                        <option v-for="o in offices" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <span class="text-xs text-red-600">{{ form.errors.office_id }}</span>
                </label>
                <label class="grid gap-1">{{ t('import.file') }}
                    <input type="file" accept=".csv,text/csv" required :class="cls" @change="pick" />
                    <span class="text-xs text-muted-foreground">{{ t('import.file_hint', { max: n(guide.max_rows) }) }}</span>
                    <span class="text-xs text-red-600">{{ form.errors.file }}</span>
                </label>
                <Button type="submit" :disabled="form.processing || !form.file">{{ form.processing ? t('import.checking') : t('import.check') }}</Button>
            </form>

            <aside class="space-y-3 rounded-xl border bg-card p-4 text-xs">
                <p class="text-sm font-medium">{{ t('import.allowed') }}</p>
                <div v-for="g in guide.governorates" :key="g.name">
                    <p class="font-medium">{{ g.name }} <span v-if="g.origin_only" class="text-amber-700 dark:text-amber-300">({{ t('import.origin_only') }})</span></p>
                    <p class="text-muted-foreground">{{ g.localities.join('، ') }}</p>
                </div>
                <div>
                    <p class="font-medium">{{ t('household.shelter_type') }}</p>
                    <p class="text-muted-foreground">{{ guide.shelters.join('، ') }}</p>
                </div>
                <p class="text-muted-foreground">{{ t('import.values_hint') }}</p>
            </aside>
        </div>

        <h2 class="mb-2 mt-6 font-semibold">{{ t('import.recent') }}</h2>
        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('audit.time') }}</th><th>{{ t('import.file') }}</th><th>{{ t('import.office') }}</th><th>{{ t('ui.status') }}</th>
                    <th class="text-end">{{ t('import.rows') }}</th><th class="text-end">{{ t('import.imported') }}</th>
                </tr>
            </template>
            <tr v-for="r in recent" :key="r.id">
                <td class="whitespace-nowrap text-xs">{{ dt(r.at) }}<span class="block text-muted-foreground">{{ r.by }}</span></td>
                <td><Link :href="`/households/import/${r.id}`" class="hover:underline">{{ r.filename }}</Link></td>
                <td class="text-xs">{{ r.office }}</td>
                <td>{{ r.status_label }}</td>
                <td class="text-end tabular-nums">{{ n(r.total) }}</td>
                <td class="text-end tabular-nums">{{ n(r.imported) }}</td>
            </tr>
            <tr v-if="!recent.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
    </AppLayout>
</template>
