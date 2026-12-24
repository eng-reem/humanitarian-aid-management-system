<script setup lang="ts">
import DataTable from '@/components/shared/DataTable.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import Pagination from '@/components/shared/Pagination.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Option = { value: string | number; label: string };
const props = defineProps<{
    users: { data: any[]; links: any[]; current_page: number; last_page: number; total: number; from: number; to: number };
    filters: Record<string, string>;
    options: { offices: Option[]; roles: Option[] };
}>();
const { t } = useI18n();
const form = reactive({ search: props.filters.search ?? '', office_id: props.filters.office_id ?? '', role: props.filters.role ?? '', status: props.filters.status ?? '' });
const apply = () => router.get('/users', form, { preserveState: true, replace: true });
</script>

<template>
    <Head :title="t('nav.users')" />
    <AppLayout :breadcrumbs="[{ title: t('nav.users'), href: '/users' }]">
        <PageHeader :title="t('nav.users')">
            <Button as-child><Link href="/users/create">{{ t('user.new') }}</Link></Button>
        </PageHeader>

        <form class="mb-4 grid gap-2 sm:grid-cols-5" @submit.prevent="apply">
            <Input v-model="form.search" :placeholder="`${t('user.name')} / ${t('user.email')}`" />
            <SelectInput v-model="form.office_id" :options="options.offices" :placeholder="`${t('user.office')}: ${t('ui.all')}`" />
            <SelectInput v-model="form.role" :options="options.roles" :placeholder="`${t('user.role')}: ${t('ui.all')}`" />
            <SelectInput
                v-model="form.status"
                :options="[
                    { value: 'active', label: t('user.active') },
                    { value: 'inactive', label: t('user.inactive') },
                ]"
                :placeholder="`${t('ui.status')}: ${t('ui.all')}`"
            />
            <Button type="submit" variant="secondary">{{ t('ui.filter') }}</Button>
        </form>

        <DataTable>
            <template #head>
                <tr>
                    <th>{{ t('user.name') }}</th>
                    <th>{{ t('user.email') }}</th>
                    <th>{{ t('user.office') }}</th>
                    <th>{{ t('user.role') }}</th>
                    <th>{{ t('ui.status') }}</th>
                    <th>{{ t('twofa.column') }}</th>
                </tr>
            </template>
            <tr v-for="u in users.data" :key="u.id" class="hover:bg-muted/40" :class="u.is_active ? '' : 'opacity-60'">
                <td><Link :href="`/users/${u.id}/edit`" class="hover:underline">{{ u.name }}</Link></td>
                <td dir="ltr" class="text-start text-xs">{{ u.email }}</td>
                <td class="text-sm">{{ u.office }}</td>
                <td class="text-sm">{{ u.role_label ?? '—' }}</td>
                <td>
                    <span
                        :class="[
                            'rounded-full px-2 py-0.5 text-xs',
                            u.is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-slate-200 text-slate-700',
                        ]"
                        >{{ u.is_active ? t('user.active') : t('user.inactive') }}</span
                    >
                </td>
                <td class="text-xs">
                    <span v-if="u.two_factor" class="text-emerald-700 dark:text-emerald-300">✓ {{ t('twofa.on') }}</span>
                    <span v-else class="text-muted-foreground">{{ t('twofa.off') }}</span>
                </td>
            </tr>
            <tr v-if="!users.data.length"><td colspan="6" class="py-6 text-center text-muted-foreground">{{ t('ui.none') }}</td></tr>
        </DataTable>
        <Pagination :meta="users" />
    </AppLayout>
</template>
