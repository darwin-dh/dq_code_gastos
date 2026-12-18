<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BadgeCheck,
    Building2,
    FileCode2,
    FileText,
    Pencil,
    Trash2,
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
import { dayShort, formatMoney } from '@/lib/money';
import { destroy, edit, index } from '@/routes/expenses';
import type { Expense, Receipt } from '@/types';

type StoredInvoice = {
    id: number;
    access_key: string;
    number: string;
    issue_date: string | null;
    authorization_number: string;
    authorized_at: string | null;
    environment: string | null;
    issuer: { ruc: string; name: string };
    partner: {
        name: string;
        trade_name: string | null;
        identification: string;
        address: string | null;
        is_supplier: boolean;
        is_customer: boolean;
    } | null;
    buyer: { identification: string | null; name: string | null };
    items: {
        code: string | null;
        description: string;
        quantity: string;
        unit_price: string;
        discount: number;
        subtotal: number;
    }[];
    totals: {
        subtotal: number;
        discount: number;
        tax: number;
        tip: number;
        total: number;
    };
    ride_url: string;
    xml_url: string;
};

const props = defineProps<{
    expense: Expense & { receipts: Receipt[] };
    document: StoredInvoice | null;
}>();

const title = computed(
    () => props.expense.description || props.expense.category_label,
);
const month = computed(() => props.expense.spent_on.slice(0, 7));
const year = computed(() => props.expense.spent_on.slice(0, 4));

function unitPrice(value: string): string {
    const number = Number(value);

    return `$${number.toLocaleString('es-ES', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 6,
    })}`;
}

const confirming = ref(false);
const deleting = ref(false);

function remove(): void {
    deleting.value = true;
    router.delete(destroy(props.expense.id).url, {
        onFinish: () => (deleting.value = false),
    });
}
</script>

<template>
    <Head :title="title" />

    <Link
        :href="index({ query: { mes: month } })"
        class="inline-flex items-center gap-1 px-1 text-xs text-muted-foreground hover:text-foreground"
    >
        <ArrowLeft class="size-3.5" /> Resumen
    </Link>

    <!-- El gasto -->
    <section class="rounded-2xl border border-border bg-card p-4 shadow-xs">
        <div class="flex items-start gap-3">
            <CategoryIcon :category="expense.category" />
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-[15px] font-semibold">{{ title }}</h1>
                <p class="text-xs text-muted-foreground">
                    {{ dayShort(expense.spent_on) }} {{ year }} ·
                    {{ expense.category_label }} ·
                    {{ expense.payment_method_label }}
                </p>
            </div>
        </div>
        <p
            class="mt-3 text-3xl font-bold tracking-tight tabular-nums"
            data-test="expense-amount"
        >
            {{ formatMoney(expense.amount) }}
        </p>

        <ul
            v-if="expense.receipts.length"
            class="mt-3 grid grid-cols-4 gap-2"
            aria-label="Capturas"
        >
            <li v-for="receipt in expense.receipts" :key="receipt.id">
                <a
                    :href="receipt.url"
                    target="_blank"
                    rel="noopener"
                    class="block aspect-square overflow-hidden rounded-lg border border-border"
                >
                    <img
                        :src="receipt.url"
                        :alt="receipt.name ?? 'Captura'"
                        class="size-full object-cover"
                        loading="lazy"
                    />
                </a>
            </li>
        </ul>

        <div class="mt-4 grid grid-cols-2 gap-2">
            <Button as-child variant="outline" class="h-10 rounded-xl bg-card">
                <Link :href="edit(expense.id)">
                    <Pencil class="size-4" /> Editar
                </Link>
            </Button>
            <Button
                variant="outline"
                class="h-10 rounded-xl bg-card text-primary hover:text-primary"
                @click="confirming = true"
            >
                <Trash2 class="size-4" /> Eliminar
            </Button>
        </div>
    </section>

    <!-- Factura electrónica -->
    <section
        v-if="document"
        class="rounded-2xl border border-border bg-card p-4 shadow-xs"
        data-test="invoice"
    >
        <div class="flex items-start justify-between gap-2">
            <h2 class="text-[15px] font-semibold">Factura electrónica</h2>
            <span
                class="inline-flex shrink-0 items-center gap-1 rounded-md bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
            >
                <BadgeCheck class="size-3.5" /> Autorizada SRI
            </span>
        </div>

        <div
            v-if="document.partner"
            class="mt-3 flex items-start gap-3 rounded-xl bg-field/70 p-3"
        >
            <span
                class="grid size-8 shrink-0 place-items-center rounded-lg bg-accent text-ink"
            >
                <Building2 class="size-4" />
            </span>
            <div class="min-w-0 text-xs">
                <p class="text-[11px] text-muted-foreground uppercase">
                    {{ document.partner.is_customer ? 'Cliente' : 'Proveedor' }}
                </p>
                <p class="text-sm font-semibold">
                    {{ document.partner.trade_name ?? document.partner.name }}
                </p>
                <p v-if="document.partner.trade_name">
                    {{ document.partner.name }}
                </p>
                <p class="text-muted-foreground tabular-nums">
                    RUC {{ document.partner.identification }}
                </p>
                <p
                    v-if="document.partner.address"
                    class="text-muted-foreground"
                >
                    {{ document.partner.address }}
                </p>
            </div>
        </div>

        <dl class="mt-3 grid grid-cols-2 gap-3 text-xs">
            <div>
                <dt class="text-muted-foreground">Número</dt>
                <dd class="font-medium tabular-nums">{{ document.number }}</dd>
            </div>
            <div>
                <dt class="text-muted-foreground">Emisión</dt>
                <dd class="font-medium">
                    {{
                        document.issue_date
                            ? `${dayShort(document.issue_date)} ${document.issue_date.slice(0, 4)}`
                            : '—'
                    }}
                </dd>
            </div>
            <div class="col-span-2">
                <dt class="text-muted-foreground">Clave de acceso</dt>
                <dd class="font-mono text-[11px] break-all">
                    {{ document.access_key }}
                </dd>
            </div>
            <div v-if="document.buyer.name" class="col-span-2">
                <dt class="text-muted-foreground">Comprador</dt>
                <dd class="font-medium">
                    {{ document.buyer.name }}
                    <span class="text-muted-foreground">
                        ({{ document.buyer.identification }})
                    </span>
                </dd>
            </div>
        </dl>

        <h3 class="mt-4 text-xs font-semibold">Detalle</h3>
        <ul class="mt-1 divide-y divide-border text-xs">
            <li
                v-for="(item, i) in document.items"
                :key="i"
                class="flex items-start justify-between gap-3 py-2"
            >
                <span class="min-w-0">
                    <span class="block font-medium break-words">
                        {{ item.description }}
                    </span>
                    <span class="text-muted-foreground">
                        {{ item.quantity }} × {{ unitPrice(item.unit_price) }}
                        <template v-if="item.discount > 0">
                            · desc. {{ formatMoney(item.discount) }}
                        </template>
                        <template v-if="item.code"> · {{ item.code }}</template>
                    </span>
                </span>
                <span class="shrink-0 tabular-nums">
                    {{ formatMoney(item.subtotal) }}
                </span>
            </li>
        </ul>

        <dl
            class="mt-1 space-y-1 border-t border-border pt-2 text-xs tabular-nums"
        >
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Subtotal</dt>
                <dd>{{ formatMoney(document.totals.subtotal) }}</dd>
            </div>
            <div
                v-if="document.totals.discount > 0"
                class="flex justify-between"
            >
                <dt class="text-muted-foreground">Descuento</dt>
                <dd>-{{ formatMoney(document.totals.discount) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-muted-foreground">Impuestos</dt>
                <dd>{{ formatMoney(document.totals.tax) }}</dd>
            </div>
            <div v-if="document.totals.tip > 0" class="flex justify-between">
                <dt class="text-muted-foreground">Propina</dt>
                <dd>{{ formatMoney(document.totals.tip) }}</dd>
            </div>
            <div class="flex justify-between pt-1 text-sm font-bold">
                <dt>Total</dt>
                <dd>{{ formatMoney(document.totals.total) }}</dd>
            </div>
        </dl>

        <div class="mt-4 grid grid-cols-2 gap-2">
            <Button as-child class="h-11 rounded-xl">
                <a :href="document.ride_url" target="_blank" rel="noopener">
                    <FileText class="size-4" /> Ver RIDE
                </a>
            </Button>
            <Button as-child variant="outline" class="h-11 rounded-xl bg-card">
                <a :href="document.xml_url">
                    <FileCode2 class="size-4" /> Descargar XML
                </a>
            </Button>
        </div>
    </section>

    <Dialog v-model:open="confirming">
        <DialogContent class="max-w-sm">
            <DialogTitle>¿Eliminar este gasto?</DialogTitle>
            <DialogDescription>
                {{ title }} por {{ formatMoney(expense.amount) }}. Se borran
                también sus capturas.
                <template v-if="document">
                    La factura del SRI se conserva guardada.
                </template>
                No se puede deshacer.
            </DialogDescription>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">Cancelar</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    :disabled="deleting"
                    @click="remove"
                >
                    Eliminar
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
