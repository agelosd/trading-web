<script setup lang="ts">
import { computed } from 'vue';
import { goOn } from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import LimitList from '@/components/protection/LimitList.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { euro, moment } from '@/lib/format';
import type { LimitRules, ProtectedVersion } from '@/types/protection';

// One version of the strategy: how far it is away from being stopped, or that it is stopped, and its limits. Without rules
// the engine is off or does not run this version.
const props = defineProps<{
    version: ProtectedVersion;
    rules?: LimitRules;
    money: number;
    reachable: boolean;
    killSwitch: boolean;
}>();

const CLOSE_TO_IT = 0.75;

const fallen = computed(() =>
    Math.max(0, props.version.highest - props.version.value),
);
const largest = computed(
    () => (props.version.limits.largest_fall ?? 0) * props.money,
);
const used = computed(() =>
    largest.value ? Math.min(1, fallen.value / largest.value) : 0,
);

const facts = computed(() => [
    {
        label: 'Worth now',
        value: euro(props.version.value),
        more: props.version.valued_at
            ? moment(props.version.valued_at)
            : 'not checked yet',
    },
    {
        label: 'Highest value',
        value: euro(props.version.highest),
        more: moment(props.version.highest_at),
    },
    ...(props.version.stop || !largest.value
        ? []
        : [
              {
                  label: 'Is stopped at',
                  value: euro(props.version.highest - largest.value),
                  more: `${euro(largest.value)} below its highest value`,
              },
          ]),
]);

const closing = computed(() => {
    const { open_positions: open } = props.version;
    if (open === 0) {
        return 'All its positions are closed.';
    }
    const positions = open === 1 ? '1 position' : `${open} positions`;
    if (!props.reachable) {
        return `${positions} still open, and the engine is not running. Please start it: only then they are closed.`;
    }
    if (props.killSwitch) {
        return `${positions} still open. Nothing is closed as long as the kill switch is engaged.`;
    }

    return `${positions} still open. They are closed in six parts, within about an hour.`;
});
</script>

<template>
    <Card class="gap-4">
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="flex flex-wrap items-center gap-3 text-lg">
                {{ version.name }}
                <Badge :variant="version.stop ? 'destructive' : 'secondary'">
                    {{ version.stop ? 'stopped' : 'may trade' }}
                </Badge>
            </CardTitle>
        </CardHeader>
        <CardContent class="flex flex-col gap-5 px-4 text-sm sm:px-6">
            <div
                v-if="version.stop"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-600/40 bg-red-600/10 px-3 py-2.5"
            >
                <p class="min-w-0 flex-1 basis-60">
                    Stopped {{ moment(version.stop.at) }}. It was worth
                    {{ euro(version.stop.value) }} then,
                    {{ euro(version.stop.highest - version.stop.value) }} below
                    its highest value of {{ euro(version.stop.highest) }}.
                    {{ closing }} It gets no new wish list.
                </p>
                <ConfirmAction
                    v-if="rules"
                    :action="goOn(version.name)"
                    label="Go on"
                    :title="`Let ${version.name} go on?`"
                    :description="`It trades again from its next wish list on. Its highest value begins again at what it is worth now, so it may fall by another ${euro(largest)}. What is still open stays until the next list.`"
                    confirm-label="Go on"
                />
            </div>

            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                <div v-for="fact in facts" :key="fact.label">
                    <dt class="text-muted-foreground">{{ fact.label }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ fact.value }}
                    </dd>
                    <dd class="text-xs text-muted-foreground">
                        {{ fact.more }}
                    </dd>
                </div>
            </dl>

            <div v-if="!version.stop && largest" class="grid gap-1.5">
                <p class="flex flex-wrap justify-between gap-x-4">
                    <span>
                        Fallen from its highest value
                        <span
                            v-if="used >= CLOSE_TO_IT"
                            class="font-medium text-amber-700 dark:text-amber-500"
                        >
                            {{
                                used < 1
                                    ? '(close to the stop)'
                                    : '(it is stopped at the next check)'
                            }}
                        </span>
                    </span>
                    <span class="tabular-nums">
                        <strong>{{ euro(fallen) }}</strong> of
                        {{ euro(largest) }}
                    </span>
                </p>
                <div
                    role="meter"
                    aria-label="Fallen from its highest value"
                    aria-valuemin="0"
                    :aria-valuemax="largest"
                    :aria-valuenow="fallen"
                    :aria-valuetext="`${euro(fallen)} of ${euro(largest)}`"
                    class="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        class="h-full rounded-full"
                        :class="
                            used >= CLOSE_TO_IT ? 'bg-amber-500' : 'bg-primary'
                        "
                        :style="{ width: `${used * 100}%` }"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    The engine checks it every ten minutes, as long as it runs.
                    The middle one of its last three values counts, so one wrong
                    price does nothing.
                </p>
            </div>

            <LimitList
                :version="version.name"
                :values="version.limits"
                :rules="rules"
                :money="money"
                :fallen="version.stop ? undefined : fallen"
                :last-list="version.last_list"
            />
        </CardContent>
    </Card>
</template>
