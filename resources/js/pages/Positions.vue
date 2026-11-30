<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { adoptPositions } from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import EngineReadingStatus from '@/components/engine/EngineReadingStatus.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { money, quantity } from '@/lib/format';
import { instance, positions } from '@/routes';
import type { EngineReading, Positions } from '@/types/engine';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Positions', href: positions() }],
    },
});

defineProps<{
    engine: EngineReading<Positions>;
}>();

usePoll(5000, { only: ['engine'] });
</script>

<template>
    <Head title="Positions" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <EngineReadingStatus title="Positions" :reading="engine" />

        <template v-if="engine.reachable">
            <p class="text-sm text-muted-foreground">
                The engine's own record of every symbol, next to what the Alpaca
                account holds.
            </p>

            <Alert v-if="!engine.data.match" variant="destructive">
                <AlertTitle>The engine and Alpaca disagree</AlertTitle>
                <AlertDescription>
                    At least one symbol differs; see the rows marked below.
                    Either accept what Alpaca holds, or trade on Alpaca's
                    website until it matches and then release the kill switch on
                    the Overview.
                    <div class="mt-3">
                        <ConfirmAction
                            :action="adoptPositions()"
                            label="Accept Alpaca's holdings"
                            title="Accept what Alpaca holds?"
                            description="The engine records every difference as a manual trade at Alpaca's average price, so its record matches the account, and releases the kill switch. No order is sent to Alpaca."
                            confirm-label="Accept"
                        />
                    </div>
                </AlertDescription>
            </Alert>

            <p
                v-if="engine.data.positions.length === 0"
                class="text-sm text-muted-foreground"
            >
                Neither the engine nor the account holds anything.
            </p>

            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 font-medium">Symbol</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Engine
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Alpaca
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Alpaca average price
                            </th>
                            <th class="px-3 py-2 font-medium">Same?</th>
                            <th class="px-3 py-2 font-medium">Held by</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in engine.data.positions"
                            :key="row.symbol"
                            class="border-t"
                            :class="{ 'bg-destructive/10': !row.match }"
                        >
                            <td class="px-3 py-2 font-medium">
                                {{ row.symbol }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ quantity(row.engine) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ quantity(row.broker) }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{
                                    row.broker
                                        ? money(row.broker_average_price)
                                        : '–'
                                }}
                            </td>
                            <td class="px-3 py-2">
                                <Badge
                                    :variant="
                                        row.match ? 'secondary' : 'destructive'
                                    "
                                >
                                    {{ row.match ? 'yes' : 'no' }}
                                </Badge>
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    v-for="(owner, index) in row.owners"
                                    :key="owner.owner"
                                >
                                    <template v-if="index > 0">, </template>
                                    <Link
                                        v-if="owner.owner !== 'manual'"
                                        :href="instance({ id: owner.owner })"
                                        class="underline-offset-4 hover:underline"
                                    >
                                        {{ owner.owner }}
                                    </Link>
                                    <template v-else>manual</template>
                                    {{ quantity(owner.quantity) }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
