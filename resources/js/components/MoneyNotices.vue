<script setup lang="ts">
import { usePage, usePoll } from '@inertiajs/vue3';
import { ArrowRightLeft, Clock, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { noticesFrom } from '@/lib/transfers';

// At the top of every page: money has to go from one broker to another one, is on its way, or is used up.
const page = usePage();

const notices = computed(() => {
    const money = page.props.money;

    return money?.readable ? noticesFrom(money.data) : [];
});

const error = computed(() => page.props.money?.error ?? null);

const icons = {
    urgent: TriangleAlert,
    needed: ArrowRightLeft,
    'on its way': Clock,
};

// The engine looks every ten minutes. This also counts for a page that stays open for days.
usePoll(60000, { only: ['money'] });
</script>

<template>
    <div v-if="notices.length || error" class="flex flex-col gap-4 px-4 pt-4">
        <Alert
            v-for="notice in notices"
            :key="notice.kind"
            :variant="notice.kind === 'urgent' ? 'destructive' : 'default'"
            :class="{
                'border-amber-500/60 bg-amber-50 dark:bg-amber-950/40':
                    notice.kind === 'needed',
            }"
        >
            <component :is="icons[notice.kind]" />
            <AlertTitle class="line-clamp-none">{{ notice.title }}</AlertTitle>
            <AlertDescription>
                <ul v-if="notice.lines.length" class="list-disc pl-4">
                    <li v-for="line in notice.lines" :key="line">{{ line }}</li>
                </ul>
                <p v-if="notice.text">{{ notice.text }}</p>
            </AlertDescription>
        </Alert>
        <Alert v-if="error" variant="destructive">
            <TriangleAlert />
            <AlertTitle class="line-clamp-none">
                Nobody can say whether money has to be transferred
            </AlertTitle>
            <AlertDescription>
                The engine's database cannot be read: {{ error }}
            </AlertDescription>
        </Alert>
    </div>
</template>
