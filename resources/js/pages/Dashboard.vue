<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Overview',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Overview" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold">Overview</h1>
        <p class="text-sm text-muted-foreground">
            Engine status, feed, kill switch and risk limits arrive in step W2.
        </p>
    </div>
</template>
