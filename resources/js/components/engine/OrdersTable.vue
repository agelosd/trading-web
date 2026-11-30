<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { cancelOrder } from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import StatusBadge from '@/components/engine/StatusBadge.vue';
import { money, quantity, timeFromMs } from '@/lib/format';
import { instance } from '@/routes';
import type { Order } from '@/types/engine';

// Orders still waiting at the broker can be canceled.
const OPEN = ['submitted', 'accepted', 'partially_filled'];

defineProps<{
    orders: Order[];
    showInstance: boolean;
}>();
</script>

<template>
    <p v-if="orders.length === 0" class="text-sm text-muted-foreground">
        No orders.
    </p>

    <div v-else class="overflow-x-auto rounded-xl border">
        <table class="w-full text-sm">
            <thead class="bg-muted/50 text-left text-muted-foreground">
                <tr>
                    <th class="px-3 py-2 font-medium">Updated</th>
                    <th v-if="showInstance" class="px-3 py-2 font-medium">
                        Instance
                    </th>
                    <th class="px-3 py-2 font-medium">Symbol</th>
                    <th class="px-3 py-2 font-medium">Side</th>
                    <th class="px-3 py-2 text-right font-medium">Quantity</th>
                    <th class="px-3 py-2 font-medium">Type</th>
                    <th class="px-3 py-2 font-medium">Status</th>
                    <th class="px-3 py-2 text-right font-medium">Filled</th>
                    <th class="px-3 py-2 text-right font-medium">Fill price</th>
                    <th class="px-3 py-2 font-medium">Note</th>
                    <th class="px-3 py-2" />
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="order in orders"
                    :key="order.client_order_id"
                    class="border-t"
                >
                    <td class="px-3 py-2 whitespace-nowrap">
                        {{ timeFromMs(order.updated_ms) }}
                    </td>
                    <td v-if="showInstance" class="px-3 py-2">
                        <Link
                            v-if="order.instance && order.instance !== 'manual'"
                            :href="instance({ id: order.instance })"
                            class="underline-offset-4 hover:underline"
                        >
                            {{ order.instance }}
                        </Link>
                        <span v-else>{{ order.instance || 'manual' }}</span>
                    </td>
                    <td class="px-3 py-2">{{ order.symbol }}</td>
                    <td
                        class="px-3 py-2"
                        :class="
                            order.side === 'buy'
                                ? 'text-green-600 dark:text-green-500'
                                : 'text-red-600 dark:text-red-500'
                        "
                    >
                        {{ order.side }}
                    </td>
                    <td class="px-3 py-2 text-right">
                        {{ quantity(order.qty) }}
                    </td>
                    <td class="px-3 py-2">
                        {{ order.type }}
                        <span v-if="order.limit_price !== null">
                            at {{ money(order.limit_price) }}
                        </span>
                        <span
                            v-if="order.simulated"
                            class="text-xs text-muted-foreground"
                        >
                            (simulated)
                        </span>
                    </td>
                    <td class="px-3 py-2">
                        <StatusBadge :status="order.status" />
                    </td>
                    <td class="px-3 py-2 text-right">
                        {{ quantity(order.filled_qty) }}
                    </td>
                    <td class="px-3 py-2 text-right">
                        {{
                            order.filled_qty
                                ? money(order.average_fill_price)
                                : '–'
                        }}
                    </td>
                    <td class="px-3 py-2 text-muted-foreground">
                        {{ order.reason }}
                    </td>
                    <td class="px-3 py-2 text-right">
                        <ConfirmAction
                            v-if="OPEN.includes(order.status)"
                            :action="
                                cancelOrder({
                                    clientOrderId: order.client_order_id,
                                })
                            "
                            label="Cancel"
                            :title="`Cancel this ${order.side} order for ${order.symbol}?`"
                            description="The engine asks Alpaca to cancel it. Whatever was filled already stays filled."
                            confirm-label="Cancel the order"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
