<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import HistoryHeader from '@/components/history/HistoryHeader.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { dateTime, money, quantity } from '@/lib/format';
import { history as historyRoute } from '@/routes';
import { fills } from '@/routes/history';
import type { Fill, HistoryReading } from '@/types/history';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'History', href: historyRoute() },
            { title: 'Fills', href: fills() },
        ],
    },
});

const props = defineProps<{
    instance: string | null;
    real: boolean;
    limit: number;
    history: HistoryReading<{ instances: string[]; fills: Fill[] }>;
}>();

// Reload the page with changed filters.
function filter(changes: { instance?: string | null; real?: boolean }): void {
    const instance =
        changes.instance === undefined ? props.instance : changes.instance;
    const real = changes.real === undefined ? props.real : changes.real;
    const query: Record<string, string> = {};
    if (instance) {
        query.instance = instance;
    }
    if (real) {
        query.real = '1';
    }

    router.visit(fills({ query }), { preserveScroll: true });
}

function onInstance(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    filter({ instance: value === '' ? null : value });
}
</script>

<template>
    <Head title="History: fills" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <HistoryHeader title="History" :reading="history" />

        <template v-if="history.readable">
            <div class="flex flex-wrap items-center gap-4 text-sm">
                <label class="flex items-center gap-2">
                    Instance
                    <select
                        class="rounded-md border bg-background px-2 py-1"
                        :value="instance ?? ''"
                        @change="onInstance"
                    >
                        <option value="">all</option>
                        <option
                            v-for="id in history.data.instances"
                            :key="id"
                            :value="id"
                        >
                            {{ id }}
                        </option>
                    </select>
                </label>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox
                        :model-value="real"
                        @update:model-value="filter({ real: $event === true })"
                    />
                    Real fills only (no dry runs)
                </Label>
                <span class="text-xs text-muted-foreground">
                    The latest {{ limit }} fills, newest first.
                </span>
            </div>

            <p
                v-if="history.data.fills.length === 0"
                class="text-sm text-muted-foreground"
            >
                No fills.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Time</th>
                            <th class="px-3 py-2 font-medium">Instance</th>
                            <th class="px-3 py-2 font-medium">Symbol</th>
                            <th class="px-3 py-2 font-medium">Side</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Quantity
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Price
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Fee
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(fill, index) in history.data.fills"
                            :key="index"
                            class="border-t"
                        >
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ dateTime(fill.time) }}
                            </td>
                            <td class="px-3 py-2">
                                {{ fill.instance }}
                                <span
                                    v-if="fill.simulated"
                                    class="text-xs text-muted-foreground"
                                >
                                    (dry run)
                                </span>
                            </td>
                            <td class="px-3 py-2">{{ fill.symbol }}</td>
                            <td
                                class="px-3 py-2"
                                :class="
                                    fill.side === 'buy'
                                        ? 'text-green-600 dark:text-green-500'
                                        : 'text-red-600 dark:text-red-500'
                                "
                            >
                                {{ fill.side }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ quantity(fill.quantity) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ money(fill.price) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ quantity(fill.fee) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
