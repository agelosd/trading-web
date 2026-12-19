<script setup lang="ts">
// A plain HTML login form, sent by the browser itself (no JavaScript in between).
// The page never keeps its own copy of what is typed: browsers and password managers fill the boxes without
// telling the page, and a page-side copy (v-model) would write its stale, empty value back over them on the next
// redraw. So the boxes are left entirely to the browser:
// - the eye button only switches the password box between dots and text;
// - "Remember me" is an ordinary checkbox;
// - after a wrong password the page reloads: the password box is empty, the email is kept, the error is shown.
import { Head } from '@inertiajs/vue3';
import { Eye, EyeOff } from '@lucide/vue';
import { onMounted, ref, useTemplateRef } from 'vue';
import { store } from '@/routes/login';

defineOptions({
    layout: {
        title: 'Log in to your account',
        description: 'Enter your email and password below to log in',
    },
});

const props = defineProps<{
    csrfToken: string;
    email?: string;
    remember?: boolean;
    status?: string;
    errors?: Record<string, string>;
}>();

const showPassword = ref(false);
const emailBox = useTemplateRef<HTMLInputElement>('emailBox');
const passwordBox = useTemplateRef<HTMLInputElement>('passwordBox');
const rememberBox = useTemplateRef<HTMLInputElement>('rememberBox');

// Only the starting values are set, once; after that the boxes belong to the browser and to you.
onMounted(() => {
    if (emailBox.value && props.email) {
        emailBox.value.value = props.email;
    }
    if (rememberBox.value && props.remember) {
        rememberBox.value.checked = true;
    }

    const first = props.email ? passwordBox.value : emailBox.value;
    first?.focus();
});

const inputClass =
    'h-10 w-full rounded-md border border-input bg-transparent px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';
</script>

<template>
    <Head title="Log in" />

    <div
        v-if="status"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        {{ status }}
    </div>

    <form method="post" :action="store.url()" class="flex flex-col gap-6">
        <input type="hidden" name="_token" :value="csrfToken" />

        <div class="grid gap-2">
            <label for="email" class="text-sm font-medium">
                Email address
            </label>
            <input
                id="email"
                ref="emailBox"
                name="email"
                type="email"
                required
                autocomplete="username"
                autocapitalize="none"
                autocorrect="off"
                spellcheck="false"
                placeholder="email@example.com"
                :class="inputClass"
            />
            <p v-if="errors?.email" class="text-sm text-red-600">
                {{ errors.email }}
            </p>
        </div>

        <div class="grid gap-2">
            <label for="password" class="text-sm font-medium">Password</label>
            <div class="relative">
                <input
                    id="password"
                    ref="passwordBox"
                    name="password"
                    :type="showPassword ? 'text' : 'password'"
                    required
                    autocomplete="current-password"
                    autocapitalize="none"
                    autocorrect="off"
                    spellcheck="false"
                    placeholder="Password"
                    :class="[inputClass, 'pr-11']"
                />
                <button
                    type="button"
                    class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted-foreground hover:text-foreground"
                    :aria-label="
                        showPassword ? 'Hide password' : 'Show password'
                    "
                    @click="showPassword = !showPassword"
                >
                    <EyeOff v-if="showPassword" class="size-4" />
                    <Eye v-else class="size-4" />
                </button>
            </div>
            <p v-if="errors?.password" class="text-sm text-red-600">
                {{ errors.password }}
            </p>
        </div>

        <label class="flex items-center gap-3 text-sm">
            <input
                ref="rememberBox"
                name="remember"
                type="checkbox"
                class="size-4"
            />
            Remember me
        </label>

        <button
            type="submit"
            class="h-10 w-full rounded-md bg-primary text-sm font-medium text-primary-foreground hover:bg-primary/90"
            data-test="login-button"
        >
            Log in
        </button>
    </form>
</template>
