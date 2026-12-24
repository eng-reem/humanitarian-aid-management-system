<template>
    <div class="overflow-x-auto rounded-xl border bg-card">
        <table class="w-full text-sm">
            <thead class="border-b bg-muted/50 text-start text-xs uppercase text-muted-foreground">
                <slot name="head" />
            </thead>
            <tbody class="divide-y [&_td]:px-3 [&_td]:py-2 [&_th]:px-3">
                <slot />
            </tbody>
        </table>
    </div>
</template>

<style scoped>
:deep(thead th) {
    padding: 0.6rem 0.75rem;
    text-align: start;
    font-weight: 600;
}
</style>
