<template>
    <ClinicLayout :title="$t('Roles & Permissions')" :fullWidth="true">
        <div class="space-y-6">
            <!-- Header -->
            <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-teal-50 text-teal-700 shadow-2xs">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                        </span>
                        <h1 class="text-2xl sm:text-3xl font-extrabold text-stone-900 tracking-tight">
                            {{ $t('Roles & Permissions') }}
                        </h1>
                    </div>
                    <p class="text-xs sm:text-sm text-stone-500">
                        {{ $t('Configure clinic roles, custom career tiers, and granular permission access.') }}
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <Link
                        href="/portal/staff"
                        class="inline-flex items-center gap-2 h-10 px-4 rounded-xl bg-white border border-stone-200 text-stone-700 font-bold text-xs shadow-2xs hover:bg-stone-50 transition"
                    >
                        {{ $t('Back to Clinic Staff') }}
                    </Link>

                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center gap-2 h-10 px-4 rounded-xl bg-teal-700 text-white font-bold text-xs shadow-sm hover:bg-teal-800 transition active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ $t('New Custom Role') }}</span>
                    </button>
                </div>
            </header>

            <!-- Main Two-Column Matrix -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Roles List -->
                <aside class="lg:col-span-4 bg-white rounded-2xl border border-stone-200 shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-stone-100 bg-stone-50/60 flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-600">
                            {{ $t('Clinic Roles') }} ({{ roles.length }})
                        </span>
                    </div>

                    <ul class="divide-y divide-stone-100">
                        <li v-for="role in roles" :key="role.id">
                            <button
                                type="button"
                                @click="selectRole(role)"
                                class="w-full text-start px-4 py-3.5 transition flex items-start justify-between gap-3"
                                :class="selectedRole?.id === role.id ? 'bg-teal-50/80 border-s-4 border-teal-600' : 'hover:bg-stone-50'"
                            >
                                <div class="min-w-0 space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-bold text-sm text-stone-900 truncate">{{ role.display_name }}</span>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold"
                                            :class="role.is_system ? 'bg-stone-100 text-stone-600' : 'bg-amber-100 text-amber-800'"
                                        >
                                            {{ role.is_system ? $t('System') : $t('Custom') }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] font-mono text-stone-400 truncate">{{ role.name }}</p>
                                </div>

                                <div class="shrink-0 text-end">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-stone-100 text-stone-700 text-[11px] font-semibold">
                                        {{ role.permissions.length }} {{ $t('perms') }}
                                    </span>
                                    <p class="text-[10px] text-stone-400 mt-1">
                                        {{ role.users_count }} {{ $t('staff') }}
                                    </p>
                                </div>
                            </button>
                        </li>
                    </ul>
                </aside>

                <!-- Selected Role Permission Editor -->
                <section v-if="selectedRole" class="lg:col-span-8 bg-white rounded-2xl border border-stone-200 shadow-2xs p-5 sm:p-6 space-y-6">
                    <form @submit.prevent="submitUpdate" class="space-y-6">
                        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-4 border-b border-stone-100">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <h2 class="text-lg font-extrabold text-stone-900">{{ selectedRole.display_name }}</h2>
                                    <span class="text-xs font-mono text-stone-400">({{ selectedRole.name }})</span>
                                </div>
                                <p class="text-xs text-stone-500">
                                    {{ $t('Toggle permissions below and save to update access across Web & Mobile.') }}
                                </p>
                            </div>

                            <button
                                v-if="!selectedRole.is_system && selectedRole.users_count === 0"
                                type="button"
                                @click="deleteSelectedRole"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 text-xs font-bold hover:bg-rose-100 transition"
                            >
                                {{ $t('Delete Role') }}
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Display Name') }}</label>
                                <input
                                    v-model="editForm.display_name"
                                    type="text"
                                    required
                                    class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500"
                                />
                                <p v-if="editForm.errors.display_name" class="mt-1 text-xs text-rose-600">{{ editForm.errors.display_name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Description') }}</label>
                                <input
                                    v-model="editForm.description"
                                    type="text"
                                    class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500"
                                />
                            </div>
                        </div>

                        <!-- Grouped Permissions -->
                        <div class="space-y-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-stone-600">
                                {{ $t('Assigned Permissions') }}
                            </h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div
                                    v-for="(groupPerms, groupName) in groupedPermissions"
                                    :key="groupName"
                                    class="rounded-xl border border-stone-200 bg-stone-50/50 p-4 space-y-3"
                                >
                                    <div class="flex items-center justify-between border-b border-stone-200/80 pb-2">
                                        <span class="text-xs font-extrabold uppercase tracking-wider text-teal-800">
                                            {{ groupName }}
                                        </span>
                                    </div>

                                    <label
                                        v-for="perm in groupPerms"
                                        :key="perm.id"
                                        class="flex items-start gap-2.5 cursor-pointer select-none"
                                    >
                                        <input
                                            v-model="editForm.permissions"
                                            type="checkbox"
                                            :value="perm.name"
                                            class="mt-0.5 rounded border-stone-300 text-teal-600 focus:ring-teal-500"
                                        />
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-stone-800 font-mono">{{ perm.name }}</div>
                                            <div v-if="perm.description" class="text-[11px] text-stone-500 leading-snug">
                                                {{ perm.description }}
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-4 border-t border-stone-100">
                            <button
                                type="submit"
                                :disabled="editForm.processing"
                                class="inline-flex items-center gap-2 h-10 px-5 rounded-xl bg-teal-700 text-white text-xs font-bold shadow-sm hover:bg-teal-800 disabled:opacity-50 transition"
                            >
                                {{ editForm.processing ? $t('Saving...') : $t('Save Role Permissions') }}
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        <!-- Create Custom Role Modal -->
        <div
            v-if="showCreateModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-stone-900/50 backdrop-blur-xs p-4"
        >
            <div class="w-full max-w-lg rounded-2xl bg-white border border-stone-200 shadow-xl overflow-hidden">
                <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between">
                    <h3 class="text-base font-extrabold text-stone-900">{{ $t('Create Custom Role') }}</h3>
                    <button type="button" @click="showCreateModal = false" class="text-stone-400 hover:text-stone-600 text-lg">&times;</button>
                </div>

                <form @submit.prevent="submitCreate" class="p-6 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Role Key (slug)') }}</label>
                        <input
                            v-model="createForm.name"
                            type="text"
                            required
                            placeholder="e.g. shift_supervisor"
                            class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm font-mono text-stone-900 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500"
                        />
                        <p v-if="createForm.errors.name" class="mt-1 text-xs text-rose-600">{{ createForm.errors.name }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Display Name') }}</label>
                        <input
                            v-model="createForm.display_name"
                            type="text"
                            required
                            placeholder="e.g. Shift Supervisor"
                            class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500"
                        />
                        <p v-if="createForm.errors.display_name" class="mt-1 text-xs text-rose-600">{{ createForm.errors.display_name }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-stone-700 mb-1">{{ $t('Description') }}</label>
                        <input
                            v-model="createForm.description"
                            type="text"
                            class="w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="h-10 px-4 rounded-xl border border-stone-200 text-stone-600 text-xs font-bold hover:bg-stone-50 transition"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="createForm.processing"
                            class="h-10 px-5 rounded-xl bg-teal-700 text-white text-xs font-bold hover:bg-teal-800 disabled:opacity-50 transition"
                        >
                            {{ $t('Create Role') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';

const props = defineProps({
    roles: {
        type: Array,
        default: () => [],
    },
    permissions: {
        type: Array,
        default: () => [],
    },
});

const selectedRole = ref(props.roles[0] || null);
const showCreateModal = ref(false);

const editForm = useForm({
    display_name: selectedRole.value?.display_name || '',
    description: selectedRole.value?.description || '',
    permissions: [...(selectedRole.value?.permissions || [])],
});

const createForm = useForm({
    name: '',
    display_name: '',
    description: '',
    permissions: [],
});

const selectRole = (role) => {
    selectedRole.value = role;
    editForm.display_name = role.display_name || '';
    editForm.description = role.description || '';
    editForm.permissions = [...(role.permissions || [])];
    editForm.clearErrors();
};

watch(
    () => props.roles,
    (newRoles) => {
        if (!newRoles.length) {
            selectedRole.value = null;
            return;
        }
        const match = selectedRole.value
            ? newRoles.find((r) => r.id === selectedRole.value.id)
            : null;
        selectRole(match || newRoles[0]);
    }
);

const groupedPermissions = computed(() => {
    const groups = {};
    for (const perm of props.permissions) {
        const g = perm.group || 'general';
        if (!groups[g]) {
            groups[g] = [];
        }
        groups[g].push(perm);
    }
    return groups;
});

const submitUpdate = () => {
    if (!selectedRole.value) return;
    editForm.put(`/portal/roles/${selectedRole.value.id}`, {
        preserveScroll: true,
    });
};

const openCreateModal = () => {
    createForm.reset();
    createForm.clearErrors();
    showCreateModal.value = true;
};

const submitCreate = () => {
    createForm.post('/portal/roles', {
        preserveScroll: true,
        onSuccess: () => {
            showCreateModal.value = false;
        },
    });
};

const deleteSelectedRole = () => {
    if (!selectedRole.value) return;
    router.delete(`/portal/roles/${selectedRole.value.id}`, {
        preserveScroll: true,
    });
};
</script>
