<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

defineProps<{
    status?: string;
    canResetPassword: boolean;
    demoAccounts?: { email: string; name: string; role: string }[];
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

// Local demo only: fill the form with a seeded account.
const useDemo = (email: string) => {
    form.email = email;
    form.password = 'password';
};

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthBase title="Log in to your account" description="Enter your email and password below to log in">
        <Head title="Log in" />

        <div v-if="status" class="mb-4 text-center text-sm font-medium text-green-600">
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="flex flex-col gap-6">
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        type="email"
                        required
                        autofocus
                        tabindex="1"
                        autocomplete="email"
                        v-model="form.email"
                        placeholder="email@example.com"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-center justify-between">
                        <Label for="password">Password</Label>
                        <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-sm" tabindex="5"> Forgot password? </TextLink>
                    </div>
                    <Input
                        id="password"
                        type="password"
                        required
                        tabindex="2"
                        autocomplete="current-password"
                        v-model="form.password"
                        placeholder="Password"
                    />
                    <InputError :message="form.errors.password" />
                </div>

                <div class="flex items-center justify-between" tabindex="3">
                    <Label for="remember" class="flex items-center space-x-3">
                        <Checkbox id="remember" v-model:checked="form.remember" tabindex="4" />
                        <span>Remember me</span>
                    </Label>
                </div>

                <Button type="submit" class="mt-4 w-full" tabindex="4" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Log in
                </Button>
            </div>

        </form>

        <div v-if="demoAccounts?.length" class="mt-6 rounded-lg border border-dashed p-3 text-sm">
            <p class="font-medium">Demo accounts · حسابات التجربة</p>
            <p class="mb-2 text-xs text-muted-foreground">Local only. Password for all: <code class="rounded bg-muted px-1">password</code> — click to fill.</p>
            <ul class="max-h-56 space-y-0.5 overflow-y-auto">
                <li v-for="a in demoAccounts" :key="a.email">
                    <button type="button" class="flex w-full justify-between gap-2 rounded px-2 py-1 text-start hover:bg-accent" @click="useDemo(a.email)">
                        <span class="font-mono text-xs">{{ a.email }}</span>
                        <span class="truncate text-xs text-muted-foreground">{{ a.role }}</span>
                    </button>
                </li>
            </ul>
        </div>
    </AuthBase>
</template>
