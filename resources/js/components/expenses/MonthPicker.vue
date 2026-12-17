<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { monthLong, monthShort, shiftMonth } from '@/lib/money';

const props = defineProps<{
    month: string;
}>();

const label = computed(() => monthShort(props.month));

function go(delta: number): void {
    router.get(
        window.location.pathname,
        { mes: shiftMonth(props.month, delta) },
        { preserveScroll: true, preserveState: false },
    );
}
</script>

<template>
    <div
        class="flex items-center gap-1 rounded-full border border-border bg-card px-1 py-1 shadow-xs"
    >
        <button
            type="button"
            class="grid size-7 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
            :aria-label="`Mes anterior a ${monthLong(month)}`"
            @click="go(-1)"
        >
            <ChevronLeft class="size-4" />
        </button>
        <span
            class="min-w-16 text-center text-sm font-semibold tabular-nums"
            aria-live="polite"
        >
            {{ label }}
        </span>
        <button
            type="button"
            class="grid size-7 place-items-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
            :aria-label="`Mes siguiente a ${monthLong(month)}`"
            @click="go(1)"
        >
            <ChevronRight class="size-4" />
        </button>
    </div>
</template>
