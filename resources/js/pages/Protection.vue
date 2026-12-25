<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import DatabaseAlert from '@/components/history/DatabaseAlert.vue';
import HistoryCard from '@/components/protection/HistoryCard.vue';
import KillSwitchCard from '@/components/protection/KillSwitchCard.vue';
import LimitList from '@/components/protection/LimitList.vue';
import RefusedCard from '@/components/protection/RefusedCard.vue';
import VersionCard from '@/components/protection/VersionCard.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { clock } from '@/lib/format';
import { protection as protectionRoute } from '@/routes';
import type { EngineReading } from '@/types/engine';
import type { HistoryReading } from '@/types/history';
import type { EngineProtection, Protection } from '@/types/protection';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Protection', href: protectionRoute() }],
    },
});

// protection: the numbers, from the database. Without data (null) the engine has not created its tables yet.
// engine: which numbers are allowed. Without it nothing can be changed.
const props = defineProps<{
    protection: HistoryReading<Protection | null>;
    engine: EngineReading<EngineProtection>;
}>();

usePoll(10000, { only: ['protection', 'engine'] });

// The engine may have engaged it by itself. So what it says counts, as long as it runs.
const killSwitch = computed(() => {
    const saved = props.protection.data?.kill_switch;
    const now = props.engine.data?.kill_switch ?? saved;

    return {
        engaged: now?.engaged ?? false,
        reason: now?.reason ?? '',
        since: saved?.engaged ? saved.since : null,
    };
});
</script>

<template>
    <Head title="Protection" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-baseline justify-between gap-4">
            <h1 class="text-xl font-semibold">Protection</h1>
            <span
                v-if="protection.data"
                class="text-right text-xs text-muted-foreground"
            >
                Checked at {{ clock(protection.data.checked_at) }}, refreshes
                every 10 seconds
            </span>
        </div>

        <DatabaseAlert v-if="!protection.readable" :error="protection.error" />
        <Alert v-else-if="!protection.data">
            <AlertTitle>There is nothing to show yet</AlertTitle>
            <AlertDescription>
                Start the engine once. It then creates the tables that this page
                reads.
            </AlertDescription>
        </Alert>
        <template v-else>
            <Alert v-if="!engine.reachable">
                <AlertTitle>Nothing can be changed now</AlertTitle>
                <AlertDescription>
                    {{ engine.error }} The numbers below are the saved ones, and
                    they count again as soon as the engine runs.
                </AlertDescription>
            </Alert>

            <KillSwitchCard v-bind="killSwitch" :reachable="engine.reachable" />

            <VersionCard
                v-for="version in protection.data.versions"
                :key="version.name"
                :version="version"
                :rules="engine.data?.versions[version.name]"
                :money="protection.data.money"
                :reachable="engine.reachable"
                :kill-switch="killSwitch.engaged"
            />
            <Alert v-if="!protection.data.versions.length">
                <AlertTitle>No version of the strategy trades yet</AlertTitle>
                <AlertDescription>
                    Its limits are shown here as soon as the engine has opened
                    its account.
                </AlertDescription>
            </Alert>

            <Card class="gap-4">
                <CardHeader class="px-4 sm:px-6">
                    <CardTitle class="text-base">
                        All versions together
                    </CardTitle>
                </CardHeader>
                <CardContent class="px-4 text-sm sm:px-6">
                    <LimitList
                        :version="null"
                        :values="protection.data.limits"
                        :rules="engine.data?.limits"
                        :money="protection.data.money"
                    />
                </CardContent>
            </Card>

            <RefusedCard :refused="protection.data.refused" />
            <HistoryCard
                :history="protection.data.history"
                :money="protection.data.money"
            />
        </template>
    </div>
</template>
