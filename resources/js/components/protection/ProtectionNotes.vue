<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { protection } from '@/routes';
import type { HistoryReading } from '@/types/history';
import type { ProtectionNotes } from '@/types/protection';

// The red notes on other pages: somebody has to look at the page "Protection".
const props = withDefaults(
    defineProps<{
        notes: HistoryReading<ProtectionNotes>;
        // Not if the page shows it already.
        withKillSwitch?: boolean;
    }>(),
    { withKillSwitch: true },
);

const shown = computed(() => {
    if (!props.notes.readable) {
        return [
            {
                title: 'The protection cannot be read',
                text: `${props.notes.error}.`,
            },
        ];
    }

    const { kill_switch: reason, stopped, refused } = props.notes.data;

    return [
        ...(reason !== null && props.withKillSwitch
            ? [
                  {
                      title: 'The kill switch is engaged',
                      text: `Nothing is traded. Reason: ${reason}`,
                  },
              ]
            : []),
        ...stopped.map((version) => ({
            title: `${version} is stopped`,
            text: 'It has lost too much, so it gets no new wish list until you say "go on".',
        })),
        ...(refused
            ? [
                  {
                      title: `A limit has refused ${refused === 1 ? '1 order' : `${refused} orders`} since Monday`,
                      text: 'That should not happen. Please look at the reasons.',
                  },
              ]
            : []),
    ];
});
</script>

<template>
    <Alert v-for="note in shown" :key="note.title" variant="destructive">
        <AlertTitle>{{ note.title }}</AlertTitle>
        <AlertDescription>
            <p>
                {{ note.text }}
                <Link :href="protection()" class="underline">
                    To the page Protection
                </Link>
            </p>
        </AlertDescription>
    </Alert>
</template>
