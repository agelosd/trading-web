<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import DatabaseAlert from '@/components/history/DatabaseAlert.vue';
import ProtectionNotes from '@/components/protection/ProtectionNotes.vue';
import MondaysCard from '@/components/strategy/MondaysCard.vue';
import ResultCard from '@/components/strategy/ResultCard.vue';
import StateCard from '@/components/strategy/StateCard.vue';
import WishListCard from '@/components/strategy/WishListCard.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { clock } from '@/lib/format';
import { strategy as strategyRoute } from '@/routes';
import type { HistoryReading } from '@/types/history';
import type { ProtectionNotes as Notes } from '@/types/protection';
import type { Strategy } from '@/types/strategy';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Strategy', href: strategyRoute() }],
    },
});

// Without data (null) the weekly program has not created its tables yet.
defineProps<{
    strategy: HistoryReading<Strategy | null>;
    notes: HistoryReading<Notes>;
}>();

// The weekly program gives a sign every minute. This page only reads.
usePoll(30000, { only: ['strategy', 'notes'] });
</script>

<template>
    <Head title="Strategy" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-baseline justify-between gap-4">
            <h1 class="text-xl font-semibold">Strategy</h1>
            <span
                v-if="strategy.data"
                class="text-right text-xs text-muted-foreground"
            >
                Checked at {{ clock(strategy.data.checked_at) }}, refreshes
                every 30 seconds. All times are those of this device.
            </span>
        </div>

        <ProtectionNotes v-if="strategy.readable" :notes="notes" />
        <DatabaseAlert v-if="!strategy.readable" :error="strategy.error" />
        <Alert v-else-if="!strategy.data">
            <AlertTitle>There is nothing to show yet</AlertTitle>
            <AlertDescription>
                Start the weekly program once. It then creates or completes the
                tables that this page reads.
            </AlertDescription>
        </Alert>
        <template v-else>
            <StateCard :strategy="strategy.data" />
            <ResultCard
                :result="strategy.data.result"
                :money="strategy.data.money"
            />
            <WishListCard
                v-if="strategy.data.wishes"
                :wishes="strategy.data.wishes"
                :money="strategy.data.money"
                :state="strategy.data.state"
            />
            <MondaysCard :mondays="strategy.data.mondays" />
        </template>
    </div>
</template>
