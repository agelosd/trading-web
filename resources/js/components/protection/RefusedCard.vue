<script setup lang="ts">
import ShortList from '@/components/protection/ShortList.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { calendarDay, moment } from '@/lib/format';
import type { RefusedOrders } from '@/types/protection';

// The orders of this week that were not traded because of a limit.
defineProps<{ refused: RefusedOrders }>();
</script>

<template>
    <Card class="gap-4">
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="text-base">
                Orders that a limit has refused
            </CardTitle>
            <CardDescription>
                Since Monday, {{ calendarDay(refused.since) }}. There should be
                none. Otherwise a list or a price is wrong, or a limit is too
                tight.
            </CardDescription>
        </CardHeader>
        <CardContent class="px-4 text-sm sm:px-6">
            <p v-if="!refused.count" class="text-muted-foreground">None.</p>
            <ShortList v-else v-slot="{ item }" :items="refused.orders">
                <p class="flex flex-wrap justify-between gap-x-4">
                    <span class="font-medium">
                        {{ item.coin }} at {{ item.exchange }}, part
                        {{ item.part }} of 6
                    </span>
                    <span class="text-xs text-muted-foreground">
                        {{ item.version }}, {{ moment(item.at) }}
                    </span>
                </p>
                <p class="text-red-600 dark:text-red-500">
                    {{ item.reason }}
                </p>
            </ShortList>
            <p
                v-if="refused.count > refused.orders.length"
                class="mt-2 text-xs text-muted-foreground"
            >
                These are the last {{ refused.orders.length }} of
                {{ refused.count }}.
            </p>
        </CardContent>
    </Card>
</template>
