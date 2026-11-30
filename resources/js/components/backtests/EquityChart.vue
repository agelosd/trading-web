<script setup lang="ts">
import { ColorType, createChart, LineSeries } from 'lightweight-charts';
import type { IChartApi, UTCTimestamp } from 'lightweight-charts';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { EquityPoint } from '@/types/backtests';

// One or more profit curves on one time axis (TradingView's lightweight-charts).
const props = defineProps<{
    curves: { name: string; points: EquityPoint[] }[];
    height?: number;
}>();

const COLORS = [
    '#2563eb',
    '#16a34a',
    '#dc2626',
    '#9333ea',
    '#ea580c',
    '#0891b2',
    '#ca8a04',
    '#db2777',
];

const container = ref<HTMLDivElement>();
let chart: IChartApi | null = null;

function color(index: number): string {
    return COLORS[index % COLORS.length];
}

function draw(): void {
    chart?.remove();
    if (!container.value) {
        return;
    }

    // Text and grid follow the page's light or dark theme.
    const textColor = getComputedStyle(container.value).color;
    chart = createChart(container.value, {
        height: props.height ?? 360,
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
        timeScale: { borderVisible: false },
    });

    props.curves.forEach((curve, index) => {
        const series = chart!.addSeries(LineSeries, {
            color: color(index),
            lineWidth: 2,
            title: props.curves.length > 1 ? curve.name : '',
            priceFormat: { type: 'price', precision: 0, minMove: 1 },
        });
        series.setData(
            curve.points.map((point) => ({
                time: point.time as UTCTimestamp,
                value: point.equity,
            })),
        );
    });

    chart.timeScale().fitContent();
}

onMounted(draw);
watch(() => props.curves, draw);
onBeforeUnmount(() => chart?.remove());
</script>

<template>
    <div>
        <div ref="container" class="w-full text-muted-foreground" />
        <div
            v-if="curves.length > 1"
            class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs"
        >
            <span
                v-for="(curve, index) in curves"
                :key="curve.name"
                class="flex items-center gap-1"
            >
                <span
                    class="inline-block size-2.5 rounded-full"
                    :style="{ backgroundColor: color(index) }"
                />
                {{ curve.name }}
            </span>
        </div>
    </div>
</template>
