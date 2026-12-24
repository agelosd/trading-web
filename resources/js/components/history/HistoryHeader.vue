<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DatabaseAlert from '@/components/history/DatabaseAlert.vue';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { history } from '@/routes';
import { fills } from '@/routes/history';

// Title, the two History tabs, and a red banner when the engine's database cannot be read.
defineProps<{
    title: string;
    reading: { readable: boolean; error: string | null };
}>();

const { isCurrentUrl } = useCurrentUrl();

const tabs = [
    { title: 'Instances', href: history() },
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

    <DatabaseAlert v-if="!reading.readable" :error="reading.error ?? ''" />
</template>
