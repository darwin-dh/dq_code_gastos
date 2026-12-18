<script setup lang="ts">
import {
    BadgeCheck,
    Building2,
    CircleAlert,
    FileSearch,
    Pencil,
    Search,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TaxpayerCard from '@/components/sri/TaxpayerCard.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import {
    accessKeyDate,
    accessKeyDigits,
    isValidAccessKey,
} from '@/lib/accessKey';
import { requestJson } from '@/lib/http';
import { dayShort, formatMoney } from '@/lib/money';
import { show as showExpense } from '@/routes/expenses';
import {
    document as documentRoute,
    taxpayer as taxpayerRoute,
} from '@/routes/sri';
import {
    forget as forgetRucRoute,
    save as saveRucRoute,
} from '@/routes/sri/ruc';
import type { SriInvoice, Taxpayer } from '@/types';

const props = defineProps<{
    ruc: string | null;
    taxpayer: Taxpayer | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    use: [invoice: SriInvoice];
}>();

const inputClass =
    'h-11 w-full rounded-lg border border-input bg-field px-3 text-sm tabular-nums outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30';

/* ---------- Mi RUC (se registra una sola vez) ---------- */

const savedRuc = ref(props.ruc);
const savedTaxpayer = ref(props.taxpayer);
const editingRuc = ref(!props.ruc);

const rucInput = ref('');
const rucPreview = ref<Taxpayer | null>(null);
const rucError = ref<string | null>(null);
const rucLoading = ref(false);
const rucSaving = ref(false);

const rucDigits = computed(() => rucInput.value.replace(/\D/g, ''));

watch(rucInput, () => {
    rucPreview.value = null;
    rucError.value = null;
});

async function lookupRuc(): Promise<void> {
    if (rucDigits.value.length !== 13) {
        rucError.value = 'El RUC tiene 13 dígitos.';

        return;
    }

    rucLoading.value = true;
    const result = await requestJson<{ taxpayer: Taxpayer }>(
        'GET',
        taxpayerRoute({ query: { ruc: rucDigits.value } }).url,
    );
    rucLoading.value = false;

    if (result.ok) {
        rucPreview.value = result.data.taxpayer;
    } else {
        rucError.value = result.message;
    }
}

async function saveRuc(): Promise<void> {
    rucSaving.value = true;
    const result = await requestJson<{ ruc: string; taxpayer: Taxpayer }>(
        'PUT',
        saveRucRoute().url,
        { ruc: rucDigits.value },
    );
    rucSaving.value = false;

    if (!result.ok) {
        rucError.value = result.message;

        return;
    }

    savedRuc.value = result.data.ruc;
    savedTaxpayer.value = result.data.taxpayer;
    editingRuc.value = false;
    rucInput.value = '';
}

async function changeRuc(): Promise<void> {
    if (
        !window.confirm(
            '¿Cambiar tu RUC? Tendrás que consultarlo y guardarlo de nuevo.',
        )
    ) {
        return;
    }

    const result = await requestJson('DELETE', forgetRucRoute().url);

    if (result.ok) {
        savedRuc.value = null;
        savedTaxpayer.value = null;
        editingRuc.value = true;
        invoice.value = null;
    }
}

/* ---------- Consulta por clave de acceso ---------- */

const keyInput = ref('');
const keyError = ref<string | null>(null);
const keyLoading = ref(false);
const invoice = ref<SriInvoice | null>(null);

const keyDigits = computed(() => accessKeyDigits(keyInput.value));
const keyComplete = computed(() => keyDigits.value.length === 49);
const keyValid = computed(() => isValidAccessKey(keyDigits.value));

watch(keyInput, () => {
    keyError.value = null;
});

async function lookupInvoice(): Promise<void> {
    if (!keyValid.value) {
        keyError.value = keyComplete.value
            ? 'El dígito verificador no cuadra: revisa que la clave esté bien copiada.'
            : `Faltan ${49 - keyDigits.value.length} dígitos.`;

        return;
    }

    keyLoading.value = true;
    invoice.value = null;
    const result = await requestJson<{ document: SriInvoice }>(
        'POST',
        documentRoute().url,
        { clave_acceso: keyDigits.value },
    );
    keyLoading.value = false;

    if (result.ok) {
        invoice.value = result.data.document;
    } else {
        keyError.value = result.message;
    }
}

/* ---------- Datos del emisor ---------- */

const issuer = ref<Taxpayer | null>(null);
const issuerLoading = ref(false);
const issuerError = ref<string | null>(null);

watch(invoice, () => {
    issuer.value = null;
    issuerError.value = null;
});

async function lookupIssuer(): Promise<void> {
    if (!invoice.value) {
        return;
    }

    issuerLoading.value = true;
    const result = await requestJson<{ taxpayer: Taxpayer }>(
        'GET',
        taxpayerRoute({ query: { ruc: invoice.value.issuer.ruc } }).url,
    );
    issuerLoading.value = false;

    if (result.ok) {
        issuer.value = result.data.taxpayer;
    } else {
        issuerError.value = result.message;
    }
}

function useInvoice(): void {
    if (invoice.value) {
        emit('use', invoice.value);
        open.value = false;
    }
}

function money(value: string): string {
    return `$${Number(value).toLocaleString('es-ES', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogScrollContent class="max-w-md gap-0 p-0">
            <div class="border-b border-border p-4">
                <DialogTitle class="flex items-center gap-2 text-base">
                    <FileSearch class="size-5" /> Consultar en el SRI
                </DialogTitle>
                <DialogDescription class="mt-1 text-xs">
                    Busca una factura electrónica por su clave de acceso de 49
                    dígitos.
                </DialogDescription>
            </div>

            <div class="space-y-5 p-4">
                <!-- Paso 1: tu RUC -->
                <section>
                    <h3 class="mb-2 text-xs font-semibold">Tu RUC</h3>

                    <div
                        v-if="savedRuc && !editingRuc"
                        class="flex items-center justify-between gap-3 rounded-xl border border-border bg-field/60 px-3 py-2"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium">
                                {{ savedTaxpayer?.name ?? 'RUC registrado' }}
                            </p>
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ savedRuc }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex shrink-0 items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                            @click="changeRuc"
                        >
                            <Pencil class="size-3" /> Cambiar
                        </button>
                    </div>

                    <form
                        v-else
                        class="space-y-3"
                        @submit.prevent="rucPreview ? saveRuc() : lookupRuc()"
                    >
                        <p class="text-xs text-muted-foreground">
                            Regístralo una sola vez. Sirve para comprobar que
                            las facturas están a tu nombre.
                        </p>
                        <div class="flex gap-2">
                            <input
                                v-model="rucInput"
                                inputmode="numeric"
                                autocomplete="off"
                                maxlength="16"
                                placeholder="1712345678001"
                                aria-label="RUC"
                                :class="inputClass"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                class="h-11 shrink-0 bg-card"
                                :disabled="rucLoading"
                                @click="lookupRuc"
                            >
                                <Spinner v-if="rucLoading" />
                                <Search v-else class="size-4" />
                                Consultar
                            </Button>
                        </div>
                        <InputError :message="rucError ?? undefined" />

                        <template v-if="rucPreview">
                            <TaxpayerCard :taxpayer="rucPreview" />
                            <Button
                                type="submit"
                                class="h-11 w-full rounded-xl"
                                :disabled="rucSaving"
                            >
                                <Spinner v-if="rucSaving" />
                                <BadgeCheck v-else class="size-4" />
                                Es mi RUC, guardarlo
                            </Button>
                        </template>
                    </form>
                </section>

                <!-- Paso 2: clave de acceso -->
                <section v-if="savedRuc && !editingRuc">
                    <form class="space-y-2" @submit.prevent="lookupInvoice">
                        <label
                            for="access-key"
                            class="flex items-center justify-between text-xs font-semibold"
                        >
                            Clave de acceso
                            <span
                                class="font-normal tabular-nums"
                                :class="
                                    keyValid
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ keyDigits.length }}/49
                            </span>
                        </label>
                        <textarea
                            id="access-key"
                            v-model="keyInput"
                            inputmode="numeric"
                            rows="2"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="Pega los 49 dígitos que aparecen en la factura"
                            class="w-full resize-none rounded-lg border border-input bg-field px-3 py-2 font-mono text-xs tracking-wide break-all outline-none placeholder:font-sans placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30"
                        />
                        <p
                            v-if="keyValid"
                            class="text-[11px] text-muted-foreground"
                        >
                            Emitida el {{ dayShort(accessKeyDate(keyDigits)) }}
                            {{ keyDigits.slice(4, 8) }} · RUC emisor
                            {{ keyDigits.slice(10, 23) }}
                        </p>
                        <InputError :message="keyError ?? undefined" />
                        <Button
                            type="submit"
                            class="h-11 w-full rounded-xl"
                            :disabled="keyLoading || keyDigits.length === 0"
                        >
                            <Spinner v-if="keyLoading" />
                            <Search v-else class="size-4" />
                            {{
                                keyLoading
                                    ? 'Consultando al SRI…'
                                    : 'Consultar factura'
                            }}
                        </Button>
                    </form>
                </section>

                <!-- Resultado -->
                <section
                    v-if="invoice"
                    class="space-y-3 rounded-xl border border-border p-3"
                    aria-live="polite"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold">
                                {{
                                    invoice.issuer.trade_name ??
                                    invoice.issuer.name
                                }}
                            </p>
                            <p
                                v-if="invoice.issuer.trade_name"
                                class="text-xs text-muted-foreground"
                            >
                                {{ invoice.issuer.name }}
                            </p>
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                RUC {{ invoice.issuer.ruc }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-md bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
                        >
                            <BadgeCheck class="size-3.5" /> Autorizada
                        </span>
                    </div>

                    <dl class="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <dt class="text-muted-foreground">Factura</dt>
                            <dd class="font-medium tabular-nums">
                                {{ invoice.document.number }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Fecha</dt>
                            <dd class="font-medium">
                                {{
                                    invoice.document.issue_date
                                        ? `${dayShort(invoice.document.issue_date)} ${invoice.document.issue_date.slice(0, 4)}`
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>

                    <div
                        class="flex items-start gap-2 rounded-lg px-2.5 py-2 text-xs"
                        :class="
                            invoice.buyer.matches_user
                                ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-900/30 dark:text-emerald-200'
                                : 'bg-amber-50 text-amber-900 dark:bg-amber-900/30 dark:text-amber-200'
                        "
                    >
                        <BadgeCheck
                            v-if="invoice.buyer.matches_user"
                            class="mt-0.5 size-3.5 shrink-0"
                        />
                        <TriangleAlert
                            v-else
                            class="mt-0.5 size-3.5 shrink-0"
                        />
                        <span>
                            {{
                                invoice.buyer.matches_user
                                    ? 'Emitida a tu nombre:'
                                    : 'Ojo: no está emitida a tu RUC. Comprador:'
                            }}
                            <strong>{{ invoice.buyer.name }}</strong>
                            ({{ invoice.buyer.identification }})
                        </span>
                    </div>

                    <ul
                        class="divide-y divide-border text-xs"
                        aria-label="Detalle de la factura"
                    >
                        <li
                            v-for="(item, i) in invoice.items"
                            :key="i"
                            class="flex items-start justify-between gap-3 py-1.5"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium break-words">{{
                                    item.description
                                }}</span>
                                <span class="text-muted-foreground">
                                    {{ item.quantity }} ×
                                    {{ money(item.unit_price) }}
                                    <template v-if="Number(item.discount) > 0">
                                        · desc. {{ money(item.discount) }}
                                    </template>
                                </span>
                            </span>
                            <span class="shrink-0 tabular-nums">
                                {{ money(item.subtotal) }}
                            </span>
                        </li>
                    </ul>

                    <dl
                        class="space-y-1 border-t border-border pt-2 text-xs tabular-nums"
                    >
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Subtotal</dt>
                            <dd>{{ money(invoice.totals.subtotal) }}</dd>
                        </div>
                        <div
                            v-if="Number(invoice.totals.discount) > 0"
                            class="flex justify-between"
                        >
                            <dt class="text-muted-foreground">Descuento</dt>
                            <dd>-{{ money(invoice.totals.discount) }}</dd>
                        </div>
                        <div
                            v-for="(tax, i) in invoice.totals.taxes"
                            :key="i"
                            class="flex justify-between"
                        >
                            <dt class="text-muted-foreground">
                                {{ tax.label }}
                                <span v-if="Number(tax.value) === 0">
                                    (base {{ money(tax.base) }})
                                </span>
                            </dt>
                            <dd>{{ money(tax.value) }}</dd>
                        </div>
                        <div
                            v-if="Number(invoice.totals.tip) > 0"
                            class="flex justify-between"
                        >
                            <dt class="text-muted-foreground">Propina</dt>
                            <dd>{{ money(invoice.totals.tip) }}</dd>
                        </div>
                        <div
                            class="flex justify-between pt-1 text-sm font-bold"
                        >
                            <dt>Total</dt>
                            <dd>{{ money(invoice.totals.total) }}</dd>
                        </div>
                    </dl>

                    <p
                        v-if="invoice.payments.length"
                        class="text-[11px] text-muted-foreground"
                    >
                        Pago:
                        {{
                            invoice.payments
                                .map((p) => `${p.label} (${money(p.amount)})`)
                                .join(', ')
                        }}
                    </p>

                    <div>
                        <button
                            v-if="!issuer"
                            type="button"
                            class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                            :disabled="issuerLoading"
                            @click="lookupIssuer"
                        >
                            <Spinner v-if="issuerLoading" class="size-3" />
                            <Building2 v-else class="size-3.5" />
                            Ver datos del emisor en el SRI
                        </button>
                        <TaxpayerCard v-else :taxpayer="issuer" />
                        <p
                            v-if="issuerError"
                            class="mt-1 inline-flex items-center gap-1 text-xs text-destructive"
                        >
                            <CircleAlert class="size-3" /> {{ issuerError }}
                        </p>
                    </div>

                    <div
                        v-if="invoice.linked_expense"
                        class="space-y-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-900/30 dark:text-amber-200"
                    >
                        <p class="flex items-start gap-1.5">
                            <TriangleAlert class="mt-0.5 size-3.5 shrink-0" />
                            Ya registraste esta factura en un gasto del
                            {{ dayShort(invoice.linked_expense.spent_on) }} por
                            {{ formatMoney(invoice.linked_expense.amount) }}.
                        </p>
                        <a
                            :href="showExpense(invoice.linked_expense.id).url"
                            class="font-semibold underline underline-offset-2"
                        >
                            Ver ese gasto
                        </a>
                    </div>
                    <template v-else>
                        <Button
                            type="button"
                            class="h-11 w-full rounded-xl"
                            @click="useInvoice"
                        >
                            Usar en el gasto
                        </Button>
                        <p
                            class="text-center text-[11px] text-muted-foreground"
                        >
                            Rellena monto, fecha, descripción y forma de pago, y
                            guarda la factura con el gasto. Tú revisas y
                            guardas.
                        </p>
                    </template>
                </section>
            </div>
        </DialogScrollContent>
    </Dialog>
</template>
