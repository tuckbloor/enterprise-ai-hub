<script setup lang="ts">
import { Head, router, useHttp, usePage } from '@inertiajs/vue3';
import { ShieldCheck, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index } from '@/routes/permissions';
import { update as updateDepartment } from '@/routes/permissions/departments';
import { update as updateUser } from '@/routes/permissions/users';

type Account = {
    id: number;
    name: string;
    email: string;
    factory_role: 'manager' | 'operator';
};
type Department = { slug: string; name: string; manager_only: boolean };

const props = defineProps<{
    users: Account[];
    departments: Department[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Users & permissions', href: index() }] },
});

const page = usePage();
const view = ref<'users' | 'departments'>('users');
const filter = ref('');
const managerCount = computed(
    () => props.users.filter((user) => user.factory_role === 'manager').length,
);
const filteredUsers = computed(() => {
    const term = filter.value.trim().toLowerCase();
    return props.users.filter((user) =>
        [user.name, user.email, user.factory_role].some((value) =>
            value.toLowerCase().includes(term),
        ),
    );
});
const role = useHttp<{ role: string }>({ role: '' });
const access = useHttp<{ manager_only: boolean }>({ manager_only: false });
const feedback = ref<{ key: string; message: string; error: boolean } | null>(
    null,
);
const pending = ref<string | null>(null);

async function saveRole(user: Account, event: Event) {
    if (!(event.currentTarget instanceof HTMLFormElement) || pending.value) {
        return;
    }
    const value = new FormData(event.currentTarget).get('role');
    if (typeof value !== 'string' || value === user.factory_role) {
        return;
    }

    const key = `user-${user.id}`;
    pending.value = key;
    feedback.value = null;
    role.role = value;
    try {
        await role.submit(updateUser(user.id), {
            onSuccess: () => {
                if (
                    user.id === page.props.auth.user.id &&
                    value === 'operator'
                ) {
                    router.visit(dashboard(), { replace: true });
                    return;
                }

                feedback.value = {
                    key,
                    message: 'Permission saved.',
                    error: false,
                };
                router.reload({ only: ['users'] });
            },
            onError: (errors) => {
                feedback.value = {
                    key,
                    message:
                        errors.role ?? 'Review the account role and try again.',
                    error: true,
                };
            },
        });
    } catch {
        feedback.value = {
            key,
            message: 'Could not save the role. Try again.',
            error: true,
        };
    } finally {
        pending.value = null;
    }
}

async function saveAccess(department: Department, event: Event) {
    if (!(event.currentTarget instanceof HTMLFormElement) || pending.value) {
        return;
    }
    const managerOnly =
        new FormData(event.currentTarget).get('access') === 'manager';
    if (managerOnly === department.manager_only) {
        return;
    }

    pending.value = department.slug;
    feedback.value = null;
    access.manager_only = managerOnly;
    try {
        await access.submit(updateDepartment(department.slug), {
            onSuccess: () => {
                feedback.value = {
                    key: department.slug,
                    message: 'Access saved.',
                    error: false,
                };
                router.reload({ only: ['departments'] });
            },
            onError: (errors) => {
                feedback.value = {
                    key: department.slug,
                    message:
                        errors.manager_only ??
                        'Review department access and try again.',
                    error: true,
                };
            },
        });
    } catch {
        feedback.value = {
            key: department.slug,
            message: 'Could not save access. Try again.',
            error: true,
        };
    } finally {
        pending.value = null;
    }
}
</script>

<template>
    <div class="mx-auto grid w-full max-w-6xl gap-5 px-4 py-5 sm:px-8 sm:py-8">
        <Head title="Users & permissions" />
        <header
            class="grid gap-2 rounded-2xl bg-[#17382c] p-6 text-white sm:p-8"
        >
            <ShieldCheck class="size-6 text-[#d7f88d]" aria-hidden="true" />
            <h1 class="text-3xl font-semibold tracking-tight">
                Users &amp; permissions
            </h1>
            <p class="text-sm text-[#dce8dc]">
                Manage account roles and choose which factory departments
                operators can access.
            </p>
        </header>

        <nav aria-label="Permission settings" class="flex flex-wrap gap-2">
            <Button
                type="button"
                :variant="view === 'users' ? 'default' : 'outline'"
                :aria-pressed="view === 'users'"
                @click="view = 'users'"
                >All users</Button
            >
            <Button
                type="button"
                :variant="view === 'departments' ? 'default' : 'outline'"
                :aria-pressed="view === 'departments'"
                @click="view = 'departments'"
                >Department access</Button
            >
        </nav>

        <section
            v-if="view === 'users'"
            aria-labelledby="user-roles-heading"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6"
        >
            <header class="grid gap-1">
                <h2
                    id="user-roles-heading"
                    class="flex items-center gap-2 text-lg font-semibold"
                >
                    <Users class="size-5" aria-hidden="true" /> All users
                </h2>
                <p class="text-sm text-muted-foreground">
                    Choose a permission level from the dropdown and save it. The
                    factory must keep at least one Manager.
                </p>
            </header>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <label class="grid w-full max-w-sm gap-1 text-sm font-medium">
                    Find a user
                    <input
                        v-model="filter"
                        type="search"
                        placeholder="Search by name, email or permission"
                        class="rounded-md border bg-background px-3 py-2 text-sm"
                    />
                </label>
                <p class="text-sm text-muted-foreground">
                    {{ filteredUsers.length }} of {{ users.length }} users
                </p>
            </div>
            <p
                v-if="!filteredUsers.length"
                class="text-sm text-muted-foreground"
            >
                No users match your search.
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    aria-hidden="true"
                    class="hidden grid-cols-[minmax(0,1fr)_10rem_14rem] gap-3 bg-muted/50 p-3 text-xs font-semibold text-muted-foreground md:grid"
                >
                    <span>User</span><span>Current permission</span
                    ><span>Change permission</span>
                </li>
                <li
                    v-for="user in filteredUsers"
                    :key="user.id"
                    class="grid gap-3 p-3 md:grid-cols-[minmax(0,1fr)_10rem_14rem] md:items-start"
                >
                    <div class="grid min-w-0 gap-0.5">
                        <span class="truncate font-medium"
                            >{{ user.name
                            }}<span
                                v-if="user.id === page.props.auth.user.id"
                                class="ml-2 text-xs text-muted-foreground"
                                >(you)</span
                            ></span
                        >
                        <span class="text-sm break-all text-muted-foreground">{{
                            user.email
                        }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-muted-foreground md:sr-only"
                            >Current permission</span
                        >
                        <span
                            class="rounded-full border bg-muted px-2.5 py-1 text-xs font-medium capitalize"
                            >{{ user.factory_role }}</span
                        >
                    </div>
                    <form
                        class="flex flex-wrap items-center gap-2"
                        @submit.prevent="saveRole(user, $event)"
                    >
                        <select
                            name="role"
                            :value="user.factory_role"
                            :aria-label="`Change permission for ${user.name} (${user.email})`"
                            :disabled="pending !== null"
                            class="rounded-md border bg-background px-2 py-1.5 text-sm"
                        >
                            <option
                                value="operator"
                                :disabled="
                                    user.factory_role === 'manager' &&
                                    managerCount === 1
                                "
                            >
                                Operator
                            </option>
                            <option value="manager">Manager</option>
                        </select>
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            :disabled="pending !== null"
                        >
                            {{
                                pending === `user-${user.id}`
                                    ? 'Saving…'
                                    : 'Save permission'
                            }}
                        </Button>
                        <p
                            v-if="feedback?.key === `user-${user.id}`"
                            :role="feedback.error ? 'alert' : 'status'"
                            :class="
                                feedback.error
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            class="basis-full text-xs"
                        >
                            {{ feedback.message }}
                        </p>
                    </form>
                </li>
            </ul>
        </section>

        <section
            v-else
            aria-labelledby="department-access-heading"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6"
        >
            <header class="grid gap-1">
                <h2
                    id="department-access-heading"
                    class="text-lg font-semibold"
                >
                    Department access
                </h2>
                <p class="text-sm text-muted-foreground">
                    These settings apply to department pages, source records and
                    MCP answers. Restricting Production also restricts job
                    investigations to managers.
                </p>
            </header>
            <p v-if="!departments.length" class="text-sm text-muted-foreground">
                No departments are available yet.
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="department in departments"
                    :key="department.slug"
                    class="grid gap-3 p-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                >
                    <span class="font-medium">{{ department.name }}</span>
                    <form
                        class="flex flex-wrap items-center gap-2"
                        @submit.prevent="saveAccess(department, $event)"
                    >
                        <select
                            name="access"
                            :value="
                                department.manager_only ? 'manager' : 'everyone'
                            "
                            :aria-label="`Access to ${department.name}`"
                            :disabled="pending !== null"
                            class="rounded-md border bg-background px-2 py-1.5 text-sm"
                        >
                            <option value="everyone">
                                Operators and managers
                            </option>
                            <option value="manager">Managers only</option>
                        </select>
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            :disabled="pending !== null"
                            >{{
                                pending === department.slug
                                    ? 'Saving…'
                                    : 'Save access'
                            }}</Button
                        >
                        <p
                            v-if="feedback?.key === department.slug"
                            :role="feedback.error ? 'alert' : 'status'"
                            :class="
                                feedback.error
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            class="basis-full text-xs"
                        >
                            {{ feedback.message }}
                        </p>
                    </form>
                </li>
            </ul>
        </section>
    </div>
</template>
