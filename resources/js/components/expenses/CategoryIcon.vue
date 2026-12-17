<script setup lang="ts">
import {
    Car,
    CircleEllipsis,
    Clapperboard,
    GraduationCap,
    HeartPulse,
    House,
    Repeat,
    ShoppingBag,
    Utensils,
    Zap,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = defineProps<{ category: string }>();

const icons: Record<string, Component> = {
    comida: Utensils,
    transporte: Car,
    hogar: House,
    servicios: Zap,
    salud: HeartPulse,
    educacion: GraduationCap,
    entretenimiento: Clapperboard,
    compras: ShoppingBag,
    suscripciones: Repeat,
    otros: CircleEllipsis,
};

const icon = computed(() => icons[props.category] ?? CircleEllipsis);
</script>

<template>
    <span
        class="grid size-8 shrink-0 place-items-center rounded-lg bg-accent text-ink"
    >
        <component :is="icon" class="size-4" />
    </span>
</template>
