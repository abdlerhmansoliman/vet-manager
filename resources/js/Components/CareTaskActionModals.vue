<template>
    <!-- Complete Task Modal -->
    <div
        v-if="completingTask"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="emit('close-complete')"
    >
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
            <h3 class="text-base font-extrabold text-stone-900">{{ $t('Complete Care Task') }}</h3>
            <p class="text-xs font-semibold text-stone-600">{{ completingTask.title }}</p>
            <form @submit.prevent="submitComplete" class="space-y-4">
                <div>
                    <label for="complete_price" class="block text-xs font-bold text-stone-700">
                        {{ $t('Invoice Price (:currency)', { currency }) }}
                    </label>
                    <input
                        id="complete_price"
                        v-model="completeForm.unit_price"
                        type="number"
                        step="0.01"
                        min="0"
                        @keydown="blockInvalidNumericKey($event, { allowDecimal: true })"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900 font-mono"
                    />
                </div>
                <div>
                    <label for="complete_notes" class="block text-xs font-bold text-stone-700">
                        {{ $t('Completion Notes (Optional)') }}
                    </label>
                    <textarea
                        id="complete_notes"
                        v-model="completeForm.completion_notes"
                        rows="2"
                        class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs text-stone-900"
                    />
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-stone-700 cursor-pointer">
                    <input v-model="completeForm.start_visit" type="checkbox" class="rounded border-stone-300 text-emerald-600" />
                    <span>{{ $t('Also open a clinical visit for full SOAP / medications') }}</span>
                </label>
                <div v-if="Object.keys(completeForm.errors).length > 0" class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5">
                    <p v-for="(err, field) in completeForm.errors" :key="field" class="font-semibold">{{ err }}</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="emit('close-complete')" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                        {{ $t('Cancel') }}
                    </button>
                    <button type="submit" :disabled="completeForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                        {{ completeForm.processing ? $t('Saving...') : $t('Mark Completed') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reschedule Task Modal -->
    <div
        v-if="reschedulingTask"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="emit('close-reschedule')"
    >
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
            <h3 class="text-base font-extrabold text-stone-900">{{ $t('Reschedule Care Task') }}</h3>
            <form @submit.prevent="submitReschedule" class="space-y-4">
                <div>
                    <label for="resched_date" class="block text-xs font-bold text-stone-700">{{ $t('New Due Date') }} *</label>
                    <input id="resched_date" v-model="rescheduleForm.due_date" type="date" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                </div>
                <div>
                    <label for="resched_time" class="block text-xs font-bold text-stone-700">{{ $t('New Time (Optional)') }}</label>
                    <input id="resched_time" v-model="rescheduleForm.due_time" type="time" class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs font-mono" />
                </div>
                <div v-if="Object.keys(rescheduleForm.errors).length > 0" class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5">
                    <p v-for="(err, field) in rescheduleForm.errors" :key="field" class="font-semibold">{{ err }}</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="emit('close-reschedule')" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                        {{ $t('Cancel') }}
                    </button>
                    <button type="submit" :disabled="rescheduleForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">
                        {{ rescheduleForm.processing ? $t('Saving...') : $t('Save New Date') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Skip Task Modal -->
    <div
        v-if="skippingTask"
        role="dialog"
        aria-modal="true"
        class="fixed inset-0 z-50 bg-stone-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="emit('close-skip')"
    >
        <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-stone-200 p-6 space-y-4">
            <h3 class="text-base font-extrabold text-stone-900">{{ $t('Skip Care Task') }}</h3>
            <form @submit.prevent="submitSkip" class="space-y-4">
                <div>
                    <label for="skip_task_reason" class="block text-xs font-bold text-stone-700">{{ $t('Reason for Skipping') }} *</label>
                    <textarea id="skip_task_reason" v-model="skipForm.reason" rows="2" required class="mt-1.5 w-full rounded-xl border border-stone-300 px-3.5 py-2 text-xs" />
                    <p v-if="skipForm.errors.reason" class="text-xs text-rose-600 mt-1 font-semibold">{{ skipForm.errors.reason }}</p>
                </div>
                <div
                    v-if="Object.entries(skipForm.errors).some(([field]) => field !== 'reason')"
                    class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 space-y-0.5"
                >
                    <p v-for="(err, field) in skipForm.errors" :key="field" v-show="field !== 'reason'" class="font-semibold">{{ err }}</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="emit('close-skip')" class="px-4 py-2 rounded-xl text-xs font-bold text-stone-600 bg-stone-100">
                        {{ $t('Cancel') }}
                    </button>
                    <button type="submit" :disabled="skipForm.processing" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-stone-700 hover:bg-stone-800">
                        {{ skipForm.processing ? $t('Saving...') : $t('Confirm Skip') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { blockInvalidNumericKey } from '@/utils/numericInput';

const props = defineProps({
    completingTask: { type: Object, default: null },
    reschedulingTask: { type: Object, default: null },
    skippingTask: { type: Object, default: null },
    currency: { type: String, default: 'USD' },
    today: { type: String, default: '' },
});

const emit = defineEmits(['close-complete', 'close-reschedule', 'close-skip']);

const completeForm = useForm({
    unit_price: '0.00',
    completion_notes: '',
    start_visit: false,
});

const rescheduleForm = useForm({
    due_date: '',
    due_time: '',
});

const skipForm = useForm({
    reason: '',
});

watch(
    () => props.completingTask,
    (task) => {
        if (!task) return;
        completeForm.clearErrors();
        completeForm.reset();
        completeForm.unit_price = task.unit_price || '0.00';
    }
);

watch(
    () => props.reschedulingTask,
    (task) => {
        if (!task) return;
        rescheduleForm.clearErrors();
        rescheduleForm.due_date = task.due_date || props.today || new Date().toISOString().slice(0, 10);
        rescheduleForm.due_time = task.due_time || '';
    }
);

watch(
    () => props.skippingTask,
    (task) => {
        if (!task) return;
        skipForm.clearErrors();
        skipForm.reset();
    }
);

const submitComplete = () => {
    if (!props.completingTask) return;
    completeForm.post(`/portal/care-tasks/${props.completingTask.id}/complete`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('close-complete'),
    });
};

const submitReschedule = () => {
    if (!props.reschedulingTask) return;
    rescheduleForm.post(`/portal/care-tasks/${props.reschedulingTask.id}/reschedule`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('close-reschedule'),
    });
};

const submitSkip = () => {
    if (!props.skippingTask) return;
    skipForm.post(`/portal/care-tasks/${props.skippingTask.id}/skip`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => emit('close-skip'),
    });
};
</script>
