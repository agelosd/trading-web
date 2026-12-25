<script setup lang="ts">
import {
    engageKillSwitch,
    releaseKillSwitch,
} from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { moment } from '@/lib/format';

// The switch that stops all trading at once. Without the engine (reachable: false) nothing is traded anyway.
defineProps<{
    engaged: boolean;
    reason: string;
    since: string | null;
    reachable: boolean;
}>();
</script>

<template>
    <Card class="py-4" :class="{ 'border-red-600/40 bg-red-600/10': engaged }">
        <CardContent
            class="flex flex-wrap items-center justify-between gap-3 px-4 text-sm sm:px-6"
        >
            <div class="min-w-0 flex-1 basis-60">
                <p class="flex items-center gap-2 text-base font-semibold">
                    Kill switch
                    <Badge :variant="engaged ? 'destructive' : 'secondary'">
                        {{ engaged ? 'engaged' : 'off' }}
                    </Badge>
                </p>
                <p v-if="engaged">
                    Nothing is traded, and nothing is closed. All positions stay
                    as they are<template v-if="since"
                        >, since {{ moment(since) }}</template
                    >. Reason: {{ reason }}
                </p>
                <p v-else class="text-muted-foreground">
                    It stops all trading at once. Nothing is closed, all
                    positions stay as they are.
                </p>
            </div>
            <template v-if="reachable">
                <ConfirmAction
                    v-if="engaged"
                    :action="releaseKillSwitch()"
                    label="Release"
                    title="Release the kill switch?"
                    description="Trading goes on at once. In the middle of a trading hour the next part contains what was left out."
                    confirm-label="Release it"
                />
                <ConfirmAction
                    v-else
                    :action="engageKillSwitch()"
                    label="Engage"
                    variant="destructive"
                    title="Engage the kill switch?"
                    description="No version trades any more, also not in the middle of a trading hour, until you release it. Nothing is closed. It stays engaged when the engine is started again."
                    confirm-label="Engage it"
                    ask-reason
                />
            </template>
        </CardContent>
    </Card>
</template>
