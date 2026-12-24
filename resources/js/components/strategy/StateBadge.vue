<script setup lang="ts">
import {
    Activity,
    CalendarX,
    CircleCheck,
    CircleX,
    Clock,
    TriangleAlert,
} from '@lucide/vue';
import type { Component } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { StrategyState, WishListState } from '@/types/strategy';

// The state of the week or of one wish list, as a coloured label with a sign.
defineProps<{ state: StrategyState | WishListState }>();

const GOOD =
    'border-green-600/40 bg-green-600/10 text-green-800 dark:text-green-400';
const CARE =
    'border-amber-500/60 bg-amber-500/10 text-amber-800 dark:text-amber-400';
const BAD = 'border-red-600/40 bg-red-600/10 text-red-800 dark:text-red-400';
const CALM = 'border-transparent bg-secondary text-secondary-foreground';

const LOOKS: Record<
    StrategyState | WishListState,
    { icon: Component; look: string }
> = {
    waiting: { icon: Clock, look: CALM },
    decided: { icon: Clock, look: CALM },
    trading: {
        icon: Activity,
        look: 'border-transparent bg-primary text-primary-foreground',
    },
    done: { icon: CircleCheck, look: GOOD },
    late: { icon: TriangleAlert, look: CARE },
    missed: { icon: CalendarX, look: BAD },
    error: { icon: CircleX, look: BAD },
};
</script>

<template>
    <Badge variant="outline" :class="LOOKS[state].look">
        <component :is="LOOKS[state].icon" aria-hidden="true" />
        {{ state }}
    </Badge>
</template>
