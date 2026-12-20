<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { RouteDefinition } from '@/wayfinder';

// A button that sends one command to the engine, but only after the confirmation dialog is accepted.
const props = withDefaults(
    defineProps<{
        action: RouteDefinition<'post'>;
        label: string;
        title: string;
        description: string;
        confirmLabel?: string;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
        askReason?: boolean;
    }>(),
    {
        confirmLabel: 'Yes, do it',
        variant: 'outline',
        size: 'sm',
        askReason: false,
    },
);

const open = ref(false);
const reason = ref('');
const error = ref<string>();
const processing = ref(false);

function confirm(): void {
    processing.value = true;
    error.value = undefined;

    router.post(
        props.action.url,
        props.askReason ? { reason: reason.value } : {},
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                reason.value = '';
            },
            onError: (errors) => {
                error.value = errors.reason ?? Object.values(errors)[0];
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button :variant="variant" :size="size">{{ label }}</Button>
        </DialogTrigger>
        <DialogContent>
            <form class="space-y-6" @submit.prevent="confirm">
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
                </DialogHeader>

                <div v-if="askReason" class="grid gap-2">
                    <Label for="reason">Reason (shown in the engine)</Label>
                    <Input
                        id="reason"
                        v-model="reason"
                        required
                        maxlength="200"
                        placeholder="e.g. checking the positions"
                    />
                </div>
                <InputError :message="error" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Back
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :variant="
                            variant === 'destructive'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="processing || (askReason && reason === '')"
                    >
                        <Spinner v-if="processing" />
                        {{ confirmLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
