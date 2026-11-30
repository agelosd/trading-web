<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    engageKillSwitch,
    releaseKillSwitch,
} from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { EngineOverview } from '@/types/engine';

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
}>();

// Ask the server for a fresh snapshot every 5 seconds (only this page's data, not the whole page).
usePoll(5000, { only: ['overview'] });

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
