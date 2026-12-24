<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center rounded-md bg-teal-700 text-white">
        <AppLogoIcon class="size-6 text-white" />
    </div>
    <div class="ms-1 grid flex-1 text-start text-sm">
        <span class="mb-0.5 truncate font-semibold leading-none">{{ t('app.name') }}</span>
        <span class="truncate text-xs text-muted-foreground">{{ t('app.org') }}</span>
    </div>
</template>
