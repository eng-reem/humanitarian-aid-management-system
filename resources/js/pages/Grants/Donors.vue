<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type Donor = { id: string; name: string; type: string; type_label: string; country: string | null; is_active: boolean; notes: string | null; grants_count: number };
const props = defineProps<{ donors: { data: Donor[] }; types: { value: string; label: string }[]; can: { manage: boolean } }>();
const { t, n } = useI18n();

const editing = ref<string | null>(null); // donor id, 'new', or null
const form = useForm({ name: '', type: 'foundation', country: '', is_active: true, notes: '' });
const start = (donor?: Donor) => {
    editing.value = donor?.id ?? 'new';
    form.clearErrors();
    form.defaults({ name: donor?.name ?? '', type: donor?.type ?? 'foundation', country: donor?.country ?? '', is_active: donor?.is_active ?? true, notes: donor?.notes ?? '' });
    form.reset();
};
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? form.post('/donors', done) : form.put(`/donors/${editing.value}`, done);
};
void props;
</script>

<template>
    <Head :title="t('donor.title')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.grants'), href: '/grants' }, { title: t('donor.title'), href: '/donors' }]">
        <PageHeader :title="t('donor.title')" :subtitle="t('donor.hint')">
            <Button v-if="can.manage && !editing" @click="start()">{{ t('donor.new') }}</Button>
        </PageHeader>

        <form v-if="editing" class="mb-4 grid max-w-3xl gap-3 rounded-xl border bg-card p-4 sm:grid-cols-2" @submit.prevent="save">
            <Field :label="t('donor.name')" :error="form.errors.name"><Input v-model="form.name" required maxlength="150" /></Field>
            <Field :label="t('donor.type_label')" :error="form.errors.type"><SelectInput v-model="form.type" :options="types" required /></Field>
            <Field :label="t('donor.country')" :error="form.errors.country"><Input v-model="form.country" maxlength="80" /></Field>
            <label class="flex items-center gap-2 text-sm sm:mt-6"><input v-model="form.is_active" type="checkbox" /> {{ t('donor.active') }}</label>
            <Field class="sm:col-span-2" :label="t('donor.notes')" :error="form.errors.notes"><Input v-model="form.notes" maxlength="500" /></Field>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button type="button" variant="outline" @click="editing = null">{{ t('ui.cancel') }}</Button>
            </div>
        </form>

        <DataTable>
            <template #head>
                <tr><th>{{ t('donor.name') }}</th><th>{{ t('donor.type_label') }}</th><th>{{ t('donor.country') }}</th><th>{{ t('grant.manage') }}</th><th>{{ t('ui.status') }}</th><th v-if="can.manage" /></tr>
            </template>
            <tr v-for="donor in donors.data" :key="donor.id" class="hover:bg-muted/40" :class="{ 'text-muted-foreground': !donor.is_active }">
                <td class="font-medium">{{ donor.name }}<div v-if="donor.notes" class="text-xs font-normal text-muted-foreground">{{ donor.notes }}</div></td>
                <td>{{ donor.type_label }}</td>
                <td>{{ donor.country || '—' }}</td>
                <td class="tabular-nums"><Link v-if="donor.grants_count" :href="`/grants?donor=${donor.id}`" class="hover:underline">{{ n(donor.grants_count) }}</Link><span v-else>0</span></td>
                <td>{{ donor.is_active ? t('donor.active') : t('donor.inactive') }}</td>
                <td v-if="can.manage" class="text-end"><Button size="sm" variant="ghost" @click="start(donor)">{{ t('ui.edit') }}</Button></td>
            </tr>
            <tr v-if="!donors.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
    </AppLayout>
</template>
