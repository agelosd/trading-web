<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

// A menu entry whose page is built in a later step.
defineProps<{
    title: string;
    step: string;
    description: string;
}>();
</script>

<template>
    <Head :title="title" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold">{{ title }}</h1>
        <p class="text-sm text-muted-foreground">{{ description }}</p>
        <p class="text-sm text-muted-foreground">Comes in step {{ step }}.</p>
    </div>
</template>
