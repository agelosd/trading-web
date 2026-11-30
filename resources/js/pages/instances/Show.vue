<script setup lang="ts">
import { Head, setLayoutProps, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import EngineReadingStatus from '@/components/engine/EngineReadingStatus.vue';
import OrdersTable from '@/components/engine/OrdersTable.vue';
import InstanceControls from '@/components/engine/InstanceControls.vue';
import StatusBadge from '@/components/engine/StatusBadge.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { count, money, profitClass, quantity } from '@/lib/format';
import { instance as instanceRoute, instances } from '@/routes';
import type { EngineReading, Instance, Order } from '@/types/engine';

const props = defineProps<{
    id: string;
    engine: EngineReading<{ instance: Instance; orders: Order[] }>;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Instances', href: instances() },
        { title: props.id, href: instanceRoute({ id: props.id }) },
    ],
});

usePoll(5000, { only: ['engine'] });

const activity = computed(() => {
    if (!props.engine.reachable) {
        return [];
    }

    const metrics = props.engine.data.instance.metrics;

    return [
        { label: 'Trades seen', value: metrics.trades },
        { label: 'Bars seen', value: metrics.bars },
        { label: 'Orders placed', value: metrics.orders_submitted },
        { label: 'Orders rejected', value: metrics.orders_rejected },
        { label: 'Fills', value: metrics.fills },
        { label: 'Late trades', value: metrics.late_trades },
    ];
});
</script>

<template>
    <Head :title="id" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <EngineReadingStatus :title="id" :reading="engine" />

        <template v-if="engine.reachable">
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <StatusBadge :status="engine.data.instance.status" />
                <span>{{ engine.data.instance.type }}</span>
                <span class="text-muted-foreground">
                    on {{ engine.data.instance.symbols.join(', ') }},
                    {{ engine.data.instance.mode }}
                </span>
                <InstanceControls
                    :id="engine.data.instance.id"
                    :status="engine.data.instance.status"
                />
            </div>
            <p
                v-if="engine.data.instance.error"
                class="text-sm text-destructive"
            >
                {{ engine.data.instance.error }}
            </p>

            <div class="grid gap-4 md:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardDescription>Profit today</CardDescription>
                        <CardTitle
                            :class="profitClass(engine.data.instance.pnl.today)"
                        >
                            {{ money(engine.data.instance.pnl.today) }}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader>
                        <CardDescription>Realized profit</CardDescription>
                        <CardTitle
                            :class="
                                profitClass(engine.data.instance.pnl.realized)
                            "
                        >
                            {{ money(engine.data.instance.pnl.realized) }}
                        </CardTitle>
                    </CardHeader>
                </Card>
                <Card>
                    <CardHeader>
                        <CardDescription>Unrealized profit</CardDescription>
                        <CardTitle
                            :class="
                                profitClass(engine.data.instance.pnl.unrealized)
                            "
                        >
                            {{ money(engine.data.instance.pnl.unrealized) }}
                        </CardTitle>
                    </CardHeader>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Activity</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-6">
                        <div v-for="item in activity" :key="item.label">
                            <dt class="text-muted-foreground">
                                {{ item.label }}
                            </dt>
                            <dd class="font-medium">{{ count(item.value) }}</dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <h2 class="text-base font-semibold">Positions</h2>
            <p
                v-if="engine.data.instance.positions.length === 0"
                class="text-sm text-muted-foreground"
            >
                Holds nothing.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Symbol</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Quantity
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Average price
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Realized
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Unrealized
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="position in engine.data.instance.positions"
                            :key="position.symbol"
                            class="border-t"
                        >
                            <td class="px-3 py-2">{{ position.symbol }}</td>
                            <td class="px-3 py-2 text-right">
                                {{ quantity(position.quantity) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ money(position.average_price) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(position.realized_pnl)"
                            >
                                {{ money(position.realized_pnl) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(position.unrealized_pnl)"
                            >
                                {{ money(position.unrealized_pnl) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h2 class="text-base font-semibold">Latest orders</h2>
            <OrdersTable :orders="engine.data.orders" :show-instance="false" />
        </template>
    </div>
</template>
