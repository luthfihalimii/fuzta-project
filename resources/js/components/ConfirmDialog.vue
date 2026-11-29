<script setup lang="ts">
import { ref, toRef, watch } from 'vue';
import { useDialog } from '@/composables/useDialog';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        message?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        danger?: boolean;
        reasonRequired?: boolean;
        reasonLabel?: string;
    }>(),
    {
        title: 'Konfirmasi',
        message: '',
        confirmLabel: 'Ya',
        cancelLabel: 'Batal',
        danger: false,
        reasonRequired: false,
        reasonLabel: 'Alasan',
    },
);

const emit = defineEmits<{
    confirm: [reason: string];
    cancel: [];
}>();

const panel = ref<HTMLElement | null>(null);
const reason = ref('');

useDialog(toRef(props, 'open'), panel, () => emit('cancel'));

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            reason.value = '';
        }
    },
);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            @click.self="emit('cancel')"
        >
            <div
                ref="panel"
                class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl"
            >
                <h2 class="text-lg font-semibold text-ink">{{ title }}</h2>
                <p v-if="message" class="mt-2 text-sm text-muted">
                    {{ message }}
                </p>
                <label v-if="reasonRequired" class="mt-4 block">
                    <span class="mb-1.5 block text-sm font-medium text-ink">
                        {{ reasonLabel }}
                    </span>
                    <input
                        v-model="reason"
                        type="text"
                        required
                        class="min-h-12 w-full rounded-xl border border-field-line bg-white px-3.5 text-base text-ink"
                    />
                </label>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        class="min-h-12 rounded-xl border border-line px-4 text-sm font-semibold text-ink"
                        @click="emit('cancel')"
                    >
                        {{ cancelLabel }}
                    </button>
                    <button
                        type="button"
                        class="min-h-12 rounded-xl px-4 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
                        :class="danger ? 'bg-danger' : 'bg-brand'"
                        :disabled="reasonRequired && reason.trim() === ''"
                        @click="emit('confirm', reason.trim())"
                    >
                        {{ confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
