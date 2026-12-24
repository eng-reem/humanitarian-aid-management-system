<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

const { t } = useI18n();
const recovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });

async function toggle() {
    recovery.value = !recovery.value;
    form.reset();
    form.clearErrors();
    await nextTick();
    (document.getElementById('two-factor-input') as HTMLInputElement | null)?.focus();
}
const submit = () => form.post('/two-factor-challenge', { onFinish: () => form.reset() });
</script>

<template>
    <AuthBase :title="t('twofa.challenge_title')" :description="recovery ? t('twofa.challenge_recovery_text') : t('twofa.challenge_text')">
        <Head :title="t('twofa.challenge_title')" />
        <form class="flex flex-col gap-6" autocomplete="off" @submit.prevent="submit">
            <div v-if="!recovery" class="grid gap-2">
                <Label for="two-factor-input">{{ t('twofa.code') }}</Label>
                <Input
                    id="two-factor-input"
                    v-model="form.code"
                    dir="ltr"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="7"
                    autofocus
                    required
                    class="text-center font-mono text-lg tracking-[0.4em]"
                    placeholder="000000"
                />
                <InputError :message="form.errors.code" />
            </div>
            <div v-else class="grid gap-2">
                <Label for="two-factor-input">{{ t('twofa.recovery_code') }}</Label>
                <Input id="two-factor-input" v-model="form.recovery_code" dir="ltr" autocomplete="off" required class="font-mono" placeholder="xxxxx-xxxxx" />
                <InputError :message="form.errors.recovery_code" />
            </div>
            <Button type="submit" class="w-full" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                {{ t('twofa.verify') }}
            </Button>
            <div class="space-y-2 text-center text-sm text-muted-foreground">
                <button type="button" class="underline underline-offset-4 hover:text-foreground" @click="toggle">
                    {{ recovery ? t('twofa.use_app') : t('twofa.use_recovery') }}
                </button>
                <p v-if="recovery" class="text-xs">{{ t('twofa.lost_all') }}</p>
                <p><TextLink :href="route('login')">{{ t('twofa.back_login') }}</TextLink></p>
            </div>
        </form>
    </AuthBase>
</template>
