<script setup lang="ts">
import {
    ArrowLeftRight,
    Banknote,
    CreditCard,
    Ellipsis,
    WalletCards,
} from '@lucide/vue';
import { RadioGroupItem, RadioGroupRoot } from 'reka-ui';
import type { Component } from 'vue';
import type { Option } from '@/types';

defineProps<{
    options: Option[];
    invalid?: boolean;
}>();

const model = defineModel<string>({ required: true });

const icons: Record<string, Component> = {
    efectivo: Banknote,
    debito: WalletCards,
    credito: CreditCard,
    transferencia: ArrowLeftRight,
    otro: Ellipsis,
};

// Shorter labels so five options fit on a phone.
const shortLabels: Record<string, string> = {
    debito: 'Débito',
    credito: 'Crédito',
};
</script>

<template>
    <RadioGroupRoot
        v-model="model"
        class="grid grid-cols-3 gap-2"
        aria-label="Forma de pago"
        :aria-invalid="invalid || undefined"
    >
        <RadioGroupItem
            v-for="option in options"
            :key="option.value"
            :value="option.value"
            :title="option.label"
            class="group flex h-16 flex-col items-center justify-center gap-1 rounded-xl border border-input bg-field text-xs font-medium text-muted-foreground transition outline-none hover:border-ink/30 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/40 data-[state=checked]:border-ink data-[state=checked]:bg-ink data-[state=checked]:text-ink-foreground"
        >
            <component :is="icons[option.value] ?? Ellipsis" class="size-5" />
            {{ shortLabels[option.value] ?? option.label }}
        </RadioGroupItem>
    </RadioGroupRoot>
</template>
