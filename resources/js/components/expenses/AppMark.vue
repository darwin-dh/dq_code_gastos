<script setup lang="ts">
import { WalletMinimal } from '@lucide/vue';

withDefaults(defineProps<{ variant?: 'soft' | 'solid' }>(), {
    variant: 'soft',
});
</script>

<template>
    <span
        class="grid place-items-center rounded-lg"
        :class="
            variant === 'solid'
                ? 'size-12 bg-ink text-ink-foreground'
                : 'size-8 bg-accent text-ink'
        "
    >
        <WalletMinimal :class="variant === 'solid' ? 'size-6' : 'size-4'" />
    </span>
</template>
