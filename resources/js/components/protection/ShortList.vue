<script setup lang="ts" generic="T">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';

// A list of which only the first lines are shown, until somebody wants to see all.
const props = defineProps<{ items: T[] }>();

const FEW = 10;

const all = ref(false);
const shown = computed(() =>
    all.value ? props.items : props.items.slice(0, FEW),
);
</script>

<template>
    <ul class="divide-y rounded-xl border">
        <li v-for="(item, index) in shown" :key="index" class="px-3 py-2">
            <slot :item="item" />
        </li>
    </ul>
    <Button
        v-if="items.length > FEW"
        variant="outline"
        size="sm"
        class="mt-3"
        @click="all = !all"
    >
        {{ all ? `Show only ${FEW}` : `Show all ${items.length}` }}
    </Button>
</template>
