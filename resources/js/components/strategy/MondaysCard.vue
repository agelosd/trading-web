<script setup lang="ts">
import { computed, ref } from 'vue';
import StateBadge from '@/components/strategy/StateBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { calendarDay, clock, euro, moment, profitClass } from '@/lib/format';
import { ACCOUNTS } from '@/lib/strategy';
import type { Strategy } from '@/types/strategy';

// Every Monday so far: when it decided and traded, and what it has cost and earned in both accounts. On a small screen
// each Monday has a line of its own above its numbers.
const props = defineProps<{ mondays: Strategy['mondays'] }>();

const FEW = 10;

const all = ref(false);

const shown = computed(() =>
    (all.value ? props.mondays : props.mondays.slice(0, FEW)).map((monday) => {
        const { result } = monday;
        const traded = monday.state === 'done' || monday.state === 'trading';

        return {
            ...monday,
            decided: monday.decided_at ? moment(monday.decided_at) : null,
            traded: traded
                ? `${moment(monday.trade_from)} to ${clock(monday.trade_until)}`
                : null,
            kind: [
                result && !result.counts && 'rehearsal',
                result && !result.final && 'result so far',
            ]
                .filter(Boolean)
                .join(', '),
            rows: result
                ? ACCOUNTS.map((account) => ({
                      ...account,
                      ...result.accounts[account.key],
                  }))
                : [null],
            notes: [
                monday.note,
                ...ACCOUNTS.map(({ key }) => {
                    const note = result?.accounts[key].note;

                    return note ? `${key}: ${note}` : '';
                }),
            ].filter(Boolean),
        };
    }),
);
</script>

<template>
    <Card>
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="text-base">All Mondays</CardTitle>
            <CardDescription>
                Costs are fee and gap. "All weeks" is the sum since the first
                week that counts.
            </CardDescription>
        </CardHeader>
        <CardContent class="px-4 sm:px-6">
            <p v-if="!mondays.length" class="text-sm text-muted-foreground">
                None yet.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-right text-muted-foreground">
                        <tr class="align-bottom">
                            <th
                                class="hidden px-3 py-2 text-left font-medium lg:table-cell"
                            >
                                Monday
                            </th>
                            <th
                                class="hidden px-3 py-2 text-left font-medium lg:table-cell"
                            >
                                Decided
                            </th>
                            <th
                                class="hidden px-3 py-2 text-left font-medium lg:table-cell"
                            >
                                Traded
                            </th>
                            <th
                                class="hidden px-3 py-2 font-medium lg:table-cell"
                            >
                                Coins
                            </th>
                            <td class="px-1.5 py-2 sm:px-3"></td>
                            <th class="px-1.5 py-2 font-medium sm:px-3">
                                Traded money
                            </th>
                            <th class="px-1.5 py-2 font-medium sm:px-3">
                                Costs
                            </th>
                            <th class="px-1.5 py-2 font-medium sm:px-3">
                                Result
                            </th>
                            <th class="px-1.5 py-2 font-medium sm:px-3">
                                All weeks
                            </th>
                        </tr>
                    </thead>
                    <tbody
                        v-for="monday in shown"
                        :key="monday.monday"
                        class="border-t"
                    >
                        <tr class="lg:hidden">
                            <th
                                scope="rowgroup"
                                colspan="5"
                                class="px-1.5 pt-3 pb-1 text-left font-medium sm:px-3"
                            >
                                <span class="flex flex-wrap items-center gap-2">
                                    {{ calendarDay(monday.monday) }}
                                    <StateBadge :state="monday.state" />
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                    >
                                        {{ monday.kind }}
                                    </span>
                                </span>
                                <span
                                    v-if="monday.decided"
                                    class="block text-xs font-normal text-muted-foreground"
                                >
                                    {{ monday.coins }} coins, decided
                                    {{ monday.decided }}
                                    <template v-if="monday.traded">
                                        <br />
                                        traded {{ monday.traded }}
                                    </template>
                                </span>
                            </th>
                        </tr>
                        <tr
                            v-for="(row, index) in monday.rows"
                            :key="index"
                            class="text-right align-top whitespace-nowrap tabular-nums"
                        >
                            <template v-if="index === 0">
                                <th
                                    scope="rowgroup"
                                    :rowspan="monday.rows.length"
                                    class="hidden px-3 py-2 text-left font-medium lg:table-cell"
                                >
                                    {{ calendarDay(monday.monday) }}
                                    <span class="mt-1 block">
                                        <StateBadge :state="monday.state" />
                                    </span>
                                    <span
                                        class="mt-1 block text-xs font-normal text-muted-foreground"
                                    >
                                        {{ monday.kind }}
                                    </span>
                                </th>
                                <td
                                    :rowspan="monday.rows.length"
                                    class="hidden px-3 py-2 text-left lg:table-cell"
                                >
                                    {{ monday.decided ?? '–' }}
                                </td>
                                <td
                                    :rowspan="monday.rows.length"
                                    class="hidden px-3 py-2 text-left lg:table-cell"
                                >
                                    {{ monday.traded ?? '–' }}
                                </td>
                                <td
                                    :rowspan="monday.rows.length"
                                    class="hidden px-3 py-2 lg:table-cell"
                                >
                                    {{ monday.coins || '–' }}
                                </td>
                            </template>
                            <template v-if="row">
                                <td class="px-1.5 py-2 text-left sm:px-3">
                                    <span
                                        class="mr-1 inline-block h-0.5 w-3 align-middle"
                                        :style="{ backgroundColor: row.color }"
                                    />
                                    <abbr
                                        :title="row.name"
                                        class="no-underline"
                                    >
                                        {{ row.key }}
                                    </abbr>
                                </td>
                                <td class="px-1.5 py-2 sm:px-3">
                                    {{ euro(row.traded) }}
                                </td>
                                <td class="px-1.5 py-2 sm:px-3">
                                    {{ euro(row.fee + row.gap, true) }}
                                </td>
                                <td
                                    class="px-1.5 py-2 font-medium sm:px-3"
                                    :class="profitClass(row.result)"
                                >
                                    {{ euro(row.result, true) }}
                                </td>
                                <td class="px-1.5 py-2 sm:px-3">
                                    {{ euro(row.together, true) }}
                                </td>
                            </template>
                            <td
                                v-else
                                colspan="5"
                                class="px-1.5 py-2 text-left text-muted-foreground sm:px-3"
                            >
                                no result
                            </td>
                        </tr>
                        <tr v-if="monday.notes.length">
                            <td
                                colspan="9"
                                class="px-1.5 pb-2 text-xs text-muted-foreground sm:px-3"
                            >
                                <p v-for="note in monday.notes" :key="note">
                                    {{ note }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Button
                v-if="mondays.length > FEW"
                variant="outline"
                size="sm"
                class="mt-3"
                @click="all = !all"
            >
                {{ all ? `Show only ${FEW}` : `Show all ${mondays.length}` }}
            </Button>
        </CardContent>
    </Card>
</template>
