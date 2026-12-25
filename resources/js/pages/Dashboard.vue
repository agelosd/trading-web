<script setup lang="ts">
import { Deferred, Head, router, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    engageKillSwitch,
    releaseKillSwitch,
    startFeed,
    stopFeed,
} from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import ProtectionNotes from '@/components/protection/ProtectionNotes.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { quantity } from '@/lib/format';
import { dashboard } from '@/routes';
import type {
    EngineOverview,
    EngineReading,
    LatestPrice,
    PaperAccount,
} from '@/types/engine';
import type { HistoryReading } from '@/types/history';
import type { ProtectionNotes as Notes } from '@/types/protection';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Overview',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    overview: EngineOverview;
    notes: HistoryReading<Notes>;
    prices: EngineReading<LatestPrice[]>;
    // Loaded right after the page is shown, then only on request (each read asks Alpaca).
    account?: EngineReading<PaperAccount>;
}>();

const refreshingAccount = ref(false);

function refreshAccount(): void {
    router.reload({
        only: ['account'],
        onStart: () => (refreshingAccount.value = true),
        onFinish: () => (refreshingAccount.value = false),
    });
}

const accountRows = computed(() => {
    if (!props.account?.reachable) {
        return [];
    }

    const account = props.account.data;

    return [
        { label: 'Equity', value: account.equity },
        { label: 'Cash', value: account.cash },
        { label: 'Buying power', value: account.buying_power },
        { label: 'Paper budgets', value: account.paper_budgets },
        { label: 'Manual holdings', value: account.manual_holdings },
    ];
});

// Ask the server for a fresh snapshot every 5 seconds (only this page's data, not the whole page),
// and for the latest prices every 2 seconds, so the feed can be seen moving.
usePoll(5000, { only: ['overview'] });
usePoll(2000, { only: ['prices'] });
usePoll(30000, { only: ['notes'] });

// How long ago each trade happened, as seen when the prices were read.
function ago(timeMs: number | null): string {
    if (timeMs === null) {
        return '–';
    }

    const seconds = Math.max(
        0,
        Math.round((Date.parse(props.prices.checked_at) - timeMs) / 1000),
    );

    if (seconds < 60) {
        return `${seconds} s ago`;
    }
    if (seconds < 3600) {
        return `${Math.round(seconds / 60)} min ago`;
    }

    return new Date(timeMs).toLocaleString();
}

const checkedAt = computed(() =>
    new Date(props.overview.checked_at).toLocaleTimeString(),
);

function money(value: number | null): string {
    if (value === null) {
        return '–';
    }

    return value.toLocaleString(undefined, {
        style: 'currency',
        currency: 'USD',
    });
}
</script>

<template>
    <Head title="Overview" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-baseline justify-between">
            <h1 class="text-xl font-semibold">Overview</h1>
            <span class="text-xs text-muted-foreground">
                Checked at {{ checkedAt }}, refreshes every 5 seconds
            </span>
        </div>

        <ProtectionNotes
            :notes="notes"
            :with-kill-switch="!overview.reachable"
        />
        <Alert v-if="!overview.reachable" variant="destructive">
            <AlertTitle>The engine is not reachable</AlertTitle>
            <AlertDescription>{{ overview.error }}</AlertDescription>
        </Alert>

        <template v-else>
            <Alert v-if="overview.kill_switch.engaged" variant="destructive">
                <AlertTitle>Kill switch engaged</AlertTitle>
                <AlertDescription>
                    Every strategy order is rejected.
                    {{ overview.kill_switch.reason }}
                </AlertDescription>
            </Alert>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Card>
                    <CardHeader>
                        <CardDescription>Market feed</CardDescription>
                        <CardTitle class="flex items-center gap-2">
                            <Badge
                                :variant="
                                    overview.feed.connected
                                        ? 'default'
                                        : 'destructive'
                                "
                            >
                                {{
                                    overview.feed.connected
                                        ? 'connected'
                                        : 'not connected'
                                }}
                            </Badge>
                            <span class="text-sm font-normal">
                                {{
                                    overview.feed.running
                                        ? 'running'
                                        : 'stopped'
                                }}
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="text-sm text-muted-foreground">
                        {{ overview.feed.trades?.toLocaleString() ?? '–' }}
                        trades received
                        <div class="mt-3">
                            <ConfirmAction
                                v-if="overview.feed.running"
                                :action="stopFeed()"
                                label="Stop feed"
                                title="Stop the market feed?"
                                description="The engine disconnects from Alpaca's price stream. Running strategies keep running but see no new prices, so they make no decisions until the feed is started again."
                                confirm-label="Stop it"
                            />
                            <ConfirmAction
                                v-else
                                :action="startFeed()"
                                label="Start feed"
                                title="Start the market feed?"
                                description="The engine connects to Alpaca's price stream and receives every trade of its symbols. This only receives data; it places no orders."
                                confirm-label="Start it"
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardDescription>Kill switch</CardDescription>
                        <CardTitle>
                            <Badge
                                :variant="
                                    overview.kill_switch.engaged
                                        ? 'destructive'
                                        : 'secondary'
                                "
                            >
                                {{
                                    overview.kill_switch.engaged
                                        ? 'engaged'
                                        : 'off'
                                }}
                            </Badge>
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="text-sm text-muted-foreground">
                        {{
                            overview.kill_switch.engaged
                                ? overview.kill_switch.reason ||
                                  'No reason given'
                                : 'Strategies may place orders'
                        }}
                        <div class="mt-3">
                            <ConfirmAction
                                v-if="overview.kill_switch.engaged"
                                :action="releaseKillSwitch()"
                                label="Release"
                                title="Release the kill switch?"
                                description="Strategies may place orders again right away. Make sure the reason for the kill switch is dealt with (see Positions)."
                                confirm-label="Release it"
                            />
                            <ConfirmAction
                                v-else
                                :action="engageKillSwitch()"
                                label="Engage"
                                variant="destructive"
                                title="Engage the kill switch?"
                                description="Every order a strategy tries to place is rejected until the kill switch is released. Open orders stay open; cancel them on the Orders page if needed."
                                confirm-label="Engage it"
                                ask-reason
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardDescription>Risk today</CardDescription>
                        <CardTitle>{{
                            money(overview.risk.daily_pnl)
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent class="text-sm text-muted-foreground">
                        <div>
                            Loss limit:
                            {{
                                overview.risk.max_daily_loss === null
                                    ? 'none'
                                    : money(overview.risk.max_daily_loss)
                            }}
                        </div>
                        <div>
                            Orders in the last minute:
                            {{ overview.risk.orders_last_minute }} of
                            {{ overview.risk.max_orders_per_minute }}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardDescription>Strategy instances</CardDescription>
                        <CardTitle>{{ overview.instances.total }}</CardTitle>
                    </CardHeader>
                    <CardContent class="text-sm text-muted-foreground">
                        {{ overview.instances.running }} running,
                        {{ overview.instances.stopped }} stopped,
                        <span
                            :class="{
                                'font-semibold text-destructive':
                                    overview.instances.failed > 0,
                            }"
                        >
                            {{ overview.instances.failed }} failed
                        </span>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardDescription>Paper account at Alpaca</CardDescription>
                    <CardTitle
                        class="text-sm font-normal text-muted-foreground"
                    >
                        A "paper" instance starts only if the budgets of all
                        paper instances plus the manual holdings fit in the
                        equity. Read when the page opens, not refreshed by
                        itself.
                    </CardTitle>
                </CardHeader>
                <CardContent class="text-sm">
                    <Deferred data="account">
                        <template #fallback>
                            <p class="text-muted-foreground">Asking Alpaca…</p>
                        </template>

                        <p
                            v-if="account && !account.reachable"
                            class="text-muted-foreground"
                        >
                            {{ account.error }}
                        </p>
                        <template v-else-if="account">
                            <div class="mb-3 flex flex-wrap items-center gap-2">
                                <Badge
                                    :variant="
                                        account.data.fits
                                            ? 'secondary'
                                            : 'destructive'
                                    "
                                >
                                    {{
                                        account.data.fits
                                            ? 'budgets fit'
                                            : 'budgets too high'
                                    }}
                                </Badge>
                                <span
                                    v-if="!account.data.fits"
                                    class="text-destructive"
                                >
                                    Paper instances will not start: lower their
                                    budgets in the strategies file.
                                </span>
                            </div>
                            <dl class="grid grid-cols-2 gap-3 md:grid-cols-5">
                                <div
                                    v-for="row in accountRows"
                                    :key="row.label"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ row.label }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ money(row.value) }}
                                    </dd>
                                </div>
                            </dl>
                        </template>
                        <div class="mt-3 flex items-center gap-3">
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="refreshingAccount"
                                @click="refreshAccount"
                            >
                                Ask again
                            </Button>
                            <span
                                v-if="account"
                                class="text-xs text-muted-foreground"
                            >
                                Read at
                                {{
                                    new Date(
                                        account.checked_at,
                                    ).toLocaleTimeString()
                                }}
                            </span>
                        </div>
                    </Deferred>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardDescription>Latest prices</CardDescription>
                    <CardTitle
                        class="text-sm font-normal text-muted-foreground"
                    >
                        The last trade of each symbol the feed has received,
                        refreshed every 2 seconds
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="!prices.reachable"
                        class="text-sm text-muted-foreground"
                    >
                        {{ prices.error }}
                    </p>
                    <p
                        v-else-if="prices.data.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{
                            overview.feed.running
                                ? 'No trades yet; they appear as soon as the feed receives them.'
                                : 'Start the feed to see prices.'
                        }}
                    </p>
                    <div v-else class="overflow-x-auto rounded-xl border">
                        <table class="w-full text-sm">
                            <thead
                                class="bg-muted/50 text-left text-muted-foreground"
                            >
                                <tr>
                                    <th class="px-3 py-2 font-medium">
                                        Symbol
                                    </th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Price
                                    </th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Size
                                    </th>
                                    <th
                                        class="px-3 py-2 text-right font-medium"
                                    >
                                        Last trade
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in prices.data"
                                    :key="row.symbol"
                                    class="border-t"
                                >
                                    <td class="px-3 py-2 font-medium">
                                        {{ row.symbol }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right tabular-nums"
                                    >
                                        {{ money(row.price) }}
                                    </td>
                                    <td
                                        class="px-3 py-2 text-right tabular-nums"
                                    >
                                        {{ quantity(row.quantity) }}
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        {{ ago(row.time_ms) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <p class="text-xs text-muted-foreground">
                Clock:
                <template v-if="!overview.clock.enabled">sync off</template>
                <template v-else-if="overview.clock.synced">
                    synced, offset {{ overview.clock.offset_ms?.toFixed(1) }} ms
                </template>
                <template v-else>not synced yet</template>
            </p>
        </template>
    </div>
</template>
