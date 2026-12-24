<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { calendarDay, euro, percent } from '@/lib/format';
import type { StrategyState, WishedCoin, Wishes } from '@/types/strategy';

// What the strategy wants to hold: the newest wish list, largest amounts first, and what has to be bought or sold for it.
const props = defineProps<{
    wishes: Wishes;
    money: number;
    state: StrategyState;
}>();

const FEW = 10;

const all = ref(false);

const rows = computed(() =>
    (all.value ? props.wishes.coins : props.wishes.coins.slice(0, FEW)).map(
        (coin) => ({
            ...coin,
            bet: coin.part > 0 ? 'rise' : coin.part < 0 ? 'fall' : 'closed',
            icon:
                coin.part > 0
                    ? ArrowUpRight
                    : coin.part < 0
                      ? ArrowDownRight
                      : X,
            part: coin.part ? percent(100 * Math.abs(coin.part), 1) : '–',
            trade: [
                coin.change > 0 && 'buy',
                coin.change < 0 && 'sell',
                !coin.before && 'new',
            ]
                .filter(Boolean)
                .join(', '),
            exchanges: coin.exchanges.join(', ') || '–',
        }),
    ),
);

const summary = computed(() => {
    const sum = (coins: WishedCoin[]) =>
        coins.reduce((total, coin) => total + Math.abs(coin.money), 0);
    const rise = props.wishes.coins.filter((coin) => coin.part > 0);
    const fall = props.wishes.coins.filter((coin) => coin.part < 0);
    const part = (100 * (sum(rise) + sum(fall))) / props.money;

    return `${rise.length + fall.length} coins, together ${percent(part)} of the money: ${rise.length} on a rise (${euro(sum(rise))}) and ${fall.length} on a fall (${euro(sum(fall))}).`;
});

const inForce = computed(() => {
    if (props.wishes.state !== 'done') {
        return 'It is not traded yet.';
    }

    return props.state === 'missed'
        ? 'It stays, because this Monday was missed.'
        : '';
});
</script>

<template>
    <Card>
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="text-base">
                Wish list of {{ calendarDay(wishes.monday) }}
            </CardTitle>
            <CardDescription>{{ summary }} {{ inForce }}</CardDescription>
        </CardHeader>
        <CardContent class="px-4 sm:px-6">
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-2 py-2 font-medium sm:px-3">Coin</th>
                            <th class="px-2 py-2 font-medium sm:px-3">
                                Bet on
                            </th>
                            <th
                                class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                            >
                                Part of the money
                            </th>
                            <th
                                class="px-2 py-2 text-right font-medium sm:px-3"
                            >
                                Amount
                            </th>
                            <th
                                class="px-2 py-2 text-right font-medium sm:px-3"
                            >
                                Change
                            </th>
                            <th
                                class="hidden px-3 py-2 font-medium sm:table-cell"
                            >
                                {{ wishes.traded ? 'Held at' : 'Offered by' }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in rows"
                            :key="index"
                            class="border-t"
                        >
                            <td class="px-2 py-2 font-medium sm:px-3">
                                {{ row.coin }}
                                <span
                                    class="block text-xs font-normal text-muted-foreground sm:hidden"
                                >
                                    {{ row.exchanges }}
                                </span>
                            </td>
                            <td class="px-2 py-2 sm:px-3">
                                <span class="inline-flex items-center gap-1">
                                    <component
                                        :is="row.icon"
                                        class="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {{ row.bet }}
                                </span>
                            </td>
                            <td
                                class="hidden px-3 py-2 text-right tabular-nums sm:table-cell"
                            >
                                {{ row.part }}
                            </td>
                            <td
                                class="px-2 py-2 text-right tabular-nums sm:px-3"
                            >
                                {{ euro(Math.abs(row.money)) }}
                                <span
                                    class="block text-xs text-muted-foreground sm:hidden"
                                >
                                    {{ row.part }}
                                </span>
                            </td>
                            <td
                                class="px-2 py-2 text-right whitespace-nowrap tabular-nums sm:px-3"
                            >
                                {{
                                    row.change
                                        ? euro(Math.abs(row.change))
                                        : '–'
                                }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ row.trade }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-2 sm:table-cell">
                                {{ row.exchanges }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <Button
                    v-if="wishes.coins.length > FEW"
                    variant="outline"
                    size="sm"
                    @click="all = !all"
                >
                    {{
                        all
                            ? `Show only ${FEW}`
                            : `Show all ${wishes.coins.length}`
                    }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    {{
                        wishes.before
                            ? `The change is compared with the list of ${calendarDay(wishes.before)}.`
                            : 'There was no list before this one.'
                    }}
                    A bet on a fall grows by selling and shrinks by buying.
                </p>
            </div>
        </CardContent>
    </Card>
</template>
