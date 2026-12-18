<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CircleCheck,
    CirclePlus,
    Copy,
    FileImage,
    FileSearch,
    ImagePlus,
    ReceiptText,
    Repeat2,
    Save,
    Upload,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import DatePicker from '@/components/expenses/DatePicker.vue';
import PaymentMethodPicker from '@/components/expenses/PaymentMethodPicker.vue';
import InputError from '@/components/InputError.vue';
import SriDialog from '@/components/sri/SriDialog.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, monthLong } from '@/lib/money';
import { index, store, update } from '@/routes/expenses';
import {
    exportMethod as exportCsv,
    importMethod as importCsv,
} from '@/routes/expenses/csv';
import { destroy as destroyReceipt } from '@/routes/expenses/receipts';
import type { EditableExpense, Option, SriInvoice, Taxpayer } from '@/types';

const props = defineProps<{
    month: string;
    summary: { total: number; count: number };
    categories: Option[];
    paymentMethods: Option[];
    maxReceipts: number;
    expense: EditableExpense | null;
    defaultDate: string;
    sri: { ruc: string | null; taxpayer: Taxpayer | null };
}>();

const isEditing = computed(() => props.expense !== null);

const form = useForm({
    amount: props.expense?.amount ?? '',
    spent_on: props.expense?.spent_on ?? props.defaultDate,
    payment_method: props.expense?.payment_method ?? 'efectivo',
    category: props.expense?.category ?? 'comida',
    description: props.expense?.description ?? '',
    receipts: [] as File[],
    electronic_document_id: null as number | null,
});

const saved = ref(false);
let savedTimer: ReturnType<typeof setTimeout> | undefined;

/* ---------- Capturas de facturas ---------- */

const fileInput = ref<HTMLInputElement | null>(null);
const previews = ref<{ file: File; url: string }[]>([]);
const existingReceipts = computed(() => props.expense?.receipts ?? []);
const remainingSlots = computed(
    () =>
        props.maxReceipts -
        existingReceipts.value.length -
        previews.value.length,
);

function pickFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';

    const accepted = files.slice(0, Math.max(0, remainingSlots.value));

    if (accepted.length < files.length) {
        toast.error(`Máximo ${props.maxReceipts} imágenes por gasto.`);
    }

    for (const file of accepted) {
        previews.value.push({ file, url: URL.createObjectURL(file) });
    }

    form.receipts = previews.value.map((preview) => preview.file);
}

function removePreview(position: number): void {
    URL.revokeObjectURL(previews.value[position].url);
    previews.value.splice(position, 1);
    form.receipts = previews.value.map((preview) => preview.file);
}

function clearPreviews(): void {
    previews.value.forEach((preview) => URL.revokeObjectURL(preview.url));
    previews.value = [];
}

onBeforeUnmount(clearPreviews);

function deleteExisting(receiptId: number): void {
    if (!props.expense || !window.confirm('¿Eliminar esta imagen?')) {
        return;
    }

    router.delete(destroyReceipt([props.expense.id, receiptId]).url, {
        preserveScroll: true,
        preserveState: true,
    });
}

const receiptsError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return (
        errors.receipts ??
        Object.entries(errors).find(([key]) => key.startsWith('receipts.'))?.[1]
    );
});

/* ---------- Guardar ---------- */

function submit(): void {
    if (props.expense) {
        form.transform((data) => ({ ...data, _method: 'put' })).post(
            update(props.expense.id).url,
            { forceFormData: true, preserveScroll: true },
        );

        return;
    }

    form.transform((data) => data).post(store().url, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            // Keep date, payment and category: handy when entering several at once.
            form.reset(
                'amount',
                'description',
                'receipts',
                'electronic_document_id',
            );
            linkedInvoice.value = null;
            clearPreviews();
            saved.value = true;
            clearTimeout(savedTimer);
            savedTimer = setTimeout(() => (saved.value = false), 4000);
        },
    });
}

/* ---------- SRI ---------- */

const sriOpen = ref(false);

const linkedInvoice = ref<{
    id: number;
    number: string;
    issuer: string;
} | null>(null);

function useSriInvoice(invoice: SriInvoice): void {
    const suggested = invoice.suggested;
    form.amount = suggested.amount;
    form.electronic_document_id = invoice.id;
    linkedInvoice.value = {
        id: invoice.id,
        number: invoice.document.number,
        issuer: invoice.issuer.trade_name ?? invoice.issuer.name,
    };
    form.description = suggested.description;

    if (suggested.spent_on) {
        form.spent_on = suggested.spent_on;
    }

    if (suggested.payment_method) {
        form.payment_method = suggested.payment_method;
    }

    toast.success(
        'Datos de la factura cargados. Revisa la categoría y guarda.',
    );
    document.getElementById('amount')?.scrollIntoView({ block: 'center' });
}

/* ---------- CSV ---------- */

const csvInput = ref<HTMLInputElement | null>(null);
const importing = ref(false);
const csvError = ref<string | null>(null);

function importFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    csvError.value = null;
    importing.value = true;

    router.post(
        importCsv().url,
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                csvError.value =
                    errors.file ?? 'No se pudo importar el archivo.';
            },
            onFinish: () => (importing.value = false),
        },
    );
}

const copying = ref(false);

async function copyCsv(): Promise<void> {
    copying.value = true;

    try {
        const response = await fetch(
            exportCsv({ query: { mes: props.month } }).url,
            { headers: { Accept: 'text/csv' }, credentials: 'same-origin' },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        await navigator.clipboard.writeText(await response.text());
        toast.success(`CSV de ${monthLong(props.month)} copiado.`);
    } catch {
        toast.error('No se pudo copiar el CSV.');
    } finally {
        copying.value = false;
    }
}

const fieldClass =
    'h-11 w-full rounded-lg border border-input bg-field px-3 text-sm outline-none transition placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 aria-invalid:border-destructive';
</script>

<template>
    <Head :title="isEditing ? 'Editar gasto' : 'Nuevo gasto'" />

    <!-- Resumen del mes -->
    <section
        class="flex items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4 shadow-xs"
    >
        <div>
            <p class="text-xs text-muted-foreground">
                Gastado en {{ monthLong(month) }}
            </p>
            <p class="mt-0.5 text-lg font-bold tabular-nums">
                {{ formatMoney(summary.total) }}
            </p>
        </div>
        <span
            class="inline-flex items-center gap-1 rounded-md bg-accent px-2 py-1 text-[11px] font-medium"
        >
            <Repeat2 class="size-3.5" />
            {{ summary.count }}
            {{ summary.count === 1 ? 'movimiento' : 'movimientos' }}
        </span>
    </section>

    <!-- Formulario -->
    <section class="rounded-2xl border border-border bg-card p-4 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h1 class="text-[15px] font-semibold">
                    {{ isEditing ? 'Editar gasto' : 'Nuevo gasto' }}
                </h1>
                <p class="text-xs text-primary">
                    {{
                        isEditing
                            ? 'Corrige los datos y guarda los cambios'
                            : 'Registra un movimiento o sube facturas'
                    }}
                </p>
            </div>
            <Transition
                enter-from-class="opacity-0 scale-95"
                leave-to-class="opacity-0"
                enter-active-class="transition duration-200"
                leave-active-class="transition duration-300"
            >
                <span
                    v-if="saved"
                    class="inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-field px-2 py-1 text-[11px] font-medium"
                    role="status"
                >
                    <CircleCheck class="size-3.5" /> Gasto guardado
                </span>
            </Transition>
            <Link
                v-if="isEditing"
                :href="index({ query: { mes: month } })"
                class="inline-flex shrink-0 items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-3.5" /> Volver
            </Link>
        </div>

        <form class="mt-4 space-y-4" novalidate @submit.prevent="submit">
            <div class="space-y-1.5">
                <label for="amount" class="text-xs font-medium">
                    Monto ($)
                </label>
                <div class="relative">
                    <span
                        class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-lg font-semibold text-muted-foreground"
                        >$</span
                    >
                    <input
                        id="amount"
                        v-model="form.amount"
                        v-focus="!isEditing"
                        type="text"
                        inputmode="decimal"
                        autocomplete="off"
                        placeholder="0.00"
                        :class="fieldClass"
                        class="h-14 pl-8 text-xl font-semibold tabular-nums"
                        :aria-invalid="Boolean(form.errors.amount)"
                        required
                    />
                </div>
                <InputError :message="form.errors.amount" />
            </div>

            <div class="space-y-1.5">
                <span id="spent_on-label" class="text-xs font-medium">
                    Fecha
                </span>
                <DatePicker
                    id="spent_on"
                    v-model="form.spent_on"
                    :invalid="Boolean(form.errors.spent_on)"
                />
                <InputError :message="form.errors.spent_on" />
            </div>

            <div class="space-y-1.5">
                <span class="text-xs font-medium">Forma de pago</span>
                <PaymentMethodPicker
                    v-model="form.payment_method"
                    :options="paymentMethods"
                    :invalid="Boolean(form.errors.payment_method)"
                />
                <InputError :message="form.errors.payment_method" />
            </div>

            <div class="space-y-1.5">
                <label for="category" class="text-xs font-medium">
                    Categoría
                </label>
                <select
                    id="category"
                    v-model="form.category"
                    :class="fieldClass"
                    :aria-invalid="Boolean(form.errors.category)"
                >
                    <option
                        v-for="option in categories"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
                <InputError :message="form.errors.category" />
            </div>

            <div class="space-y-1.5">
                <label for="description" class="text-xs font-medium">
                    Descripción
                </label>
                <input
                    id="description"
                    v-model="form.description"
                    type="text"
                    maxlength="255"
                    placeholder="Ej. almuerzo, gasolina, Netflix"
                    :class="fieldClass"
                    :aria-invalid="Boolean(form.errors.description)"
                />
                <InputError :message="form.errors.description" />
            </div>

            <div
                v-if="linkedInvoice"
                class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900 dark:border-emerald-900 dark:bg-emerald-900/30 dark:text-emerald-200"
                data-test="linked-invoice"
            >
                <FileSearch class="size-4 shrink-0" />
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">
                        Factura del SRI vinculada
                    </span>
                    <span class="block truncate">
                        {{ linkedInvoice.issuer }} ·
                        {{ linkedInvoice.number }}
                    </span>
                </span>
                <button
                    type="button"
                    class="grid size-7 shrink-0 place-items-center rounded-full hover:bg-emerald-100 dark:hover:bg-emerald-900"
                    aria-label="Quitar la factura vinculada"
                    @click="
                        linkedInvoice = null;
                        form.electronic_document_id = null;
                    "
                >
                    <X class="size-3.5" />
                </button>
            </div>
            <InputError :message="form.errors.electronic_document_id" />

            <!-- Capturas de facturas (se adjuntan a este gasto) -->
            <div
                class="rounded-xl border-2 border-dashed border-input bg-field/60 p-4 text-center"
            >
                <span
                    class="mx-auto grid size-10 place-items-center rounded-lg bg-accent text-ink"
                >
                    <ReceiptText class="size-5" />
                </span>
                <p class="mt-2 text-sm font-semibold">
                    Sube capturas de facturas
                </p>
                <p class="text-xs text-muted-foreground">
                    Elige una o varias imágenes desde tu galería. Se guardan
                    junto a este gasto.
                </p>

                <ul
                    v-if="existingReceipts.length || previews.length"
                    class="mt-3 grid grid-cols-4 gap-2"
                >
                    <li
                        v-for="receipt in existingReceipts"
                        :key="`saved-${receipt.id}`"
                        class="relative"
                    >
                        <a
                            :href="receipt.url"
                            target="_blank"
                            rel="noopener"
                            class="block aspect-square overflow-hidden rounded-lg border border-border bg-card"
                            :title="receipt.name ?? 'Factura'"
                        >
                            <img
                                :src="receipt.url"
                                :alt="receipt.name ?? 'Factura'"
                                class="size-full object-cover"
                                loading="lazy"
                            />
                        </a>
                        <button
                            type="button"
                            class="absolute -top-1.5 -right-1.5 grid size-5 place-items-center rounded-full bg-ink text-ink-foreground"
                            aria-label="Eliminar imagen guardada"
                            @click="deleteExisting(receipt.id)"
                        >
                            <X class="size-3" />
                        </button>
                    </li>
                    <li
                        v-for="(preview, i) in previews"
                        :key="preview.url"
                        class="relative"
                    >
                        <img
                            :src="preview.url"
                            :alt="preview.file.name"
                            class="aspect-square w-full rounded-lg border border-border object-cover"
                        />
                        <button
                            type="button"
                            class="absolute -top-1.5 -right-1.5 grid size-5 place-items-center rounded-full bg-ink text-ink-foreground"
                            :aria-label="`Quitar ${preview.file.name}`"
                            @click="removePreview(i)"
                        >
                            <X class="size-3" />
                        </button>
                    </li>
                </ul>

                <input
                    ref="fileInput"
                    type="file"
                    accept="image/*"
                    multiple
                    class="hidden"
                    @change="pickFiles"
                />
                <Button
                    type="button"
                    class="mt-3 bg-ink text-ink-foreground hover:bg-ink/90"
                    :disabled="remainingSlots <= 0"
                    @click="fileInput?.click()"
                >
                    <component
                        :is="previews.length ? ImagePlus : FileImage"
                        class="size-4"
                    />
                    {{ previews.length ? 'Añadir más' : 'Elegir capturas' }}
                </Button>
                <InputError class="mt-2" :message="receiptsError" />
            </div>

            <Button
                type="submit"
                size="lg"
                class="h-12 w-full rounded-xl text-[15px]"
                :disabled="form.processing"
                data-test="save-expense"
            >
                <Spinner v-if="form.processing" />
                <Save v-else-if="isEditing" class="size-4" />
                <CirclePlus v-else class="size-4" />
                {{ isEditing ? 'Guardar cambios' : 'Guardar gasto' }}
            </Button>
            <p
                v-if="form.progress"
                class="text-center text-xs text-muted-foreground"
            >
                Subiendo… {{ form.progress.percentage }}%
            </p>
        </form>
    </section>

    <!-- CSV -->
    <section v-if="!isEditing" class="space-y-2">
        <div class="grid grid-cols-3 gap-2">
            <input
                ref="csvInput"
                type="file"
                accept=".csv,text/csv"
                class="hidden"
                @change="importFile"
            />
            <Button
                type="button"
                variant="outline"
                class="h-11 rounded-xl bg-card px-2 text-xs sm:text-sm"
                :disabled="importing"
                @click="csvInput?.click()"
            >
                <Spinner v-if="importing" />
                <Upload v-else class="size-4" />
                Importar CSV
            </Button>
            <Button
                type="button"
                variant="outline"
                class="h-11 rounded-xl bg-card px-2 text-xs sm:text-sm"
                :disabled="copying"
                @click="copyCsv"
            >
                <Copy class="size-4" /> Copiar CSV
            </Button>
            <Button
                type="button"
                variant="outline"
                class="h-11 rounded-xl bg-card px-2 text-xs sm:text-sm"
                data-test="open-sri"
                @click="sriOpen = true"
            >
                <FileSearch class="size-4" /> Consultar SRI
            </Button>
        </div>
        <InputError :message="csvError ?? undefined" />
        <p class="px-1 text-[11px] text-muted-foreground">
            Formato CSV:
            <code>fecha,monto,categoria,pago,descripcion</code> (por ejemplo
            <code>2026-12-14,10.00,Comida,Transferencia,Picaña</code>). «Copiar
            CSV» copia los gastos de {{ monthLong(month) }}.
        </p>
    </section>

    <SriDialog
        v-if="!isEditing"
        v-model:open="sriOpen"
        :ruc="sri.ruc"
        :taxpayer="sri.taxpayer"
        @use="useSriInvoice"
    />
</template>
