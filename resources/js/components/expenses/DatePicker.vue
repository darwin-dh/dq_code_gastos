<script setup lang="ts">
import { CalendarDays, ChevronLeft, ChevronRight } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    id?: string;
    invalid?: boolean;
}>();

/** Y-m-d */
const model = defineModel<string>({ required: true });

const MONTHS = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];
const WEEKDAYS = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

function toIso(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function fromIso(value: string): Date {
    const [y, m, d] = value.split('-').map(Number);

    return new Date(y, (m || 1) - 1, d || 1);
}

const today = toIso(new Date());
const yesterday = toIso(new Date(Date.now() - 86_400_000));

const open = ref(false);
const view = ref(fromIso(model.value || today));

watch(open, (isOpen) => {
    if (isOpen) {
        view.value = fromIso(model.value || today);
    }
});

const title = computed(
    () => `${MONTHS[view.value.getMonth()]} ${view.value.getFullYear()}`,
);

/** Monday-first grid of the visible month, padded with nulls. */
const cells = computed(() => {
    const year = view.value.getFullYear();
    const month = view.value.getMonth();
    const offset = (new Date(year, month, 1).getDay() + 6) % 7;
    const days = new Date(year, month + 1, 0).getDate();

    return [
        ...Array.from({ length: offset }, () => null),
        ...Array.from({ length: days }, (_, i) =>
            toIso(new Date(year, month, i + 1)),
        ),
    ];
});

function shiftView(delta: number): void {
    view.value = new Date(
        view.value.getFullYear(),
        view.value.getMonth() + delta,
        1,
    );
}

function pick(value: string): void {
    model.value = value;
    open.value = false;
}

const label = computed(() => {
    if (!model.value) {
        return 'Elegir fecha';
    }

    const date = fromIso(model.value);
    const base = `${date.getDate()} ${MONTHS[date.getMonth()].slice(0, 3)}`;

    return date.getFullYear() === new Date().getFullYear()
        ? base
        : `${base} ${date.getFullYear()}`;
});

const isCustom = computed(
    () => model.value !== today && model.value !== yesterday,
);

const chipClass =
    'h-11 rounded-xl border px-3 text-sm font-medium transition outline-none focus-visible:ring-2 focus-visible:ring-ring/40';
const chipOn = 'border-ink bg-ink text-ink-foreground';
const chipOff =
    'border-input bg-field text-muted-foreground hover:border-ink/30 hover:text-foreground';
</script>

<template>
    <div
        class="flex gap-2"
        role="group"
        aria-label="Fecha del gasto"
        :aria-invalid="props.invalid || undefined"
    >
        <button
            type="button"
            :class="[chipClass, model === today ? chipOn : chipOff]"
            :aria-pressed="model === today"
            @click="model = today"
        >
            Hoy
        </button>
        <button
            type="button"
            :class="[chipClass, model === yesterday ? chipOn : chipOff]"
            :aria-pressed="model === yesterday"
            @click="model = yesterday"
        >
            Ayer
        </button>

        <PopoverRoot v-model:open="open">
            <PopoverTrigger
                :id="props.id"
                :class="[
                    chipClass,
                    'flex flex-1 items-center justify-center gap-2',
                    isCustom ? chipOn : chipOff,
                ]"
                :aria-label="`Elegir otra fecha. Seleccionada: ${label}`"
            >
                <CalendarDays class="size-4" />
                <span class="tabular-nums">{{
                    isCustom ? label : 'Otra fecha'
                }}</span>
            </PopoverTrigger>
            <PopoverPortal>
                <PopoverContent
                    align="end"
                    :side-offset="6"
                    class="z-50 w-72 rounded-2xl border border-border bg-card p-3 shadow-xl"
                >
                    <div class="mb-2 flex items-center justify-between">
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-full hover:bg-muted"
                            aria-label="Mes anterior"
                            @click="shiftView(-1)"
                        >
                            <ChevronLeft class="size-4" />
                        </button>
                        <span class="text-sm font-semibold capitalize">
                            {{ title }}
                        </span>
                        <button
                            type="button"
                            class="grid size-8 place-items-center rounded-full hover:bg-muted"
                            aria-label="Mes siguiente"
                            @click="shiftView(1)"
                        >
                            <ChevronRight class="size-4" />
                        </button>
                    </div>

                    <div
                        class="grid grid-cols-7 text-center text-[11px] text-muted-foreground"
                        aria-hidden="true"
                    >
                        <span v-for="day in WEEKDAYS" :key="day" class="py-1">
                            {{ day }}
                        </span>
                    </div>
                    <div class="grid grid-cols-7 gap-0.5" role="grid">
                        <template v-for="(cell, i) in cells" :key="i">
                            <span v-if="cell === null" />
                            <button
                                v-else
                                type="button"
                                class="grid aspect-square place-items-center rounded-lg text-sm tabular-nums transition"
                                :class="
                                    cell === model
                                        ? 'bg-ink font-semibold text-ink-foreground'
                                        : cell === today
                                          ? 'font-semibold text-primary ring-1 ring-primary/40 hover:bg-muted'
                                          : 'hover:bg-muted'
                                "
                                :aria-pressed="cell === model"
                                :aria-label="cell"
                                @click="pick(cell)"
                            >
                                {{ Number(cell.slice(8)) }}
                            </button>
                        </template>
                    </div>

                    <button
                        type="button"
                        class="mt-2 w-full rounded-lg py-1.5 text-xs font-medium text-primary hover:bg-primary/10"
                        @click="pick(today)"
                    >
                        Ir a hoy
                    </button>
                </PopoverContent>
            </PopoverPortal>
        </PopoverRoot>
    </div>
</template>
