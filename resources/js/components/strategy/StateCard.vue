<script setup lang="ts">
import { computed } from 'vue';
import StateBadge from '@/components/strategy/StateBadge.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { calendarDay, clock, moment } from '@/lib/format';
import { stateWords } from '@/lib/strategy';
import type { Strategy } from '@/types/strategy';

// How far this week's work is, what there is to do, and whether the weekly program is running.
const props = defineProps<{ strategy: Strategy }>();

const words = computed(() => stateWords(props.strategy));

// The program's longer sentences have times of the computer it runs on, which this device may show differently.
function doing(text: string): string {
    return /\d/.test(text) ? 'waiting' : text;
}

const facts = computed(() => {
    const { list, program, learned_until } = props.strategy;
    const hour = `${moment(list?.trade_from)} to ${clock(list?.trade_until)}`;

    return [
        {
            label: 'This Monday',
            value: list ? calendarDay(list.monday) : 'no wish list yet',
            more: [
                list?.decided_at && `decided ${moment(list.decided_at)}`,
                list?.state === 'trading' && `trading ${hour}`,
                list?.state === 'done' && `traded ${hour}`,
                list?.note,
            ],
        },
        {
            label: 'Next Monday',
            value: moment(props.strategy.next_monday),
            more: [
                props.strategy.situation === 'first'
                    ? 'then it decides for the first time'
                    : 'then it decides again',
            ],
        },
        {
            label: 'Learned until',
            value: calendarDay(learned_until),
            more: learned_until
                ? [
                      'From that day on it learns for the next three months, as soon as it runs.',
                  ]
                : ['Shown after the first decision.'],
        },
        {
            label: 'Weekly program',
            value: program?.running ? 'running' : 'not running',
            more: program
                ? [
                      program.running
                          ? `last sign ${moment(program.sign_at)}`
                          : `${program.ended_at ? 'closed' : 'stopped without a word'} ${moment(program.sign_at)}`,
                      program.running && doing(program.doing),
                      !program.running &&
                          program.problem &&
                          `The last thing it said: ${program.problem}`,
                  ]
                : ['It has never been started.'],
        },
    ].map((fact) => ({ ...fact, more: fact.more.filter(Boolean) }));
});
</script>

<template>
    <Card class="gap-3">
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="flex flex-wrap items-center gap-3 text-lg">
                <StateBadge :state="strategy.state" class="text-sm" />
                <span class="leading-snug">{{ words.what }}</span>
            </CardTitle>
        </CardHeader>
        <CardContent class="flex flex-col gap-5 px-4 text-sm sm:px-6">
            <p
                v-if="strategy.state === 'error'"
                class="rounded-lg border border-red-600/40 bg-red-600/10 px-3 py-2"
            >
                {{ strategy.program?.problem }}
            </p>
            <p>{{ words.todo }}</p>
            <dl class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                <div v-for="fact in facts" :key="fact.label">
                    <dt class="text-muted-foreground">{{ fact.label }}</dt>
                    <dd class="font-medium">{{ fact.value }}</dd>
                    <dd
                        v-for="line in fact.more"
                        :key="String(line)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ line }}
                    </dd>
                </div>
            </dl>
        </CardContent>
    </Card>
</template>
