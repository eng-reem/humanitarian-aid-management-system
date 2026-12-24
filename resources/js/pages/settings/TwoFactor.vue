<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ShieldCheck, ShieldOff } from 'lucide-vue-next';

defineProps<{
    enabled: boolean;
    required: boolean;
    requiredRole: boolean;
    recoveryLeft: number;
    recoveryCodes: string[] | null;
    setup: { qr: string; key: string } | null;
}>();
const { t } = useI18n();

const start = useForm({ current_password: '' });
const confirm = useForm({ code: '' });
const renew = useForm({ current_password: '' });
const off = useForm({ current_password: '' });
const opts = { preserveScroll: true };

const turnOn = () => start.post('/settings/two-factor', { ...opts, onSuccess: () => start.reset() });
const finish = () => confirm.post('/settings/two-factor/confirm', { ...opts, onFinish: () => confirm.reset() });
const cancel = () => off.delete('/settings/two-factor', { ...opts, onFinish: () => off.reset() });
const newCodes = () => renew.post('/settings/two-factor/recovery-codes', { ...opts, onFinish: () => renew.reset() });
const turnOff = () => off.delete('/settings/two-factor', { ...opts, onFinish: () => off.reset() });
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: t('twofa.title'), href: '/settings/two-factor' }]">
        <Head :title="t('twofa.title')" />
        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall :title="t('twofa.title')" :description="t('twofa.subtitle')" />

                <div class="flex items-center gap-2 text-sm">
                    <component :is="enabled ? ShieldCheck : ShieldOff" :class="['h-5 w-5', enabled ? 'text-emerald-600' : 'text-muted-foreground']" />
                    <span class="font-medium">{{ enabled ? t('twofa.on') : t('twofa.off') }}</span>
                    <span class="text-muted-foreground">· {{ requiredRole ? t('twofa.required') : t('twofa.recommended') }}</span>
                </div>

                <!-- Shown once, right after turning on or renewing. -->
                <div v-if="recoveryCodes?.length" class="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950/40">
                    <h3 class="mb-1 font-semibold">{{ t('twofa.codes_title') }}</h3>
                    <p class="mb-3 text-sm">{{ t('twofa.codes_once') }}</p>
                    <ul dir="ltr" class="grid grid-cols-2 gap-1 font-mono text-sm">
                        <li v-for="c in recoveryCodes" :key="c">{{ c }}</li>
                    </ul>
                </div>

                <!-- Off, not started -->
                <form v-if="!enabled && !setup" class="max-w-sm space-y-3" @submit.prevent="turnOn">
                    <div class="grid gap-2">
                        <Label for="start_password">{{ t('twofa.password') }}</Label>
                        <Input id="start_password" v-model="start.current_password" type="password" autocomplete="current-password" required />
                        <InputError :message="start.errors.current_password" />
                    </div>
                    <Button type="submit" :disabled="start.processing">{{ t('twofa.start') }}</Button>
                </form>

                <!-- Scanning and confirming -->
                <div v-if="!enabled && setup" class="space-y-4">
                    <p class="text-sm">{{ t('twofa.step1') }}</p>
                    <img :src="setup.qr" alt="QR" width="192" height="192" class="rounded-md border bg-white p-2" />
                    <p class="text-sm text-muted-foreground">
                        {{ t('twofa.manual') }}
                        <code dir="ltr" class="mt-1 block w-fit select-all rounded bg-muted px-2 py-1 font-mono text-foreground">{{ setup.key }}</code>
                    </p>
                    <form class="max-w-sm space-y-3" autocomplete="off" @submit.prevent="finish">
                        <p class="text-sm">{{ t('twofa.step2') }}</p>
                        <div class="grid gap-2">
                            <Label for="confirm_code">{{ t('twofa.code') }}</Label>
                            <Input
                                id="confirm_code"
                                v-model="confirm.code"
                                dir="ltr"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="7"
                                required
                                class="font-mono tracking-widest"
                                placeholder="000000"
                            />
                            <InputError :message="confirm.errors.code" />
                        </div>
                        <Button type="submit" :disabled="confirm.processing">{{ t('twofa.confirm') }}</Button>
                    </form>
                    <form class="flex max-w-sm items-end gap-2 border-t pt-4" @submit.prevent="cancel">
                        <div class="grid flex-1 gap-2">
                            <Label for="cancel_password" class="text-xs text-muted-foreground">{{ t('twofa.password') }}</Label>
                            <Input id="cancel_password" v-model="off.current_password" type="password" autocomplete="current-password" required />
                        </div>
                        <Button type="submit" variant="outline" :disabled="off.processing">{{ t('twofa.cancel') }}</Button>
                    </form>
                    <InputError :message="off.errors.current_password" />
                </div>

                <!-- On -->
                <div v-if="enabled" class="space-y-6">
                    <form class="max-w-sm space-y-3" @submit.prevent="newCodes">
                        <p class="text-sm">{{ t('twofa.codes_left', { count: recoveryLeft }) }}</p>
                        <div class="grid gap-2">
                            <Label for="renew_password">{{ t('twofa.password') }}</Label>
                            <Input id="renew_password" v-model="renew.current_password" type="password" autocomplete="current-password" required />
                            <InputError :message="renew.errors.current_password" />
                        </div>
                        <Button type="submit" variant="outline" :disabled="renew.processing">{{ t('twofa.codes_new') }}</Button>
                        <p class="text-xs text-muted-foreground">{{ t('twofa.codes_new_hint') }}</p>
                    </form>
                    <form v-if="!required" class="max-w-sm space-y-3 border-t pt-4" @submit.prevent="turnOff">
                        <div class="grid gap-2">
                            <Label for="off_password">{{ t('twofa.password') }}</Label>
                            <Input id="off_password" v-model="off.current_password" type="password" autocomplete="current-password" required />
                            <InputError :message="off.errors.current_password" />
                        </div>
                        <Button type="submit" variant="destructive" :disabled="off.processing">{{ t('twofa.disable') }}</Button>
                    </form>
                </div>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
