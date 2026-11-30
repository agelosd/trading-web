<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { dateTime, day, percent, profitClass } from '@/lib/format';
import { backtest, backtests } from '@/routes';
import type { BacktestRunListItem } from '@/types/backtests';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Backtests', href: backtests() }],
    },
});

defineProps<{
    folder: string;
    runs: BacktestRunListItem[];
}>();
</script>

<template>
    <Head title="Backtests" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold">Backtests</h1>
        <p class="text-sm text-muted-foreground">
            Runs of <code>trading_backtest</code> found in {{ folder }}.
        </p>

        <p v-if="runs.length === 0" class="text-sm text-muted-foreground">
            No runs yet.
        </p>

        <div v-else class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-3 py-2 font-medium">Run</th>
                        <th class="px-3 py-2 font-medium">Period</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Instances
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Best return
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Buy and hold
                        </th>
                        <th class="px-3 py-2 font-medium">Written</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="run in runs" :key="run.name" class="border-t">
                        <td class="px-3 py-2 font-medium">
                            <Link
                                :href="backtest({ run: run.name })"
                                class="underline-offset-4 hover:underline"
                            >
                                {{ run.name }}
                            </Link>
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ day(run.from) }} – {{ day(run.to) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ run.instances }}
                        </td>
                        <td
                            class="px-3 py-2 text-right"
                            :class="profitClass(run.best_return_pct)"
                        >
                            {{ percent(run.best_return_pct) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right"
                            :class="profitClass(run.benchmark_return_pct)"
                        >
                            {{ percent(run.benchmark_return_pct) }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ dateTime(run.written_at) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
