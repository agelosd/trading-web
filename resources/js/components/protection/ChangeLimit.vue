<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { changeLimit } from '@/actions/App/Http/Controllers/ControlController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import { calendarDay, euro } from '@/lib/format';
import {
    allowed,
    limitText,
    numberFrom,
    placeOf,
    typedFrom,
    valueFrom,
    wordsOf,
    wrongWith,
} from '@/lib/protection';
import type { LimitRule, LimitValues, WishListFacts } from '@/types/protection';

// The button "Change" of one limit. It shows the old and the new number, before anything is saved.
const props = defineProps<{
    // null: for all versions together
    version: string | null;
    name: string;
    values: LimitValues;
    // The number that the engine has set by itself.
    standard: number;
    rule: LimitRule;
    money: number;
    // Euros below its highest value, for the limit that stops a version.
    fallen?: number;
    // For the limits of wish lists: the last one that was accepted.
    lastList?: WishListFacts | null;
}>();

const open = ref(false);
const typed = ref<string | number>('');
const error = ref<string>();
const processing = ref(false);

const words = computed(() => wordsOf(props.name));
const now = computed(() => props.values[props.name]);
const range = computed(() => allowed(props.name, props.rule, props.values));

watch(open, () => {
    typed.value = typedFrom(props.name, now.value, props.money);
    error.value = undefined;
});

// The new value as the engine keeps it, or why it is not possible.
const wanted = computed(() => {
    const text = String(typed.value).trim();
    const number = numberFrom(props.name, text);
    if (number === null) {
        const example = typedFrom(props.name, now.value, props.money);

        return {
            value: null,
            problem: text && `Please type a number, for example ${example}.`,
        };
    }

    const value = valueFrom(props.name, number, props.money);
    const { smallest, largest, why } = range.value;
    if (value < smallest || value > largest) {
        return {
            value: null,
            problem:
                `It must be from ${limitText(props.name, smallest, props.money)} to ${limitText(props.name, largest, props.money)}. ${why}`.trim(),
        };
    }
    if (props.rule.whole && !Number.isInteger(value)) {
        return { value: null, problem: 'It must be a whole number.' };
    }

    return { value, problem: '' };
});

const stopsNow = computed(
    () =>
        props.name === 'largest_fall' &&
        wanted.value.value !== null &&
        props.fallen !== undefined &&
        props.fallen >= wanted.value.value * props.money,
);

const wrong = computed(() =>
    props.lastList && wanted.value.value !== null
        ? wrongWith(props.lastList, props.name, wanted.value.value)
        : '',
);

function save(): void {
    processing.value = true;
    error.value = undefined;

    router.post(
        changeLimit().url,
        {
            version: props.version,
            limit: props.name,
            value: wanted.value.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onError: (errors) => (error.value = Object.values(errors)[0]),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button
                variant="outline"
                size="sm"
                :aria-label="`Change: ${placeOf(name, version)}: ${words.title}`"
            >
                Change
            </Button>
        </DialogTrigger>
        <DialogContent>
            <form class="space-y-5" @submit.prevent="save">
                <DialogHeader class="space-y-3">
                    <DialogTitle>{{ words.title }}</DialogTitle>
                    <DialogDescription>
                        {{ placeOf(name, version) }}. {{ words.help }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label :for="`limit-${name}`">
                        New number, {{ limitText(name, range.smallest, money) }}
                        to
                        {{ limitText(name, range.largest, money) }}
                    </Label>
                    <div class="flex items-center gap-2">
                        <Input
                            :id="`limit-${name}`"
                            v-model="typed"
                            type="text"
                            inputmode="decimal"
                            autocomplete="off"
                            class="w-36"
                            required
                        />
                        <span class="text-sm text-muted-foreground">
                            {{
                                words.unit === 'percent'
                                    ? '% of the money at the beginning'
                                    : words.unit === 'euro'
                                      ? 'euros'
                                      : words.unit
                            }}
                        </span>
                    </div>
                    <InputError :message="error ?? wanted.problem" />
                    <button
                        v-if="wanted.value !== standard"
                        type="button"
                        class="justify-self-start text-sm underline underline-offset-4"
                        @click="typed = typedFrom(name, standard, money)"
                    >
                        Back to the engine's own number,
                        {{ limitText(name, standard, money) }}
                    </button>
                </div>

                <p class="text-sm">
                    <template
                        v-if="wanted.value === null || wanted.value === now"
                    >
                        Now it is
                        <strong>{{ limitText(name, now, money) }}</strong>.
                    </template>
                    <template v-else>
                        From {{ limitText(name, now, money) }} to
                        <strong>{{
                            limitText(name, wanted.value, money)
                        }}</strong
                        >.
                    </template>
                    {{ words.counts }}
                </p>
                <p
                    v-if="stopsNow"
                    class="rounded-lg border border-red-600/40 bg-red-600/10 px-3 py-2 text-sm"
                >
                    {{ version }} is already {{ euro(fallen) }} below its
                    highest value. With this number it is stopped at the next
                    check, and all its positions are closed.
                </p>
                <p
                    v-if="wrong"
                    class="rounded-lg border border-amber-500/60 bg-amber-500/10 px-3 py-2 text-sm"
                >
                    The last wish list, of Monday
                    {{ calendarDay(lastList?.monday) }}, {{ wrong }}. With this
                    number it would have been refused as a whole. The next one
                    may be too: then nothing new is traded in that week, and the
                    old positions stay.
                </p>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Back
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :variant="stopsNow ? 'destructive' : 'default'"
                        :disabled="
                            processing ||
                            wanted.value === null ||
                            wanted.value === now
                        "
                    >
                        <Spinner v-if="processing" />
                        {{ stopsNow ? 'Save, and let it be stopped' : 'Save' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
