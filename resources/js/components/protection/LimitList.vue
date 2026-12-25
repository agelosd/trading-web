<script setup lang="ts">
import { computed } from 'vue';
import ChangeLimit from '@/components/protection/ChangeLimit.vue';
import { limitText, namesOf, wordsOf } from '@/lib/protection';
import type {
    LimitRules,
    LimitValues,
    WishListFacts,
} from '@/types/protection';

// The limits of one version, or those of all versions together, each with its button. Without rules the engine is off (or it
// does not know this version), and nothing can be changed.
const props = defineProps<{
    version: string | null;
    values: LimitValues;
    // The numbers that the engine has set by itself.
    standards: LimitValues;
    rules?: LimitRules;
    money: number;
    fallen?: number;
    lastList?: WishListFacts | null;
}>();

const groups = computed(() => {
    const found = new Map<string, string[]>();
    for (const name of namesOf(props.values)) {
        const { group } = wordsOf(name);
        found.set(group, [...(found.get(group) ?? []), name]);
    }

    return [...found].map(([title, limits]) => ({ title, limits }));
});
</script>

<template>
    <section v-for="group in groups" :key="group.title">
        <h4
            v-if="version !== null"
            class="mb-1 text-sm font-medium text-muted-foreground"
        >
            {{ group.title }}
        </h4>
        <ul class="divide-y rounded-xl border">
            <li
                v-for="name in group.limits"
                :key="name"
                class="flex items-center justify-between gap-3 px-3 py-2.5"
            >
                <div class="min-w-0">
                    <p class="font-medium">{{ wordsOf(name).title }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ wordsOf(name).help }}
                    </p>
                </div>
                <div
                    class="flex shrink-0 flex-col items-end gap-1.5 sm:flex-row sm:items-center sm:gap-4"
                >
                    <p class="text-right tabular-nums">
                        <span class="text-xs text-muted-foreground">
                            {{ wordsOf(name).before }}
                        </span>
                        {{ limitText(name, values[name], money) }}
                        <span
                            class="block text-xs"
                            :class="
                                values[name] === standards[name]
                                    ? 'text-muted-foreground'
                                    : 'text-amber-700 dark:text-amber-500'
                            "
                        >
                            {{
                                values[name] === standards[name]
                                    ? 'set by the engine'
                                    : `changed by you, the engine: ${limitText(name, standards[name], money)}`
                            }}
                        </span>
                    </p>
                    <ChangeLimit
                        v-if="rules?.[name]"
                        :version="version"
                        :name="name"
                        :values="values"
                        :standard="standards[name]"
                        :rule="rules[name]"
                        :money="money"
                        :fallen="fallen"
                        :last-list="lastList"
                    />
                </div>
            </li>
        </ul>
    </section>
</template>
