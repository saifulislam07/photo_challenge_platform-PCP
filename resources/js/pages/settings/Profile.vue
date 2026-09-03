<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
        ],
    },
});

defineProps<{
    mustVerifyEmail?: boolean;
    status?: string;
    sharesDailyPhotos: boolean;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Profile settings" />

    <h1 class="sr-only">Profile settings</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profile"
            description="Update your name and email address"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Name</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Full name"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="Email address"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="bio">Bio</Label>
                <Textarea
                    id="bio"
                    class="mt-1 block w-full"
                    name="bio"
                    :default-value="user.bio ?? ''"
                    maxlength="1000"
                    placeholder="Tell the community about your photography"
                />
                <InputError class="mt-2" :message="errors.bio" />
            </div>

            <!-- The one control a member uses to stop being seen, so it
                 says plainly what switching it off does -- including that it
                 hides what they have already uploaded, not only what comes
                 next. -->
            <div class="flex items-start gap-3">
                <Checkbox
                    id="shares_daily_photos"
                    name="shares_daily_photos"
                    :default-value="sharesDailyPhotos"
                    value="1"
                    class="mt-0.5"
                />
                <div class="grid gap-1">
                    <Label for="shares_daily_photos">
                        Show my daily photographs to others
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        They appear on the public feed and on your profile.
                        Turning this off hides every daily photograph you have
                        uploaded, past and future. Your points, streak and
                        leaderboard place are unaffected, and work you enter
                        into an exhibition stays public either way.
                    </p>
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="avatar">Profile photo</Label>
                <div class="flex items-center gap-4">
                    <img
                        v-if="user.avatar_url"
                        :src="user.avatar_url"
                        alt=""
                        class="size-16 rounded-full object-cover"
                    />
                    <Input
                        id="avatar"
                        type="file"
                        class="mt-1 block w-full"
                        name="avatar"
                        accept="image/jpeg,image/png,image/webp"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    JPEG, PNG or WebP, up to 4 MB.
                </p>
                <InputError class="mt-2" :message="errors.avatar" />
            </div>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                <p class="-mt-4 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="send()"
                        as="button"
                        class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-green-600"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button :disabled="processing" data-test="update-profile-button"
                    >Save</Button
                >
            </div>
        </Form>
    </div>

    <DeleteUser />
</template>
