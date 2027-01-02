<template>
    <ClinicLayout :title="`${$t('Client')}: ${client.name}`">
        <div class="space-y-6 pb-12">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <Link href="/portal/clients" class="text-xs font-semibold text-emerald-700 hover:underline inline-flex items-center gap-1">
                            <span class="rtl:rotate-180">&larr;</span>
                            <span>{{ $t('Clients') }}</span>
                        </Link>
                        <span class="text-stone-300">/</span>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-stone-900 tracking-tight">
                            {{ client.name }}
                        </h1>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-full text-[11px] font-bold',
                                client.client_type === 'individual'
                                    ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
                                    : client.client_type === 'farm_manager'
                                    ? 'bg-teal-50 text-teal-800 border border-teal-200'
                                    : 'bg-amber-50 text-amber-800 border border-amber-200'
                            ]"
                        >
                            {{
                                client.client_type === 'individual'
                                    ? $t('Individual Pet Owner')
                                    : client.client_type === 'farm_manager'
                                    ? $t('Farm Manager')
                                    : $t('Livestock Enterprise')
                            }}
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-stone-500 mt-1">
                        {{ client.phone_primary || $t('No phone') }}
                        <template v-if="client.contact_person">
                            &bull; {{ client.contact_person }}
                        </template>
                    </p>
                </div>

                <div class="flex items-center gap-2.5 self-start sm:self-auto">
                    <Link
                        :href="`/portal/clients/${client.id}/edit`"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-stone-700 bg-white hover:bg-stone-50 border border-stone-200 shadow-2xs transition active:scale-95"
                    >
                        {{ $t('Edit Client') }}
                    </Link>

                    <Link
                        :href="`/portal/patients/create?client_id=${client.id}`"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ $t('Register Animal') }}</span>
                    </Link>
                </div>
            </div>

            <!-- CLIENT DETAILS CARD -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs">
                <h3 class="text-xs font-bold uppercase tracking-wider text-stone-400 mb-4 pb-2 border-b border-stone-100">
                    {{ $t('Account & Contact Details') }}
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <span class="text-stone-400 font-medium block">{{ $t('Primary Mobile Phone') }}</span>
                        <span class="font-bold text-stone-900 text-sm mt-0.5 block font-mono">{{ client.phone_primary || '—' }}</span>
                    </div>

                    <div>
                        <span class="text-stone-400 font-medium block">{{ $t('Secondary / Night Duty Phone') }}</span>
                        <span class="font-bold text-stone-900 text-sm mt-0.5 block font-mono">{{ client.phone_secondary || '—' }}</span>
                    </div>

                    <div>
                        <span class="text-stone-400 font-medium block">{{ $t('Contact Person / Representative') }}</span>
                        <span class="font-bold text-stone-900 text-sm mt-0.5 block">{{ client.contact_person || '—' }}</span>
                    </div>
                </div>

                <div v-if="client.physical_address" class="mt-4 pt-4 border-t border-stone-100 text-xs">
                    <span class="text-stone-400 font-medium block">{{ $t('Physical Address / Farm Location') }}</span>
                    <span class="font-semibold text-stone-800 block mt-0.5">{{ client.physical_address }}</span>
                </div>

                <div v-if="client.notes" class="mt-4 pt-4 border-t border-stone-100 text-xs">
                    <span class="text-stone-400 font-medium block">{{ $t('Internal Account Notes & Biosecurity Instructions') }}</span>
                    <span class="font-medium text-stone-700 block mt-0.5 whitespace-pre-line">{{ client.notes }}</span>
                </div>
            </div>

            <!-- ASSOCIATED PATIENTS LIST -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">{{ $t('Registered Patients') }} ({{ patients.length }})</h2>
                        <p class="text-xs text-stone-500">{{ $t('Animals belonging to this client or stable.') }}</p>
                    </div>

                    <Link
                        :href="`/portal/patients/create?client_id=${client.id}`"
                        class="text-xs font-bold text-emerald-700 hover:underline"
                    >
                        + {{ $t('Add Animal') }}
                    </Link>
                </div>

                <div v-if="patients.length === 0" class="py-12 text-center text-stone-500 text-xs">
                    {{ $t('No animals registered under this client yet.') }}
                </div>

                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <Link
                        v-for="p in patients"
                        :key="p.id"
                        :href="`/portal/patients/${p.id}`"
                        class="p-4 rounded-xl border border-stone-200 hover:border-emerald-300 hover:shadow-xs transition bg-stone-50/40 hover:bg-white"
                    >
                        <div class="flex items-start justify-between">
                            <div>
                                <h4 class="text-sm font-bold text-stone-900 hover:text-emerald-700 transition">
                                    {{ p.name_or_tag }}
                                </h4>
                                <span class="text-xs text-stone-500 block">{{ p.species }} &bull; {{ p.breed || $t('Mixed') }}</span>
                            </div>
                            <StatusBadge :status="p.status || 'active'" />
                        </div>

                        <div class="mt-3 pt-2 border-t border-stone-100 flex items-center justify-between text-[11px] text-stone-400">
                            <span>{{ $t('Weight') }}: <strong class="text-stone-600">{{ p.current_weight_kg ? `${p.current_weight_kg} kg` : '—' }}</strong></span>
                            <span class="text-emerald-600 font-semibold inline-flex items-center gap-1">
                                <span>{{ $t('Open Profile') }}</span>
                                <span class="rtl:rotate-180">&rarr;</span>
                            </span>
                        </div>
                    </Link>
                </div>
            </div>

            <!-- CLIENT ATTACHMENTS (IMAGES & PDF) -->
            <div class="p-6 rounded-2xl bg-white border border-stone-200 shadow-2xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-stone-100">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">
                            {{ $t('Client Attachments') }} ({{ attachments.length }})
                        </h2>
                        <p class="text-xs text-stone-500">
                            {{ $t('Images and PDF documents attached to this client.') }}
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="showUploadForm = !showUploadForm"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-2xs transition active:scale-95 self-start sm:self-auto"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>{{ $t('Add Attachment') }}</span>
                    </button>
                </div>

                <!-- COLLAPSIBLE UPLOAD FORM -->
                <form
                    v-if="showUploadForm"
                    @submit.prevent="submitAttachment"
                    class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/30 space-y-4"
                >
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1.5">
                                {{ $t('Attachment File (Image or PDF)') }} <span class="text-rose-500">*</span>
                            </label>
                            <input
                                ref="fileInput"
                                type="file"
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                @change="onFileSelected"
                                class="block w-full text-xs text-stone-700 file:me-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-100 file:text-emerald-800 hover:file:bg-emerald-200 cursor-pointer"
                                required
                            />
                            <p class="mt-1 text-[11px] text-stone-500">
                                {{ $t('Accepted formats: JPG, PNG, WebP, PDF (max 20 MB).') }}
                            </p>
                            <p v-if="attachmentForm.errors.file" class="mt-1 text-xs text-rose-600 font-semibold">
                                {{ attachmentForm.errors.file }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-stone-700 mb-1.5">
                                {{ $t('Title (Optional)') }}
                            </label>
                            <input
                                v-model="attachmentForm.title"
                                type="text"
                                maxlength="191"
                                :placeholder="$t('e.g. National ID, Contract, Medical History PDF')"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs sm:text-sm text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="attachmentForm.errors.title" class="mt-1 text-xs text-rose-600 font-semibold">
                                {{ attachmentForm.errors.title }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="cancelUpload"
                            class="px-3.5 py-2 rounded-xl text-xs font-semibold text-stone-600 hover:bg-stone-100 transition"
                        >
                            {{ $t('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="attachmentForm.processing || !attachmentForm.file"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-2xs transition active:scale-95 disabled:opacity-50"
                        >
                            {{ attachmentForm.processing ? $t('Uploading...') : $t('Upload Attachment') }}
                        </button>
                    </div>
                </form>

                <!-- EMPTY STATE -->
                <div v-if="attachments.length === 0" class="py-10 text-center text-stone-500 text-xs">
                    {{ $t('No attachments uploaded for this client yet.') }}
                </div>

                <!-- ATTACHMENTS GRID -->
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div
                        v-for="att in attachments"
                        :key="att.id"
                        class="rounded-xl border border-stone-200 bg-stone-50/40 overflow-hidden flex flex-col justify-between hover:border-emerald-300 transition"
                    >
                        <!-- Preview Area -->
                        <button
                            v-if="isImageAttachment(att)"
                            type="button"
                            @click="previewImage = att"
                            class="relative w-full h-44 bg-stone-100 overflow-hidden group text-start"
                        >
                            <img
                                :src="att.url"
                                :alt="att.title || $t('Image')"
                                class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                            />
                            <span class="absolute top-2 start-2 px-2 py-0.5 rounded-md text-[10px] font-bold bg-black/60 text-white">
                                {{ $t('Image') }}
                            </span>
                        </button>

                        <a
                            v-else
                            :href="att.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="w-full h-44 bg-rose-50/60 flex flex-col items-center justify-center gap-2 p-4 hover:bg-rose-50 transition text-center"
                        >
                            <div class="w-14 h-14 rounded-2xl bg-rose-100 text-rose-700 flex items-center justify-center">
                                <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800">
                                {{ $t('PDF Document') }}
                            </span>
                        </a>

                        <!-- Card Footer -->
                        <div class="p-3.5 bg-white border-t border-stone-100 space-y-2">
                            <div>
                                <h4 class="text-xs font-bold text-stone-900 truncate" :title="att.title">
                                    {{ att.title || (isPdfAttachment(att) ? $t('PDF Document') : $t('Image')) }}
                                </h4>
                                <p class="text-[11px] text-stone-400 font-mono mt-0.5">
                                    {{ formatBytes(att.file_size_bytes) }}
                                </p>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-1">
                                <button
                                    v-if="isImageAttachment(att)"
                                    type="button"
                                    @click="previewImage = att"
                                    class="text-xs font-bold text-emerald-700 hover:underline"
                                >
                                    {{ $t('View Image') }}
                                </button>
                                <a
                                    v-else
                                    :href="att.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-xs font-bold text-emerald-700 hover:underline"
                                >
                                    {{ $t('Open PDF') }}
                                </a>

                                <button
                                    type="button"
                                    @click="deleteAttachment(att)"
                                    class="text-xs font-bold text-rose-600 hover:text-rose-800 transition"
                                >
                                    {{ $t('Delete Attachment') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- IMAGE LIGHTBOX MODAL -->
        <div
            v-if="previewImage"
            class="fixed inset-0 z-50 bg-black/85 flex items-center justify-center p-4"
            @click.self="previewImage = null"
        >
            <div class="relative max-w-4xl w-full bg-stone-950 rounded-2xl overflow-hidden border border-stone-800 shadow-2xl">
                <div class="flex items-center justify-between px-4 py-3 border-b border-stone-800 text-white">
                    <span class="text-xs sm:text-sm font-bold truncate">
                        {{ previewImage.title || $t('Image') }}
                    </span>
                    <button
                        type="button"
                        @click="previewImage = null"
                        class="px-3 py-1 rounded-lg text-xs font-bold bg-stone-800 hover:bg-stone-700 text-white transition"
                    >
                        {{ $t('Close') }}
                    </button>
                </div>
                <div class="p-4 flex items-center justify-center max-h-[80vh] overflow-auto">
                    <img
                        :src="previewImage.url"
                        :alt="previewImage.title || $t('Image')"
                        class="max-h-[72vh] w-auto rounded-lg object-contain"
                    />
                </div>
            </div>
        </div>
    </ClinicLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClinicLayout from '@/Layouts/ClinicLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';

const props = defineProps({
    client: {
        type: Object,
        required: true,
    },
    patients: {
        type: Array,
        default: () => [],
    },
    attachments: {
        type: Array,
        default: () => [],
    },
});

const showUploadForm = ref(false);
const fileInput = ref(null);
const previewImage = ref(null);

const attachmentForm = useForm({
    file: null,
    title: '',
});

const onFileSelected = (event) => {
    const files = event.target?.files;
    attachmentForm.file = files && files.length > 0 ? files[0] : null;
};

const cancelUpload = () => {
    showUploadForm.value = false;
    attachmentForm.reset();
    attachmentForm.clearErrors();
    if (fileInput.value) {
        fileInput.value.value = '';
    }
};

const submitAttachment = () => {
    attachmentForm.post(`/portal/clients/${props.client.id}/attachments`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            cancelUpload();
        },
    });
};

const deleteAttachment = (att) => {
    if (!window.confirm(trans('Are you sure you want to delete this attachment?'))) {
        return;
    }

    router.delete(`/portal/clients/${props.client.id}/attachments/${att.id}`, {
        preserveScroll: true,
    });
};

const isPdfAttachment = (att) => {
    const mime = (att?.mime_type || '').toLowerCase();
    const url = (att?.url || '').toLowerCase();
    return mime === 'application/pdf' || url.includes('.pdf');
};

const isImageAttachment = (att) => !isPdfAttachment(att);

const formatBytes = (bytes) => {
    const size = Number(bytes || 0);
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(2)} MB`;
};
</script>
