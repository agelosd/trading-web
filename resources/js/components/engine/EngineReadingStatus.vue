<script setup lang="ts">
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

// The page title with when the engine was last asked, and a red banner when it could not be read.
const props = defineProps<{
    title: string;
    reading: { reachable: boolean; error: string | null; checked_at: string };
}>();

const checkedAt = computed(() =>
    new Date(props.reading.checked_at).toLocaleTimeString(),
);
</script>

<template>
    <div class="flex items-baseline justify-between gap-4">
        <h1 class="text-xl font-semibold">{{ title }}</h1>
        <span class="text-xs text-muted-foreground">
            Checked at {{ checkedAt }}, refreshes every 5 seconds
        </span>
    </div>

    <Alert v-if="!reading.reachable" variant="destructive">
        <AlertTitle>The engine is not reachable</AlertTitle>
        <AlertDescription>{{ reading.error }}</AlertDescription>
    </Alert>
</template>
