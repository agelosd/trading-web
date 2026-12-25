<script setup lang="ts">
import ShortList from '@/components/protection/ShortList.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { euro, moment } from '@/lib/format';
import { beginSmall, limitText, placeOf, wordsOf } from '@/lib/protection';
import type { ProtectionChange } from '@/types/protection';

// Everything that somebody has changed, and every stop. The newest is first.
const props = defineProps<{ history: ProtectionChange[]; money: number }>();

function text(change: ProtectionChange): string {
    const { version, limit, before, after, reason } = change;

    switch (change.what) {
        case 'limit': {
            const name = limit ?? '';
            const title = beginSmall(wordsOf(name).title);
            const from = limitText(name, before ?? 0, props.money);
            const to = limitText(name, after ?? 0, props.money);

            return `${placeOf(name, version)}: ${title}, from ${from} to ${to}`;
        }
        case 'engaged':
            return `Kill switch engaged: ${reason}`;
        case 'released':
            return 'Kill switch released';
        case 'stopped':
            return `${version} was stopped at ${euro(after)}, ${euro((before ?? 0) - (after ?? 0))} below its highest value`;
        case 'went on':
            return `${version} goes on`;
    }
}
</script>

<template>
    <Card class="gap-4">
        <CardHeader class="px-4 sm:px-6">
            <CardTitle class="text-base">What has changed</CardTitle>
        </CardHeader>
        <CardContent class="px-4 text-sm sm:px-6">
            <p v-if="!history.length" class="text-muted-foreground">
                Nothing yet. All limits are as they were at the beginning.
            </p>
            <ShortList v-else v-slot="{ item }" :items="history">
                <div class="flex flex-col gap-x-4 sm:flex-row">
                    <span
                        class="w-40 shrink-0 text-xs text-muted-foreground sm:pt-0.5"
                    >
                        {{ moment(item.at) }}
                    </span>
                    <span
                        :class="{
                            'font-medium text-red-600 dark:text-red-500':
                                item.what === 'stopped' ||
                                item.what === 'engaged',
                        }"
                    >
                        {{ text(item) }}
                    </span>
                </div>
            </ShortList>
        </CardContent>
    </Card>
</template>
