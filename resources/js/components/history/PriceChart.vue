<script setup lang="ts">
import {
    CandlestickSeries,
    ColorType,
    createChart,
    HistogramSeries,
} from 'lightweight-charts';
import type { IChartApi, UTCTimestamp } from 'lightweight-charts';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Candle } from '@/types/history';

// Candles with the traded volume underneath (TradingView's lightweight-charts).
const props = defineProps<{
    candles: Candle[];
    height?: number;
}>();

const UP = '#16a34a';
const DOWN = '#dc2626';

const container = ref<HTMLDivElement>();
let chart: IChartApi | null = null;

function draw(): void {
    chart?.remove();
    if (!container.value) {
        return;
    }

    const textColor = getComputedStyle(container.value).color;
    chart = createChart(container.value, {
        height: props.height ?? 420,
        autoSize: true,
        layout: {
            background: { type: ColorType.Solid, color: 'transparent' },
            textColor,
        },
        grid: {
            vertLines: { color: 'rgba(128, 128, 128, 0.15)' },
            horzLines: { color: 'rgba(128, 128, 128, 0.15)' },
        },
        rightPriceScale: { borderVisible: false },
        timeScale: { borderVisible: false, timeVisible: true },
    });

    const prices = chart.addSeries(CandlestickSeries, {
        upColor: UP,
        downColor: DOWN,
        borderVisible: false,
        wickUpColor: UP,
        wickDownColor: DOWN,
    });
    prices.setData(
        props.candles.map((candle) => ({
            time: candle.time as UTCTimestamp,
            open: candle.open,
            high: candle.high,
            low: candle.low,
            close: candle.close,
        })),
    );

    // Volume on its own scale in the bottom fifth of the chart.
    const volume = chart.addSeries(HistogramSeries, {
        priceScaleId: 'volume',
        priceFormat: { type: 'volume' },
    });
    volume.priceScale().applyOptions({ scaleMargins: { top: 0.8, bottom: 0 } });
    volume.setData(
        props.candles.map((candle) => ({
            time: candle.time as UTCTimestamp,
            value: candle.volume,
            color:
                candle.close >= candle.open
                    ? 'rgba(22, 163, 74, 0.35)'
                    : 'rgba(220, 38, 38, 0.35)',
        })),
    );

    chart.timeScale().fitContent();
}

onMounted(draw);
watch(() => props.candles, draw);
onBeforeUnmount(() => chart?.remove());
</script>

<template>
    <div ref="container" class="w-full text-muted-foreground" />
</template>
