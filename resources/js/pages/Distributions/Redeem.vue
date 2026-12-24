<script setup lang="ts">
import PageHeader from '@/components/shared/PageHeader.vue';
import StatCard from '@/components/shared/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

const props = defineProps<{ distribution: { data: any }; result: any | null }>();
const { t, n, dt, money } = useI18n();
const x = props.distribution.data;
const input = ref<HTMLInputElement | null>(null);
const form = useForm({ code: '', proxy_name: '' });

// After each redemption the field is cleared and focused for the next household.
const submit = () =>
    form.post(`/distributions/${x.id}/redeem`, {
        preserveScroll: true,
        onSuccess: () => form.reset('code', 'proxy_name'),
        onFinish: () => nextTick(() => input.value?.select()),
    });
</script>

<template>
    <Head :title="t('distribution.redeem')" />
    <AppLayout
        :breadcrumbs="[
            { title: t('nav.distributions'), href: '/distributions' },
            { title: x.code, href: `/distributions/${x.id}` },
            { title: t('distribution.redeem'), href: '#' },
        ]"
    >
        <PageHeader :title="t('distribution.redeem')" :subtitle="`${x.title} · ${x.modality_label}`" />
        <div class="grid gap-4 lg:grid-cols-3">
            <form class="grid gap-3 rounded-xl border bg-card p-5 lg:col-span-2" @submit.prevent="submit">
                <label class="text-sm font-medium">{{ t('distribution.enter_code') }}</label>
                <input
                    ref="input"
                    v-model="form.code"
                    dir="ltr"
                    autofocus
                    autocomplete="off"
                    placeholder="XXXX-XXXX"
                    class="h-14 w-full rounded-md border border-input bg-background text-center font-mono text-2xl uppercase tracking-widest focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                />
                <Input v-model="form.proxy_name" :placeholder="t('distribution.proxy')" />
                <Button type="submit" size="lg" :disabled="form.processing || form.code.length < 8">{{ t('distribution.redeem') }}</Button>
            </form>
            <div class="grid content-start gap-4">
                <StatCard :label="t('distribution.received')" :value="`${n(x.stats?.received)} / ${n(x.stats?.recipients)}`" />
                <div v-if="result" class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-sm dark:border-emerald-800 dark:bg-emerald-950">
                    <div class="mb-2 flex items-center gap-2 font-medium text-emerald-800 dark:text-emerald-300">
                        <CheckCircle2 class="size-5" /> {{ t('distribution.redeemed') }}
                    </div>
                    <div class="font-mono">{{ result.household.reference }}</div>
                    <div>{{ result.household.head_name }} · {{ t('household.size') }}: {{ n(result.household.size) }}</div>
                    <div class="mt-1 text-lg font-semibold">
                        {{ result.amount ? money(result.amount, x.cash?.currency) : `${n(result.quantity)} ${t('distribution.parcels')}` }}
                    </div>
                    <div class="text-xs text-muted-foreground">{{ dt(result.received_at) }}</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
