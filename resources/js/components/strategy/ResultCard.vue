<script setup lang="ts">
import { computed } from 'vue';
import ResultChart from '@/components/strategy/ResultChart.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { calendarDay, euro, moment, profitClass } from '@/lib/format';
import { ACCOUNTS } from '@/lib/strategy';
import type { ResultSummary } from '@/types/strategy';

// What the strategy has earned with play money: all weeks that count together, the latest week with its parts, and the curve.
const props = defineProps<{ result: ResultSummary; money: number }>();

const PARTS = [
    { key: 'price', label: 'Change of the prices' },
    { key: 'payments', label: 'Payments' },
    { key: 'fee', label: 'Fee' },
    { key: 'gap', label: 'Gap' },
] as const;

const together = computed(
    () => props.result.curve[props.result.curve.length - 1] ?? null,
);

const weeks = computed(() => {
    const { weeks, latest } = props.result;
    if (weeks === 1) {
        return latest?.final ? '1 week' : '1 week, not over yet';
    }

    return `${weeks} weeks${latest?.final ? '' : ', the last one is not over yet'}`;
});
</script>

<template>
    <Card>
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="text-base">Result</CardTitle>
            <CardDescription>
                Play money, nothing is really bought or sold. Every week begins
                with {{ euro(money) }}. A shows whether the strategy still
                works, B what would really be left.
            </CardDescription>
        </CardHeader>
        <CardContent class="px-4 sm:px-6">
            <p
                v-if="result.latest === null"
                class="text-sm text-muted-foreground"
            >
                No result yet. The first one comes a minute after the first
                trading hour.
            </p>
            <template v-else>
                <table class="w-full max-w-3xl text-sm">
                    <thead>
                        <tr class="align-bottom">
                            <td></td>
                            <th
                                v-for="account in ACCOUNTS"
                                :key="account.key"
                                scope="col"
                                class="w-[31%] pb-2 pl-3 text-right font-medium"
                            >
                                <span
                                    class="mr-1 inline-block h-0.5 w-3 align-middle"
                                    :style="{ backgroundColor: account.color }"
                                />
                                {{ account.key }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ account.name }}
                                </span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="tabular-nums">
                        <tr class="border-t">
                            <th scope="row" class="py-3 text-left font-medium">
                                <template v-if="result.since">
                                    Since {{ calendarDay(result.since) }}
                                    <span
                                        class="block text-xs font-normal text-muted-foreground"
                                    >
                                        {{ weeks }}
                                    </span>
                                </template>
                                <template v-else>
                                    No week that counts yet
                                </template>
                            </th>
                            <td
                                v-for="account in ACCOUNTS"
                                :key="account.key"
                                class="py-3 pl-3 text-right text-lg font-semibold whitespace-nowrap sm:text-2xl"
                                :class="profitClass(together?.[account.key])"
                            >
                                {{ euro(together?.[account.key], true) }}
                            </td>
                        </tr>
                        <tr class="border-t">
                            <th
                                scope="row"
                                class="pt-3 pb-1 text-left font-medium"
                            >
                                Week from
                                {{ calendarDay(result.latest.monday) }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ result.latest.final ? 'final' : 'so far'
                                    }}{{
                                        result.latest.counts
                                            ? ''
                                            : ', rehearsal, does not count'
                                    }}
                                </span>
                            </th>
                            <td
                                v-for="account in ACCOUNTS"
                                :key="account.key"
                                class="pt-3 pb-1 pl-3 text-right text-base font-semibold"
                                :class="
                                    profitClass(
                                        result.latest.accounts[account.key]
                                            .result,
                                    )
                                "
                            >
                                {{
                                    euro(
                                        result.latest.accounts[account.key]
                                            .result,
                                        true,
                                    )
                                }}
                            </td>
                        </tr>
                        <tr
                            v-for="part in PARTS"
                            :key="part.key"
                            class="text-muted-foreground"
                        >
                            <th
                                scope="row"
                                class="py-0.5 pl-4 text-left font-normal"
                            >
                                {{ part.label }}
                            </th>
                            <td
                                v-for="account in ACCOUNTS"
                                :key="account.key"
                                class="py-0.5 pl-3 text-right"
                            >
                                {{
                                    euro(
                                        result.latest.accounts[account.key][
                                            part.key
                                        ],
                                        true,
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="mt-3 text-xs text-muted-foreground">
                    Calculated until {{ moment(result.latest.until) }}. Payments
                    go between those who bet on a rise and those who bet on a
                    fall. The gap is what we lose because we never get the
                    middle price.
                </p>
                <template v-if="result.curve.length">
                    <h4
                        class="mt-6 mb-2 flex flex-wrap items-center gap-x-4 text-sm font-medium"
                    >
                        All weeks together
                        <span
                            v-for="account in ACCOUNTS"
                            :key="account.key"
                            class="flex items-center gap-1 text-xs font-normal text-muted-foreground"
                        >
                            <span
                                class="h-0.5 w-3"
                                :style="{ backgroundColor: account.color }"
                            />
                            {{ account.key }} {{ account.name }}
                        </span>
                    </h4>
                    <ResultChart :points="result.curve" />
                </template>
            </template>
        </CardContent>
    </Card>
</template>
