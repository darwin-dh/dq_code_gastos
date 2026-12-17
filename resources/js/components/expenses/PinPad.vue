<script setup lang="ts">
import { Delete } from '@lucide/vue';
import { onBeforeUnmount, onMounted } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        length?: number;
        disabled?: boolean;
        label?: string;
    }>(),
    { length: 4, disabled: false, label: 'PIN' },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    complete: [value: string];
}>();

function press(digit: string): void {
    if (props.disabled || props.modelValue.length >= props.length) {
        return;
    }

    const next = props.modelValue + digit;
    emit('update:modelValue', next);

    if (next.length === props.length) {
        emit('complete', next);
    }
}

function backspace(): void {
    if (!props.disabled) {
        emit('update:modelValue', props.modelValue.slice(0, -1));
    }
}

// Physical keyboard support, ignored while typing in a text field.
function onKeydown(event: KeyboardEvent): void {
    const target = event.target as HTMLElement | null;

    if (target?.closest('input, textarea, select')) {
        return;
    }

    if (/^\d$/.test(event.key)) {
        press(event.key);
        event.preventDefault();
    } else if (event.key === 'Backspace') {
        backspace();
        event.preventDefault();
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];
</script>

<template>
    <div>
        <div
            class="flex justify-center gap-3"
            role="img"
            :aria-label="`${label}: ${modelValue.length} de ${length} dígitos`"
        >
            <span
                v-for="i in length"
                :key="i"
                class="grid size-12 place-items-center rounded-lg border-2 transition"
                :class="
                    i <= modelValue.length
                        ? 'border-ink/70 bg-field'
                        : i === modelValue.length + 1
                          ? 'border-ink bg-card'
                          : 'border-input bg-field'
                "
            >
                <span
                    v-if="i <= modelValue.length"
                    class="size-3 rounded-full bg-ink"
                />
            </span>
        </div>

        <div class="mt-5 grid grid-cols-3 gap-2.5">
            <button
                v-for="key in keys"
                :key="key"
                type="button"
                class="h-12 rounded-lg border border-border bg-field text-lg font-medium transition hover:bg-accent active:scale-[0.97] disabled:opacity-50"
                :disabled="disabled"
                @click="press(key)"
            >
                {{ key }}
            </button>
            <span aria-hidden="true" />
            <button
                type="button"
                class="h-12 rounded-lg border border-border bg-field text-lg font-medium transition hover:bg-accent active:scale-[0.97] disabled:opacity-50"
                :disabled="disabled"
                @click="press('0')"
            >
                0
            </button>
            <button
                type="button"
                class="grid h-12 place-items-center rounded-lg border border-border bg-field transition hover:bg-accent active:scale-[0.97] disabled:opacity-50"
                :disabled="disabled || modelValue.length === 0"
                aria-label="Borrar último dígito"
                @click="backspace"
            >
                <Delete class="size-5" />
            </button>
        </div>
    </div>
</template>
