<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import EngineReadingStatus from '@/components/engine/EngineReadingStatus.vue';
import InstanceControls from '@/components/engine/InstanceControls.vue';
import StatusBadge from '@/components/engine/StatusBadge.vue';
import { count, equityChange, money, profitClass } from '@/lib/format';
import { instance, instances } from '@/routes';
import type { EngineReading, Instance } from '@/types/engine';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Instances', href: instances() }],
    },
});

defineProps<{
    engine: EngineReading<Instance[]>;
}>();

usePoll(5000, { only: ['engine'] });
</script>

<template>
    <Head title="Instances" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <EngineReadingStatus title="Instances" :reading="engine" />

        <template v-if="engine.reachable">
            <p
                v-if="engine.data.length === 0"
                class="text-sm text-muted-foreground"
            >
                The engine runs no strategy instances.
            </p>

            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Instance</th>
                            <th class="px-3 py-2 font-medium">Strategy</th>
                            <th class="px-3 py-2 font-medium">Symbols</th>
                            <th class="px-3 py-2 font-medium">Mode</th>
                            <th class="px-3 py-2 font-medium">Status</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Budget
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Equity
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Today
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Realized
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Unrealized
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Open orders
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Fills
                            </th>
                            <th class="px-3 py-2" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in engine.data"
                            :key="row.id"
                            class="border-t"
                        >
                            <td class="px-3 py-2 font-medium">
                                <Link
                                    :href="instance({ id: row.id })"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ row.id }}
                                </Link>
                            </td>
                            <td class="px-3 py-2">{{ row.type }}</td>
                            <td class="px-3 py-2">
                                {{ row.symbols.join(', ') }}
                            </td>
                            <td class="px-3 py-2">{{ row.mode }}</td>
                            <td class="px-3 py-2">
                                <StatusBadge :status="row.status" />
                                <div
                                    v-if="row.error"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ row.error }}
                                </div>
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ money(row.money.budget) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(equityChange(row.money))"
                            >
                                {{ money(row.money.equity) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(row.pnl.today)"
                            >
                                {{ money(row.pnl.today) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(row.pnl.realized)"
                            >
                                {{ money(row.pnl.realized) }}
                            </td>
                            <td
                                class="px-3 py-2 text-right"
                                :class="profitClass(row.pnl.unrealized)"
                            >
                                {{ money(row.pnl.unrealized) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ count(row.open_orders) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ count(row.metrics.fills) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                <InstanceControls
                                    :id="row.id"
                                    :status="row.status"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
