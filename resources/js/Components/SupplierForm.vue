<template>
    <form
        @submit.prevent="submit"
        class="bg-white rounded-2xl border border-stone-200 p-6 shadow-2xs space-y-4"
    >
        <div>
            <label for="sup_name" class="block text-xs font-bold text-stone-700">
                {{ $t('Supplier Name') }} *
            </label>
            <input
                id="sup_name"
                v-model="form.name"
                type="text"
                required
                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            />
            <p v-if="form.errors.name" class="text-xs text-rose-600 mt-1 font-semibold">
                {{ form.errors.name }}
            </p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="sup_contact" class="block text-xs font-bold text-stone-700">
                    {{ $t('Contact Person') }}
                </label>
                <input
                    id="sup_contact"
                    v-model="form.contact_person"
                    type="text"
                    class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
                <p v-if="form.errors.contact_person" class="text-xs text-rose-600 mt-1 font-semibold">
                    {{ form.errors.contact_person }}
                </p>
            </div>
            <div>
                <label for="sup_phone" class="block text-xs font-bold text-stone-700">
                    {{ $t('Phone') }}
                </label>
                <input
                    id="sup_phone"
                    v-model="form.phone"
                    type="text"
                    class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
                <p v-if="form.errors.phone" class="text-xs text-rose-600 mt-1 font-semibold">
                    {{ form.errors.phone }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="sup_email" class="block text-xs font-bold text-stone-700">
                    {{ $t('Email') }}
                </label>
                <input
                    id="sup_email"
                    v-model="form.email"
                    type="email"
                    class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
                <p v-if="form.errors.email" class="text-xs text-rose-600 mt-1 font-semibold">
                    {{ form.errors.email }}
                </p>
            </div>
            <div>
                <label for="sup_tax_number" class="block text-xs font-bold text-stone-700">
                    {{ $t('Tax Number') }}
                </label>
                <input
                    id="sup_tax_number"
                    v-model="form.tax_number"
                    type="text"
                    class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
                <p v-if="form.errors.tax_number" class="text-xs text-rose-600 mt-1 font-semibold">
                    {{ form.errors.tax_number }}
                </p>
            </div>
        </div>

        <div>
            <label for="sup_address" class="block text-xs font-bold text-stone-700">
                {{ $t('Address') }}
            </label>
            <input
                id="sup_address"
                v-model="form.address"
                type="text"
                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            />
            <p v-if="form.errors.address" class="text-xs text-rose-600 mt-1 font-semibold">
                {{ form.errors.address }}
            </p>
        </div>

        <div>
            <label for="sup_notes" class="block text-xs font-bold text-stone-700">
                {{ $t('Notes') }}
            </label>
            <textarea
                id="sup_notes"
                v-model="form.notes"
                rows="3"
                class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            ></textarea>
            <p v-if="form.errors.notes" class="text-xs text-rose-600 mt-1 font-semibold">
                {{ form.errors.notes }}
            </p>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <Link
                href="/portal/suppliers"
                class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100 hover:bg-stone-200 transition"
            >
                {{ $t('Cancel') }}
            </Link>
            <button
                type="submit"
                :disabled="form.processing"
                class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 transition"
            >
                {{ form.processing ? $t('Saving...') : $t('Save Supplier') }}
            </button>
        </div>
    </form>
</template>

<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    supplier: { type: Object, default: null },
});

const form = useForm({
    name: props.supplier?.name || '',
    contact_person: props.supplier?.contact_person || '',
    phone: props.supplier?.phone || '',
    email: props.supplier?.email || '',
    address: props.supplier?.address || '',
    tax_number: props.supplier?.tax_number || '',
    notes: props.supplier?.notes || '',
});

const submit = () => {
    if (props.supplier?.id) {
        form.put(`/portal/suppliers/${props.supplier.id}`);
        return;
    }

    form.post('/portal/suppliers');
};
</script>
