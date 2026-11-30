<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

// The state of an instance or an order as a coloured label.
const props = defineProps<{
    status: string;
}>();

const variant = computed(() => {
    switch (props.status) {
        case 'running':
        case 'filled':
            return 'default';
        case 'failed':
        case 'rejected':
            return 'destructive';
        case 'submitted':
        case 'accepted':
        case 'partially_filled':
            return 'outline';
        default:
            return 'secondary';
    }
});
</script>

<template>
    <Badge :variant="variant">{{ status.replace('_', ' ') }}</Badge>
</template>
