<script setup lang="ts">
defineProps<{ options: { value: string | number; label: string }[]; placeholder?: string }>();
const model = defineModel<string | number | null>();
</script>

<template>
    <select
        v-model="model"
        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
    >
        <option v-if="placeholder !== undefined" :value="''">{{ placeholder }}</option>
        <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
    </select>
</template>
