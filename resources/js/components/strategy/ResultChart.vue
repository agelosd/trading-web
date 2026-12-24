<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref } from 'vue';
import { calendarDay, euro, moment } from '@/lib/format';
import { ACCOUNTS } from '@/lib/strategy';
import type { CurvePoint } from '@/types/strategy';

// What all weeks that count have brought together, with one point for the end of every week. The same numbers are in the
// table of all Mondays.
const props = defineProps<{ points: CurvePoint[] }>();

const HEIGHT = 240;
const SPACE = { left: 68, right: 24, top: 12, bottom: 28 };
const DATE_WIDTH = 72;

const box = ref<HTMLElement>();
const { width } = useElementSize(box);

const times = computed(() =>
    props.points.map((point) => Date.parse(point.time)),
);

// Round numbers around all values, always with zero: 0, 500, 1,000 ...
const levels = computed(() => {
    const values = props.points.flatMap((point) => [point.A, point.B, 0]);
    const [low, high] = [Math.min(...values), Math.max(...values)];
    const rough = Math.max(1, (high - low) / 4);
    const size = 10 ** Math.floor(Math.log10(rough));
    const step = size * ([1, 2, 5].find((one) => one * size >= rough) ?? 10);
    const from = Math.floor(low / step);
    const to = Math.max(from + 1, Math.ceil(high / step));

    return Array.from({ length: to - from + 1 }, (_, i) => (from + i) * step);
});

function x(time: number): number {
    const [first, last] = [times.value[0], times.value[times.value.length - 1]];

    return (
        SPACE.left +
        ((time - first) / (last - first)) *
            (width.value - SPACE.left - SPACE.right)
    );
}

function y(value: number): number {
    const [low, high] = [
        levels.value[0],
        levels.value[levels.value.length - 1],
    ];

    return (
        SPACE.top +
        ((high - value) / (high - low)) * (HEIGHT - SPACE.top - SPACE.bottom)
    );
}

// A lies below B and is wider, so both can be seen where they are almost the same.
const lines = computed(() =>
    ACCOUNTS.map((account) => ({
        ...account,
        path: props.points
            .map(
                (point, i) =>
                    `${i ? 'L' : 'M'}${x(times.value[i])},${y(point[account.key])}`,
            )
            .join(''),
    })),
);

// As many dates as fit, always with the last one.
const dates = computed(() => {
    const shown: { at: number; text: string }[] = [];
    for (let i = times.value.length - 1; i >= 0; i--) {
        const at = x(times.value[i]);
        if (!shown.length || shown[shown.length - 1].at - at >= DATE_WIDTH) {
            shown.push({
                at,
                text: calendarDay(props.points[i].time).slice(0, -5),
            });
        }
    }

    return shown;
});

// The point under the finger, the mouse or the arrow keys.
const active = ref<number | null>(null);

const chosen = computed(() =>
    active.value === null ? null : (props.points[active.value] ?? null),
);

function follow(event: PointerEvent): void {
    const left =
        event.clientX -
        (event.currentTarget as Element).getBoundingClientRect().left;
    const distances = times.value.map((time) => Math.abs(x(time) - left));
    active.value = distances.indexOf(Math.min(...distances));
}

function move(steps: number): void {
    const last = props.points.length - 1;
    active.value = Math.min(
        last,
        Math.max(0, (active.value ?? last + 1) + steps),
    );
}
</script>

<template>
    <div ref="box" class="relative">
        <svg
            v-if="width > 0"
            :width="width"
            :height="HEIGHT"
            class="block touch-pan-y rounded text-xs text-muted-foreground outline-offset-4"
            role="img"
            tabindex="0"
            aria-label="All weeks together, week by week. The table of all Mondays below has the same numbers."
            @pointermove="follow"
            @pointerdown="follow"
            @pointerleave="active = null"
            @blur="active = null"
            @keydown.left.prevent="move(-1)"
            @keydown.right.prevent="move(1)"
        >
            <g v-for="level in levels" :key="level">
                <line
                    :x1="SPACE.left"
                    :x2="width - SPACE.right"
                    :y1="y(level)"
                    :y2="y(level)"
                    :class="
                        level === 0
                            ? 'stroke-muted-foreground/60'
                            : 'stroke-border'
                    "
                />
                <text
                    :x="SPACE.left - 8"
                    :y="y(level)"
                    dy="0.32em"
                    text-anchor="end"
                    fill="currentColor"
                    class="tabular-nums"
                >
                    {{ euro(level) }}
                </text>
            </g>
            <text
                v-for="date in dates"
                :key="date.at"
                :x="date.at"
                :y="HEIGHT - 8"
                text-anchor="middle"
                fill="currentColor"
            >
                {{ date.text }}
            </text>
            <line
                v-if="active !== null && chosen"
                :x1="x(times[active])"
                :x2="x(times[active])"
                :y1="SPACE.top"
                :y2="HEIGHT - SPACE.bottom"
                class="stroke-muted-foreground"
            />
            <path
                v-for="line in lines"
                :key="line.key"
                :d="line.path"
                :stroke="line.color"
                fill="none"
                :stroke-width="line.key === 'A' ? 4 : 2"
                stroke-linejoin="round"
                stroke-linecap="round"
            />
            <circle
                v-for="line in lines"
                :key="line.key"
                :cx="x(times[active ?? times.length - 1])"
                :cy="y((chosen ?? points[points.length - 1])[line.key])"
                :fill="line.color"
                :r="line.key === 'A' ? 6 : 5"
                stroke-width="2"
                class="stroke-card"
            />
        </svg>
        <div
            v-if="active !== null && chosen"
            class="pointer-events-none absolute top-3 rounded-lg border bg-popover px-3 py-2 text-xs shadow-md"
            :style="
                x(times[active]) < width / 2
                    ? { left: `${x(times[active]) + 12}px` }
                    : { right: `${width - x(times[active]) + 12}px` }
            "
        >
            <div class="text-muted-foreground">{{ moment(chosen.time) }}</div>
            <div
                v-for="line in lines"
                :key="line.key"
                class="flex items-center gap-2"
            >
                <span
                    class="h-0.5 w-3"
                    :style="{ backgroundColor: line.color }"
                />
                <span class="text-sm font-semibold tabular-nums">
                    {{ euro(chosen[line.key], true) }}
                </span>
                <span class="text-muted-foreground">{{ line.key }}</span>
            </div>
        </div>
    </div>
</template>
