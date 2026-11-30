<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import EngineReadingStatus from '@/components/engine/EngineReadingStatus.vue';
import OrdersTable from '@/components/engine/OrdersTable.vue';
import { Button } from '@/components/ui/button';
import { orders } from '@/routes';
import type { EngineReading, Order } from '@/types/engine';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Orders', href: orders() }],
    },
});

defineProps<{
    open: boolean;
    limit: number;
    engine: EngineReading<Order[]>;
}>();

usePoll(5000, { only: ['engine'] });
</script>

<template>
    <Head title="Orders" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <EngineReadingStatus title="Orders" :reading="engine" />

        <div class="flex items-center gap-2">
            <Button :variant="open ? 'outline' : 'default'" size="sm" as-child>
                <Link :href="orders()">Recent</Link>
            </Button>
            <Button :variant="open ? 'default' : 'outline'" size="sm" as-child>
                <Link :href="orders({ query: { open: 1 } })">Open only</Link>
            </Button>
            <span class="text-xs text-muted-foreground">
                {{
                    open
                        ? 'Orders still waiting at the broker.'
                        : `The latest ${limit} orders, newest first.`
                }}
            </span>
        </div>

        <OrdersTable
            v-if="engine.reachable"
            :orders="engine.data"
            :show-instance="true"
        />
    </div>
</template>
