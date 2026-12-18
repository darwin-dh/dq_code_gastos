<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    FileCheck2,
    Paperclip,
    Pencil,
    Plus,
    Search,
    Trash2,
    TrendingDown,
    TrendingUp,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CategoryIcon from '@/components/expenses/CategoryIcon.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    dayShort,
    formatMoney,
    MONTH_INITIALS,
    monthIndex,
    monthLong,
    monthName,
    shiftMonth,
} from '@/lib/money';
import { create, destroy, edit, index, show } from '@/routes/expenses';
import type { CategoryTotal, Expense } from '@/types';

const props = defineProps<{
    month: string;
    summary: {
        total: number;
        count: number;
        previousTotal: number;
        isFirstMonth: boolean;
    };
    evolution: number[];
    categories: CategoryTotal[];
    expenses: Expense[];
}>();

const year = computed(() => props.month.slice(0, 4));
const currentIndex = computed(() => monthIndex(props.month));
const maxMonth = computed(() => Math.max(...props.evolution, 0));
const previousName = computed(() =>
    monthName(shiftMonth(props.month, -1)).slice(0, 3),
);

const comparison = computed(() => {
    const { total, previousTotal, isFirstMonth } = props.summary;

    if (isFirstMonth) {
        return { kind: 'first' as const };
    }

    if (previousTotal === 0) {
        return { kind: 'none' as const };
    }

    const change = Math.round(((total - previousTotal) / previousTotal) * 100);

    return { kind: change > 0 ? ('up' as const) : ('down' as const), change };
});

function barHeight(value: number): string {
    if (value === 0 || maxMonth.value === 0) {
        return '4px';
    }

    return `${Math.max(8, Math.round((value / maxMonth.value) * 100))}%`;
}

function percent(value: number): number {
    return props.summary.total === 0
        ? 0
        : Math.round((value / props.summary.total) * 100);
}

const search = ref('');

const filtered = computed(() => {
    const term = normalize(search.value.trim());

    if (!term) {
        return props.expenses;
    }

    return props.expenses.filter((expense) =>
        normalize(
            [
                expense.description,
                expense.category_label,
                expense.payment_method_label,
                formatMoney(expense.amount),
            ].join(' '),
        ).includes(term),
    );
});

function normalize(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

const pendingDelete = ref<Expense | null>(null);
const deleting = ref(false);

function confirmDelete(): void {
    if (!pendingDelete.value) {
        return;
    }

    deleting.value = true;
    router.delete(destroy(pendingDelete.value.id).url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = false;
            pendingDelete.value = null;
        },
    });
}
</script>

<template>
    <Head title="Resumen" />

    <!-- Total del mes + evolución anual -->
    <section class="rounded-2xl border border-border bg-card p-4 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs text-muted-foreground">
                    Gastado en {{ monthLong(month) }}
                </p>
                <p
                    class="mt-1 text-3xl font-bold tracking-tight tabular-nums"
                    data-test="month-total"
                >
                    {{ formatMoney(summary.total) }}
                </p>
            </div>

            <span
                v-if="comparison.kind === 'first'"
                class="inline-flex items-center gap-1 rounded-md bg-accent px-2 py-1 text-[11px] font-medium"
            >
                <CalendarCheck class="size-3.5" /> Primer mes
            </span>
            <span
                v-else-if="comparison.kind === 'none'"
                class="rounded-md bg-accent px-2 py-1 text-[11px] font-medium"
            >
                Sin gastos en {{ previousName }}
            </span>
            <span
                v-else
                class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-medium"
                :class="
                    comparison.kind === 'up'
                        ? 'bg-primary/10 text-primary'
                        : 'bg-accent text-foreground'
                "
            >
                <TrendingUp v-if="comparison.kind === 'up'" class="size-3.5" />
                <TrendingDown v-else class="size-3.5" />
                {{ comparison.change > 0 ? '+' : '' }}{{ comparison.change }}%
                vs {{ previousName }}
            </span>
        </div>

        <div class="mt-4 border-t border-border pt-3">
            <div
                class="flex items-center justify-between text-xs text-muted-foreground"
            >
                <span>Evolución {{ year }}</span>
                <span v-if="maxMonth > 0"
                    >Máx. {{ formatMoney(maxMonth) }}</span
                >
            </div>

            <div
                class="mt-3 grid h-24 grid-cols-12 items-end gap-1.5"
                role="list"
                :aria-label="`Gasto por mes en ${year}`"
            >
                <Link
                    v-for="(value, i) in evolution"
                    :key="i"
                    :href="
                        index({
                            query: {
                                mes: `${year}-${String(i + 1).padStart(2, '0')}`,
                            },
                        })
                    "
                    preserve-scroll
                    role="listitem"
                    class="group flex h-full flex-col justify-end"
                    :title="`${monthLong(`${year}-${String(i + 1).padStart(2, '0')}`)}: ${formatMoney(value)}`"
                >
                    <span
                        class="block w-full rounded-sm transition-[height]"
                        :class="
                            i === currentIndex
                                ? 'bg-ink'
                                : value > 0
                                  ? 'bg-chart-5 group-hover:bg-chart-3'
                                  : 'bg-accent'
                        "
                        :style="{ height: barHeight(value) }"
                    />
                </Link>
            </div>
            <div
                class="mt-1.5 grid grid-cols-12 gap-1.5 text-center text-[10px] text-muted-foreground"
                aria-hidden="true"
            >
                <span
                    v-for="(initial, i) in MONTH_INITIALS"
                    :key="i"
                    :class="{ 'font-bold text-foreground': i === currentIndex }"
                >
                    {{ initial }}
                </span>
            </div>
        </div>
    </section>

    <!-- Por categoría -->
    <section class="rounded-2xl border border-border bg-card p-4 shadow-xs">
        <h2 class="text-[15px] font-semibold">En qué se fue el dinero</h2>

        <p
            v-if="categories.length === 0"
            class="mt-3 text-sm text-muted-foreground"
        >
            Aún no hay gastos este mes.
        </p>

        <ul v-else class="mt-3 space-y-3">
            <li v-for="category in categories" :key="category.value">
                <div class="flex items-center gap-3">
                    <CategoryIcon :category="category.value" />
                    <span class="flex-1 truncate text-sm">
                        {{ category.label }}
                    </span>
                    <span class="text-sm font-semibold tabular-nums">
                        {{ formatMoney(category.total) }}
                    </span>
                    <span
                        class="w-9 text-right text-xs text-muted-foreground tabular-nums"
                    >
                        {{ percent(category.total) }}%
                    </span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-accent">
                    <div
                        class="h-full rounded-full bg-ink"
                        :style="{ width: `${percent(category.total)}%` }"
                    />
                </div>
            </li>
        </ul>
    </section>

    <!-- Lista de gastos -->
    <section class="rounded-2xl border border-border bg-card p-4 shadow-xs">
        <div class="flex items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-[15px] font-semibold">
                Gastos de {{ monthName(month) }}
                <span
                    class="grid min-w-5 place-items-center rounded-full bg-accent px-1.5 text-[11px] font-medium"
                >
                    {{ summary.count }}
                </span>
            </h2>
            <Button as-child size="sm" class="rounded-lg">
                <Link :href="create({ query: { mes: month } })">
                    <Plus class="size-4" /> Nuevo
                </Link>
            </Button>
        </div>

        <label class="relative mt-3 block">
            <span class="sr-only">Buscar gastos</span>
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                v-model="search"
                type="search"
                placeholder="Buscar…"
                class="h-10 w-full rounded-lg border border-input bg-field pr-3 pl-9 text-sm outline-none placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring/40"
            />
        </label>

        <p
            v-if="expenses.length === 0"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            No registraste gastos en {{ monthLong(month) }}.
        </p>
        <p
            v-else-if="filtered.length === 0"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            Ningún gasto coincide con «{{ search }}».
        </p>

        <ul v-else class="mt-2 divide-y divide-border">
            <li
                v-for="expense in filtered"
                :key="expense.id"
                class="flex items-center gap-2 py-3"
                data-test="expense-row"
            >
                <Link
                    :href="show(expense.id)"
                    class="-my-1 min-w-0 flex-1 rounded-md py-1 hover:bg-muted/60"
                    :aria-label="`Ver detalle de ${expense.description || expense.category_label}`"
                >
                    <p
                        class="flex items-center gap-1 truncate text-sm font-semibold"
                    >
                        <span class="truncate">{{
                            expense.description || expense.category_label
                        }}</span>
                        <FileCheck2
                            v-if="expense.has_invoice"
                            class="size-3.5 shrink-0 text-emerald-700 dark:text-emerald-400"
                            aria-label="Con factura del SRI"
                        />
                    </p>
                    <p
                        class="flex items-center gap-1 truncate text-xs text-muted-foreground"
                    >
                        {{ dayShort(expense.spent_on) }} ·
                        {{ expense.category_label }} ·
                        {{ expense.payment_method_label }}
                        <span
                            v-if="expense.receipts_count > 0"
                            class="inline-flex items-center gap-0.5"
                            :title="`${expense.receipts_count} captura(s)`"
                        >
                            · <Paperclip class="size-3" />{{
                                expense.receipts_count
                            }}
                        </span>
                    </p>
                </Link>
                <span class="text-sm font-semibold tabular-nums">
                    {{ formatMoney(expense.amount) }}
                </span>
                <Link
                    :href="edit(expense.id)"
                    class="grid size-8 place-items-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    :aria-label="`Editar ${expense.description || expense.category_label}`"
                >
                    <Pencil class="size-4" />
                </Link>
                <button
                    type="button"
                    class="grid size-8 place-items-center rounded-md text-primary transition hover:bg-primary/10"
                    :aria-label="`Eliminar ${expense.description || expense.category_label}`"
                    @click="pendingDelete = expense"
                >
                    <Trash2 class="size-4" />
                </button>
            </li>
        </ul>
    </section>

    <Dialog
        :open="pendingDelete !== null"
        @update:open="(open) => !open && (pendingDelete = null)"
    >
        <DialogContent class="max-w-sm">
            <DialogTitle>¿Eliminar este gasto?</DialogTitle>
            <DialogDescription v-if="pendingDelete">
                {{ pendingDelete.description || pendingDelete.category_label }}
                por {{ formatMoney(pendingDelete.amount) }} del
                {{ dayShort(pendingDelete.spent_on) }}. También se borrarán sus
                facturas. No se puede deshacer.
            </DialogDescription>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">Cancelar</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    :disabled="deleting"
                    @click="confirmDelete"
                >
                    Eliminar
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
