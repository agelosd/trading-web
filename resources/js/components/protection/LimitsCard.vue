<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import LimitList from '@/components/protection/LimitList.vue';
import { Card } from '@/components/ui/card';
import {
    beginSmall,
    changedIn,
    limitText,
    placeOf,
    wordsOf,
} from '@/lib/protection';
import type { EngineProtection, Protection } from '@/types/protection';

// All limits. The engine has set them by itself, so the card is closed, and it says what somebody has changed. Without the
// engine they can only be read.
const props = defineProps<{
    protection: Protection;
    engine: EngineProtection | null;
}>();

const parts = computed(() => [
    ...props.protection.versions.map((version) => ({
        version: version.name,
        limits: version.limits,
        standards: version.standards,
        rules: props.engine?.versions[version.name],
        fallen: version.stop
            ? undefined
            : Math.max(0, version.highest - version.value),
        lastList: version.last_list,
    })),
    {
        version: null,
        limits: props.protection.limits,
        standards: props.protection.standards,
        rules: props.engine?.limits,
        fallen: undefined,
        lastList: null,
    },
]);

const changed = computed(() =>
    parts.value.flatMap(({ version, limits, standards }) =>
        changedIn(limits, standards).map((name) => ({
            key: `${version} ${name}`,
            title: `${placeOf(name, version)}: ${beginSmall(wordsOf(name).title)}`,
            now: limitText(name, limits[name], props.protection.money),
            standard: limitText(name, standards[name], props.protection.money),
        })),
    ),
);
</script>

<template>
    <Card class="py-0">
        <details class="group">
            <summary
                class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-xl px-4 py-5 sm:px-6 [&::-webkit-details-marker]:hidden"
            >
                <div class="grid gap-1.5">
                    <h2 class="leading-none font-semibold">Limits</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            changed.length
                                ? `You have changed ${changed.length}. The engine has set all others by itself.`
                                : 'The engine has set all of them by itself. There is nothing you need to do.'
                        }}
                    </p>
                    <ul v-if="changed.length" class="grid gap-1 text-sm">
                        <li v-for="limit in changed" :key="limit.key">
                            {{ limit.title }}:
                            <strong>{{ limit.now }}</strong>
                            <span class="text-muted-foreground">
                                (the engine's own number: {{ limit.standard }})
                            </span>
                        </li>
                    </ul>
                </div>
                <span
                    class="flex shrink-0 items-center gap-1.5 text-sm font-medium"
                >
                    <span class="group-open:hidden">Show</span>
                    <span class="hidden group-open:inline">Hide</span>
                    <ChevronDown
                        class="size-4 transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </span>
            </summary>
            <div class="flex flex-col gap-6 px-4 pb-6 text-sm sm:px-6">
                <div
                    v-for="part in parts"
                    :key="part.version ?? ''"
                    class="flex flex-col gap-4"
                >
                    <h3 class="font-medium">
                        {{ part.version ?? 'All versions together' }}
                    </h3>
                    <LimitList
                        :version="part.version"
                        :values="part.limits"
                        :standards="part.standards"
                        :rules="part.rules"
                        :money="protection.money"
                        :fallen="part.fallen"
                        :last-list="part.lastList"
                    />
                </div>
            </div>
        </details>
    </Card>
</template>
