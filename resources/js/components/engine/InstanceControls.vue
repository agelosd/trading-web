<script setup lang="ts">
import {
    startInstance,
    stopInstance,
} from '@/actions/App/Http/Controllers/ControlController';
import ConfirmAction from '@/components/engine/ConfirmAction.vue';

// Start a stopped or failed instance, or stop a running one.
defineProps<{
    id: string;
    status: string;
}>();
</script>

<template>
    <ConfirmAction
        v-if="status === 'running'"
        :action="stopInstance({ id })"
        label="Stop"
        :title="`Stop ${id}?`"
        description="The instance stops reacting to prices and places no more orders. Its open orders and what it holds stay as they are."
        confirm-label="Stop it"
    />
    <ConfirmAction
        v-else
        :action="startInstance({ id })"
        label="Start"
        :title="`Start ${id}?`"
        :description="
            status === 'failed'
                ? 'The instance starts fresh after its failure: it loads the past prices it needs (a few seconds) and may then place orders right away.'
                : 'The instance loads the past prices it needs (a few seconds), then reacts to new ones and may place orders right away.'
        "
        confirm-label="Start it"
    />
</template>
