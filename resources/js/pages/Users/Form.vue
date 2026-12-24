<script setup lang="ts">
import Field from '@/components/shared/Field.vue';
import PageHeader from '@/components/shared/PageHeader.vue';
import SelectInput from '@/components/shared/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

type Office = { value: number; label: string; type: string };
type Role = { value: string; label: string; office_type: string | null; privileged: boolean };
const props = defineProps<{ account: any | null; options: { offices: Office[]; roles: Role[] } }>();
const { t } = useI18n();
const a = props.account;
const confirmReset = () => window.confirm(t('ui.confirm'));

const form = useForm({
    name: a?.name ?? '',
    email: a?.email ?? '',
    office_id: a?.office_id ?? '',
    role: a?.role ?? 'field_officer',
    locale: a?.locale ?? 'ar',
    is_active: a?.is_active ?? true,
    password: '',
});
const role = computed(() => props.options.roles.find((r) => r.value === form.role));
// Only offices that match the role's required office type.
const offices = computed(() => props.options.offices.filter((o) => !role.value?.office_type || o.type === role.value.office_type));
const submit = () =>
    a
        ? form.transform((d) => ({ ...d, password: d.password || null })).put(`/users/${a.id}`)
        : form.post('/users');
const title = a ? t('user.edit') : t('user.new');
</script>

<template>
    <Head :title="title" />
    <AppLayout :breadcrumbs="[{ title: t('nav.users'), href: '/users' }, { title, href: '#' }]">
        <PageHeader :title="title" :subtitle="a?.email" />
        <form class="grid max-w-2xl gap-4 rounded-xl border bg-card p-5 sm:grid-cols-2" @submit.prevent="submit">
            <Field :label="t('user.name')" :error="form.errors.name"><Input v-model="form.name" required /></Field>
            <Field :label="t('user.email')" :error="form.errors.email"><Input v-model="form.email" type="email" dir="ltr" required /></Field>
            <Field
                :label="t('user.role')"
                :error="form.errors.role"
                :hint="role?.privileged ? t('user.privileged_hint') : role?.office_type ? t('user.office_type_hint', { type: t(`office_type.${role.office_type}`) }) : undefined"
            >
                <SelectInput v-model="form.role" :options="options.roles" />
            </Field>
            <Field :label="t('user.office')" :error="form.errors.office_id"><SelectInput v-model="form.office_id" :options="offices" placeholder="—" /></Field>
            <Field :label="t('user.language')" :error="form.errors.locale">
                <SelectInput
                    v-model="form.locale"
                    :options="[
                        { value: 'ar', label: 'العربية' },
                        { value: 'en', label: 'English' },
                    ]"
                />
            </Field>
            <Field :label="a ? t('user.password_reset') : t('user.password')" :error="form.errors.password" :hint="t('user.password_hint')">
                <Input v-model="form.password" type="password" autocomplete="new-password" dir="ltr" :required="!a" />
            </Field>
            <label v-if="a" class="flex items-start gap-2 text-sm sm:col-span-2">
                <input v-model="form.is_active" type="checkbox" class="mt-1" />
                <span>{{ t('user.active') }} <span class="block text-xs text-muted-foreground">{{ t('user.deactivate_hint') }}</span></span>
            </label>
            <div class="flex gap-2 sm:col-span-2">
                <Button type="submit" :disabled="form.processing">{{ t('ui.save') }}</Button>
                <Button variant="outline" as-child><Link href="/users">{{ t('ui.cancel') }}</Link></Button>
            </div>
        </form>
        <div v-if="a?.two_factor" class="mt-6 max-w-2xl rounded-lg border p-4">
            <p class="mb-1 text-sm font-medium">{{ t('twofa.title') }}: {{ t('twofa.on') }}</p>
            <p class="mb-3 text-xs text-muted-foreground">{{ t('twofa.reset_hint') }}</p>
            <Button
                variant="outline"
                size="sm"
                @click="confirmReset() && router.post(`/users/${a.id}/two-factor/reset`, {}, { preserveScroll: true })"
                >{{ t('twofa.reset') }}</Button
            >
        </div>
    </AppLayout>
</template>
