<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChartColumn, CirclePlus, LogOut, Settings } from '@lucide/vue';
import { computed } from 'vue';
import AppMark from '@/components/expenses/AppMark.vue';
import MonthPicker from '@/components/expenses/MonthPicker.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { logout } from '@/routes';
import { create, index } from '@/routes/expenses';
import { edit as editProfile } from '@/routes/profile';

const page = usePage<{ month?: string; expense?: unknown }>();

const month = computed(() => page.props.month);
const user = computed(() => page.props.auth.user);
const isSummary = computed(() => page.component === 'expenses/Index');
const isForm = computed(() => page.component === 'expenses/Form');
const isEditing = computed(() => isForm.value && Boolean(page.props.expense));
const showMonthPicker = computed(
    () => Boolean(month.value) && !isEditing.value,
);

const navQuery = computed(() =>
    month.value ? { query: { mes: month.value } } : undefined,
);
</script>

<template>
    <div class="min-h-dvh bg-background">
        <div
            class="mx-auto flex min-h-dvh w-full max-w-md flex-col bg-background sm:my-6 sm:min-h-[calc(100dvh-3rem)] sm:rounded-3xl sm:border sm:border-border sm:shadow-xl"
        >
            <header
                class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-border bg-card/95 px-4 py-3 backdrop-blur sm:rounded-t-3xl"
            >
                <DropdownMenu>
                    <DropdownMenuTrigger
                        class="flex items-center gap-2.5 rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        aria-label="Menú de la cuenta"
                    >
                        <AppMark />
                        <span class="text-[15px] font-semibold"
                            >Mis gastos</span
                        >
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" class="w-56">
                        <DropdownMenuLabel class="font-normal">
                            <span class="block truncate text-sm font-medium">
                                {{ user.name }}
                            </span>
                            <span
                                class="block truncate text-xs text-muted-foreground"
                            >
                                {{ user.email }}
                            </span>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem :as-child="true">
                            <Link :href="editProfile()" class="w-full">
                                <Settings class="mr-2 size-4" />
                                Ajustes
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem :as-child="true">
                            <Link
                                :href="logout()"
                                as="button"
                                class="w-full"
                                @click="router.flushAll()"
                            >
                                <LogOut class="mr-2 size-4" />
                                Cerrar sesión
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <MonthPicker v-if="showMonthPicker && month" :month="month" />
            </header>

            <main class="flex-1 space-y-3 px-3 py-3">
                <slot />
            </main>

            <nav
                class="sticky bottom-0 z-20 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] sm:rounded-b-3xl"
                aria-label="Navegación principal"
            >
                <div class="grid grid-cols-2">
                    <Link
                        :href="index(navQuery)"
                        class="flex flex-col items-center gap-1 py-3 text-xs transition"
                        :class="
                            isSummary
                                ? 'font-semibold text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-current="isSummary ? 'page' : undefined"
                    >
                        <ChartColumn class="size-5" />
                        Resumen
                    </Link>
                    <Link
                        :href="create(navQuery)"
                        class="flex flex-col items-center gap-1 py-3 text-xs transition"
                        :class="
                            isForm && !isEditing
                                ? 'font-semibold text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-current="
                            isForm && !isEditing ? 'page' : undefined
                        "
                    >
                        <CirclePlus class="size-5" />
                        Nuevo gasto
                    </Link>
                </div>
            </nav>
        </div>
    </div>
</template>
