<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { RouteDefinition, RouteQueryOptions } from '@/wayfinder';
import { Button } from '@/components/ui/button';
import type { RangeOption } from '@/types/history';

// Buttons for the time range; keeps the page's other query values.
const props = defineProps<{
    ranges: RangeOption[];
    range: string;
    route: (options?: RouteQueryOptions) => RouteDefinition<'get'>;
    query?: Record<string, string>;
}>();

function href(value: string): RouteDefinition<'get'> {
    return props.route({ query: { ...props.query, range: value } });
}
</script>

<template>
    <div class="flex flex-wrap gap-1">
        <Button
            v-for="option in ranges"
            :key="option.value"
            :variant="option.value === range ? 'secondary' : 'ghost'"
            size="sm"
            as-child
        >
            <Link :href="href(option.value)" preserve-scroll>
                {{ option.label }}
            </Link>
        </Button>
    </div>
</template>
