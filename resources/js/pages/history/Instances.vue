<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import EquityChart from '@/components/backtests/EquityChart.vue';
import HistoryHeader from '@/components/history/HistoryHeader.vue';
import RangePicker from '@/components/history/RangePicker.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { dateTime } from '@/lib/format';
import { history as historyRoute } from '@/routes';
import { instances } from '@/routes/history';
import type {
    HistoryReading,
    InstanceRun,
    ProfitCurve,
    RangeOption,
} from '@/types/history';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'History', href: historyRoute() },
            { title: 'Instances', href: instances() },
        ],
    },
});

const props = defineProps<{
    ranges: RangeOption[];
    range: string;
    history: HistoryReading<{ curves: ProfitCurve[]; runs: InstanceRun[] }>;
}>();

const curves = computed(() =>
    props.history.readable
        ? props.history.data.curves.map((curve) => ({
              name: curve.simulated
                  ? `${curve.instance} (dry run)`
                  : curve.instance,
              points: curve.points,
          }))
        : [],
);
</script>

<template>
    <Head title="History: instances" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <HistoryHeader title="History" :reading="history" />

        <template v-if="history.readable">
            <Card>
                <CardHeader class="flex flex-row items-center justify-between">
                    <CardTitle class="text-base">
                        Profit of each instance (realized + unrealized)
                    </CardTitle>
                    <RangePicker
                        :ranges="ranges"
                        :range="range"
                        :route="instances"
                    />
                </CardHeader>
                <CardContent>
                    <p
                        v-if="curves.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No profit records in this range. The engine writes them
                        while instances run.
                    </p>
                    <EquityChart v-else :curves="curves" />
                </CardContent>
            </Card>

            <h2 class="text-base font-semibold">Latest runs</h2>
            <p
                v-if="history.data.runs.length === 0"
                class="text-sm text-muted-foreground"
            >
                No instance has run yet.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Instance</th>
                            <th class="px-3 py-2 font-medium">Strategy</th>
                            <th class="px-3 py-2 font-medium">Symbols</th>
                            <th class="px-3 py-2 font-medium">Mode</th>
                            <th class="px-3 py-2 font-medium">Started</th>
                            <th class="px-3 py-2 font-medium">Ended</th>
                            <th class="px-3 py-2 font-medium">Outcome</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="run in history.data.runs"
                            :key="`${run.instance}-${run.started_at}`"
                            class="border-t"
                        >
                            <td class="px-3 py-2 font-medium">
                                {{ run.instance }}
                            </td>
                            <td class="px-3 py-2">{{ run.type }}</td>
                            <td class="px-3 py-2">
                                {{ run.symbols.join(', ') }}
                            </td>
                            <td class="px-3 py-2">{{ run.mode }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ dateTime(run.started_at) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{
                                    run.ended_at
                                        ? dateTime(run.ended_at)
                                        : 'still running'
                                }}
                            </td>
                            <td class="px-3 py-2">
                                <Badge
                                    v-if="run.failed"
                                    variant="destructive"
                                    :title="run.error"
                                >
                                    failed
                                </Badge>
                                <span
                                    v-if="run.error"
                                    class="ml-2 text-xs text-destructive"
                                >
                                    {{ run.error }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
