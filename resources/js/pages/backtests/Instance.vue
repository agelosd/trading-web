<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import EquityChart from '@/components/backtests/EquityChart.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    count,
    dateTime,
    day,
    decimal,
    money,
    percent,
    profitClass,
    quantity,
} from '@/lib/format';
import { backtest, backtests } from '@/routes';
import { instance as instanceRoute } from '@/routes/backtest';
import type { BacktestInstance } from '@/types/backtests';

const props = defineProps<{
    result: BacktestInstance;
}>();

const report = computed(() => props.result.report);

setLayoutProps({
    breadcrumbs: [
        { title: 'Backtests', href: backtests() },
        { title: props.result.run, href: backtest({ run: props.result.run }) },
        {
            title: props.result.report.instance,
            href: instanceRoute({
                run: props.result.run,
                instance: props.result.report.instance,
            }),
        },
    ],
});

const headline = computed(() => [
    {
        label: 'Net profit',
        value: money(report.value.net_profit),
        profit: report.value.net_profit,
    },
    {
        label: 'Return',
        value: percent(report.value.return_pct),
        profit: report.value.return_pct,
    },
    {
        label: 'Buy and hold',
        value: percent(report.value.benchmark_return_pct),
        profit: report.value.benchmark_return_pct,
    },
    { label: 'Fees paid', value: money(report.value.fees_paid), profit: null },
]);

const details = computed(() => [
    { label: 'Max drawdown', value: percent(report.value.max_drawdown_pct) },
    { label: 'Sharpe', value: decimal(report.value.sharpe) },
    { label: 'Round trips', value: count(report.value.round_trips) },
    { label: 'Win rate', value: percent(report.value.win_rate_pct) },
    {
        label: 'Average round trip',
        value: money(report.value.average_round_trip),
    },
    { label: 'Time in the market', value: percent(report.value.exposure_pct) },
    { label: 'Fills', value: count(report.value.fills) },
    { label: 'Starting capital', value: money(report.value.capital) },
]);

const params = computed(() =>
    Object.entries(report.value.params)
        .map(([key, value]) => `${key} = ${value}`)
        .join(', '),
);
</script>

<template>
    <Head :title="report.instance" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div>
            <h1 class="text-xl font-semibold">{{ report.instance }}</h1>
            <p class="text-sm text-muted-foreground">
                {{ report.type }} on {{ report.symbols.join(', ') }},
                {{ day(report.from) }} – {{ day(report.to) }}.
                {{ params }}
            </p>
        </div>

        <Alert v-if="report.ruined" variant="destructive">
            <AlertTitle>Ruined</AlertTitle>
            <AlertDescription>
                This instance lost more than its starting capital, so the
                percentages and the Sharpe ratio mean little.
            </AlertDescription>
        </Alert>
        <Alert v-if="report.error" variant="destructive">
            <AlertTitle>The strategy failed</AlertTitle>
            <AlertDescription>{{ report.error }}</AlertDescription>
        </Alert>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <Card v-for="item in headline" :key="item.label">
                <CardHeader>
                    <CardDescription>{{ item.label }}</CardDescription>
                    <CardTitle :class="profitClass(item.profit)">
                        {{ item.value }}
                    </CardTitle>
                </CardHeader>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Account value over time</CardTitle>
            </CardHeader>
            <CardContent>
                <EquityChart
                    :curves="[{ name: report.instance, points: result.equity }]"
                />
            </CardContent>
        </Card>

        <Card>
            <CardContent>
                <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                    <div v-for="item in details" :key="item.label">
                        <dt class="text-muted-foreground">{{ item.label }}</dt>
                        <dd class="font-medium">{{ item.value }}</dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <h2 class="text-base font-semibold">
            Round trips ({{ result.round_trips.length }})
        </h2>
        <p
            v-if="result.round_trips.length === 0"
            class="text-sm text-muted-foreground"
        >
            None.
        </p>
        <div v-else class="max-h-96 overflow-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="sticky top-0 bg-muted text-left text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Opened</th>
                        <th class="px-3 py-2 font-medium">Closed</th>
                        <th class="px-3 py-2 font-medium">Direction</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Quantity
                        </th>
                        <th class="px-3 py-2 text-right font-medium">Entry</th>
                        <th class="px-3 py-2 text-right font-medium">Exit</th>
                        <th class="px-3 py-2 text-right font-medium">Profit</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(trip, index) in result.round_trips"
                        :key="index"
                        class="border-t"
                    >
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ dateTime(trip.opened) }}
                        </td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ dateTime(trip.closed) }}
                        </td>
                        <td class="px-3 py-2">{{ trip.direction }}</td>
                        <td class="px-3 py-2 text-right">
                            {{ quantity(trip.quantity) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ money(trip.entry_price) }}
                        </td>
                        <td class="px-3 py-2 text-right">
                            {{ money(trip.exit_price) }}
                        </td>
                        <td
                            class="px-3 py-2 text-right"
                            :class="profitClass(trip.profit)"
                        >
                            {{ money(trip.profit) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h2 class="text-base font-semibold">
            Fills ({{ result.fills.length }})
        </h2>
        <p
            v-if="result.fills.length === 0"
            class="text-sm text-muted-foreground"
        >
            None.
        </p>
        <div v-else class="max-h-96 overflow-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead
                    class="sticky top-0 bg-muted text-left text-muted-foreground"
                >
                    <tr>
                        <th class="px-3 py-2 font-medium">Time</th>
                        <th class="px-3 py-2 font-medium">Symbol</th>
                        <th class="px-3 py-2 font-medium">Side</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Quantity
                        </th>
                        <th class="px-3 py-2 text-right font-medium">Price</th>
                        <th class="px-3 py-2 text-right font-medium">Fee</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(fill, index) in result.fills"
                        :key="index"
                        class="border-t"
                    >
                        <td class="px-3 py-2 whitespace-nowrap">
                            {{ dateTime(fill.time) }}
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
                            {{ money(fill.fee_usd) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
