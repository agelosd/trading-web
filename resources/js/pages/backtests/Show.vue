<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import EquityChart from '@/components/backtests/EquityChart.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { count, day, decimal, money, percent, profitClass } from '@/lib/format';
import { backtest, backtests } from '@/routes';
import { instance as instanceRoute } from '@/routes/backtest';
import type { BacktestRun } from '@/types/backtests';

const props = defineProps<{
    run: BacktestRun;
}>();

setLayoutProps({
    breadcrumbs: [
        { title: 'Backtests', href: backtests() },
        { title: props.run.name, href: backtest({ run: props.run.name }) },
    ],
});

// Best return first.
const instances = computed(() =>
    [...props.run.instances].sort(
        (a, b) => (b.return_pct ?? -Infinity) - (a.return_pct ?? -Infinity),
    ),
);

const curves = computed(() =>
    props.run.curves.map((curve) => ({
        name: curve.instance,
        points: curve.points,
    })),
);

const period = computed(() => {
    const first = props.run.instances[0];

    return first ? `${day(first.from)} – ${day(first.to)}` : '–';
});

const benchmark = computed(
    () => props.run.instances[0]?.benchmark_return_pct ?? null,
);
</script>

<template>
    <Head :title="run.name" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <h1 class="text-xl font-semibold">{{ run.name }}</h1>
        <p class="text-sm text-muted-foreground">
            {{ period }}, {{ run.instances.length }} instances. Buying and
            holding would have returned
            <span :class="profitClass(benchmark)">{{ percent(benchmark) }}</span
            >.
        </p>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Account value over time</CardTitle>
            </CardHeader>
            <CardContent>
                <EquityChart :curves="curves" />
            </CardContent>
        </Card>

        <div class="overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left text-muted-foreground">
                    <tr>
                        <th class="px-3 py-2 font-medium">Instance</th>
                        <th class="px-3 py-2 font-medium">Strategy</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Net profit
                        </th>
                        <th class="px-3 py-2 text-right font-medium">Return</th>
                        <th class="px-3 py-2 text-right font-medium">Fees</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Max drawdown
                        </th>
                        <th class="px-3 py-2 text-right font-medium">Sharpe</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Round trips
                        </th>
                        <th class="px-3 py-2 text-right font-medium">
                            Win rate
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in instances"
                        :key="row.instance"
                        class="border-t"
                    >
                        <td class="px-3 py-2 font-medium whitespace-nowrap">
                            <Link
                                :href="
                                    instanceRoute({
                                        run: run.name,
                                        instance: row.instance,
                                    })
                                "
                                class="underline-offset-4 hover:underline"
                            >
                                {{ row.instance }}
                            </Link>
                            <Badge
                                v-if="row.ruined"
                                variant="destructive"
                                class="ml-2"
                                title="Lost more than the starting capital: percentages and Sharpe mean little"
                            >
                                ruined
                            </Badge>
                        </td>
                        <td class="px-3 py-2">{{ row.type }}</td>
                        <td
                            class="px-3 py-2 text-right"
                            :class="profitClass(row.net_profit)"
                        >
                            {{ money(row.net_profit) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right"
                            :class="profitClass(row.return_pct)"
                        >
                            {{ percent(row.return_pct) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ money(row.fees_paid) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ percent(row.max_drawdown_pct) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ decimal(row.sharpe) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ count(row.round_trips) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ percent(row.win_rate_pct) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p
            v-if="run.settings"
            class="text-xs break-words text-muted-foreground"
        >
            Settings:
            <span v-for="(value, key) in run.settings" :key="key" class="mr-3">
                {{ key }} = {{ value }}
            </span>
        </p>
    </div>
</template>
