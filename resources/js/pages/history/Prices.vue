<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import HistoryHeader from '@/components/history/HistoryHeader.vue';
import PriceChart from '@/components/history/PriceChart.vue';
import RangePicker from '@/components/history/RangePicker.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { money, percent, profitClass } from '@/lib/format';
import { history as historyRoute } from '@/routes';
import type { Candle, HistoryReading, RangeOption } from '@/types/history';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: historyRoute() }],
    },
});

const props = defineProps<{
    ranges: RangeOption[];
    range: string;
    history: HistoryReading<{
        symbols: string[];
        symbol: string | null;
        candles: Candle[];
    }>;
}>();

const candles = computed(() =>
    props.history.readable ? props.history.data.candles : [],
);

// First and last candle of the range: where the price went.
const summary = computed(() => {
    const first = candles.value[0];
    const last = candles.value[candles.value.length - 1];
    if (!first || !last) {
        return null;
    }

    return {
        last: last.close,
        change: ((last.close - first.open) / first.open) * 100,
        until: new Date(last.time * 1000).toLocaleString(),
    };
});
</script>

<template>
    <Head title="History: prices" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <HistoryHeader title="History" :reading="history" />

        <template v-if="history.readable">
            <p
                v-if="history.data.symbol === null"
                class="text-sm text-muted-foreground"
            >
                No price history stored yet. The backtester downloads it into
                the engine's database.
            </p>

            <template v-else>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-1">
                        <Button
                            v-for="symbol in history.data.symbols"
                            :key="symbol"
                            :variant="
                                symbol === history.data.symbol
                                    ? 'default'
                                    : 'outline'
                            "
                            size="sm"
                            as-child
                        >
                            <Link
                                :href="
                                    historyRoute({ query: { symbol, range } })
                                "
                            >
                                {{ symbol }}
                            </Link>
                        </Button>
                    </div>
                    <RangePicker
                        :ranges="ranges"
                        :range="range"
                        :route="historyRoute"
                        :query="{ symbol: history.data.symbol }"
                    />
                </div>

                <p v-if="summary" class="text-sm">
                    <span class="font-medium">{{ money(summary.last) }}</span>
                    <span class="ml-2" :class="profitClass(summary.change)">
                        {{ percent(summary.change) }}
                    </span>
                    <span class="ml-2 text-muted-foreground">
                        over the range, last stored price at
                        {{ summary.until }}
                    </span>
                </p>

                <Card>
                    <CardContent>
                        <PriceChart :candles="history.data.candles" />
                    </CardContent>
                </Card>
            </template>
        </template>
    </div>
</template>
