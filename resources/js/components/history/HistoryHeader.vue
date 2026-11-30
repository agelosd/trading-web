<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { history } from '@/routes';
import { fills, instances } from '@/routes/history';

// Title, the three History tabs, and a red banner when the engine's database cannot be read.
defineProps<{
    title: string;
    reading: { readable: boolean; error: string | null };
}>();

const { isCurrentUrl } = useCurrentUrl();

const tabs = [
    { title: 'Prices', href: history() },
    { title: 'Instances', href: instances() },
    { title: 'Fills', href: fills() },
];
</script>

<template>
    <h1 class="text-xl font-semibold">{{ title }}</h1>

    <div class="flex gap-2">
        <Button
            v-for="tab in tabs"
            :key="tab.title"
            :variant="isCurrentUrl(tab.href) ? 'default' : 'outline'"
            size="sm"
            as-child
        >
            <Link :href="tab.href">{{ tab.title }}</Link>
        </Button>
    </div>

    <Alert v-if="!reading.readable" variant="destructive">
        <AlertTitle>The engine's database cannot be read</AlertTitle>
        <AlertDescription>
            {{ reading.error }}
            <br />
            The dashboard reads it with the read-only login set in .env
            (TRADE_DB_…); database/trade-dashboard-role.sql creates it.
        </AlertDescription>
    </Alert>
</template>
