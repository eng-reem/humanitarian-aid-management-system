<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps<{ distribution: { data: any }; vouchers: { reference: string; head_name: string; code: string; quantity: number | null; amount: string | null }[] }>();
const { t, n, d, money } = useI18n();
const x = props.distribution.data;
const print = () => window.print();
</script>

<template>
    <Head :title="t('distribution.vouchers')" />
    <div class="mx-auto max-w-5xl p-6 print:p-0">
        <div class="mb-4 flex items-center justify-between print:hidden">
            <div>
                <h1 class="text-lg font-semibold">{{ x.title }}</h1>
                <p class="text-sm text-muted-foreground">{{ x.code }} · {{ n(vouchers.length) }}</p>
            </div>
            <div class="flex gap-2">
                <Button variant="outline" as-child><Link :href="`/distributions/${x.id}`">{{ t('ui.back') }}</Link></Button>
                <Button @click="print">{{ t('ui.print') }}</Button>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 print:grid-cols-2">
            <div v-for="v in vouchers" :key="v.code" class="break-inside-avoid rounded-lg border-2 border-dashed p-4">
                <div class="flex items-start justify-between text-xs text-muted-foreground">
                    <span>{{ t('app.org') }}</span><span>{{ x.code }}</span>
                </div>
                <div class="mt-1 font-semibold">{{ x.modality_label }} — {{ x.project?.name }}</div>
                <div class="mt-2 text-sm">{{ v.head_name }} · <span class="font-mono">{{ v.reference }}</span></div>
                <div class="flex flex-wrap gap-x-3 text-sm">
                    <span class="font-semibold">{{ v.amount ? money(v.amount, x.cash?.currency) : `${n(v.quantity)} ${t('distribution.parcels')}` }}</span>
                    <span>{{ d(x.planned_date) }}</span>
                    <span>{{ x.location }}</span>
                </div>
                <div dir="ltr" class="my-3 text-center font-mono text-3xl font-bold tracking-[0.3em]">{{ v.code }}</div>
                <div class="text-[11px] text-muted-foreground">
                    {{ t('distribution.voucher_note') }}
                    <span v-if="x.codes_expire_at"> · {{ t('distribution.expires') }}: {{ d(x.codes_expire_at) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
