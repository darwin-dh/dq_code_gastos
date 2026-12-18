<script setup lang="ts">
import { computed } from 'vue';
import type { Taxpayer } from '@/types';

const props = defineProps<{ taxpayer: Taxpayer }>();

const active = computed(
    () => props.taxpayer.status?.toUpperCase() === 'ACTIVO',
);

function yesNo(value: boolean | null): string {
    return value === null ? '' : value ? 'Sí' : 'No';
}

const rows = computed(
    () =>
        [
            ['Tipo', props.taxpayer.type],
            ['Régimen', props.taxpayer.regime],
            ['Categoría', props.taxpayer.category],
            ['Actividad principal', props.taxpayer.activity],
            [
                'Obligado a llevar contabilidad',
                yesNo(props.taxpayer.keeps_accounting),
            ],
            ['Agente de retención', yesNo(props.taxpayer.withholding_agent)],
            ['Contribuyente especial', yesNo(props.taxpayer.special_taxpayer)],
            ['Inicio de actividades', props.taxpayer.started_at],
        ].filter(([, value]) => value) as [string, string][],
);
</script>

<template>
    <div class="rounded-xl border border-border bg-field/60 p-3 text-sm">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="font-semibold">{{ taxpayer.name }}</p>
                <p class="text-xs text-muted-foreground tabular-nums">
                    RUC {{ taxpayer.ruc }}
                </p>
            </div>
            <span
                v-if="taxpayer.status"
                class="shrink-0 rounded-md px-2 py-0.5 text-[11px] font-medium"
                :class="
                    active
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
                        : 'bg-primary/10 text-primary'
                "
            >
                {{ taxpayer.status }}
            </span>
        </div>

        <dl v-if="rows.length" class="mt-3 space-y-1.5 text-xs">
            <div
                v-for="[label, value] in rows"
                :key="label"
                class="grid grid-cols-[minmax(0,9rem)_1fr] gap-2"
            >
                <dt class="text-muted-foreground">{{ label }}</dt>
                <dd class="font-medium break-words">{{ value }}</dd>
            </div>
        </dl>

        <details v-if="taxpayer.establishments.length" class="mt-3 text-xs">
            <summary class="cursor-pointer text-muted-foreground">
                {{ taxpayer.establishments.length }}
                {{
                    taxpayer.establishments.length === 1
                        ? 'establecimiento'
                        : 'establecimientos'
                }}
            </summary>
            <ul class="mt-2 space-y-2">
                <li
                    v-for="(place, i) in taxpayer.establishments"
                    :key="i"
                    class="rounded-lg bg-card p-2"
                >
                    <p class="font-medium">
                        {{ place.number }} · {{ place.name || 'Sin nombre' }}
                        <span v-if="place.main" class="text-muted-foreground">
                            (matriz)
                        </span>
                    </p>
                    <p class="text-muted-foreground">{{ place.address }}</p>
                    <p v-if="place.status" class="text-muted-foreground">
                        {{ place.status }}
                    </p>
                </li>
            </ul>
        </details>
    </div>
</template>
