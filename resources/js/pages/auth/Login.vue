<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Lock, LockKeyhole, ShieldCheck, UserPlus } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import AppMark from '@/components/expenses/AppMark.vue';
import PinPad from '@/components/expenses/PinPad.vue';
import InputError from '@/components/InputError.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store as loginStore } from '@/routes/login';
import { request } from '@/routes/password';
import { store as registerStore } from '@/routes/register';

const props = withDefaults(
    defineProps<{
        status?: string | null;
        canResetPassword: boolean;
        mode?: 'login' | 'register';
    }>(),
    { status: null, mode: 'login' },
);

const REMEMBERED_EMAIL = 'mis-gastos:email';

const tab = ref<'login' | 'register'>(props.mode);

/* ---------- Iniciar sesión ---------- */

const login = useForm({ email: '', password: '', remember: true });
const rememberedEmail = ref<string | null>(null);

onMounted(() => {
    rememberedEmail.value = window.localStorage.getItem(REMEMBERED_EMAIL);
    login.email = rememberedEmail.value ?? '';
});

function forgetEmail(): void {
    window.localStorage.removeItem(REMEMBERED_EMAIL);
    rememberedEmail.value = null;
    login.email = '';
}

function submitLogin(): void {
    if (login.processing || login.password.length !== 4 || !login.email) {
        return;
    }

    login.post(loginStore().url, {
        onSuccess: () =>
            window.localStorage.setItem(REMEMBERED_EMAIL, login.email),
        onFinish: () => login.reset('password'),
    });
}

/* ---------- Crear cuenta ---------- */

const register = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const registerStep = ref<'details' | 'pin' | 'confirm'>('details');
const registerPin = computed({
    get: () =>
        registerStep.value === 'confirm'
            ? register.password_confirmation
            : register.password,
    set: (value: string) => {
        if (registerStep.value === 'confirm') {
            register.password_confirmation = value;
        } else {
            register.password = value;
        }
    },
});
const mismatch = ref(false);

function onRegisterPinComplete(): void {
    if (registerStep.value === 'pin') {
        registerStep.value = 'confirm';

        return;
    }

    if (register.password !== register.password_confirmation) {
        mismatch.value = true;
        register.reset('password', 'password_confirmation');
        registerStep.value = 'pin';

        return;
    }

    mismatch.value = false;
    register.post(registerStore().url, {
        onSuccess: () =>
            window.localStorage.setItem(REMEMBERED_EMAIL, register.email),
        onError: (errors) => {
            register.reset('password', 'password_confirmation');
            registerStep.value =
                errors.name || errors.email ? 'details' : 'pin';
        },
    });
}

function continueToPin(): void {
    register.clearErrors();
    registerStep.value = 'pin';
}

const fieldClass =
    'h-11 w-full rounded-lg border border-input bg-field px-3 text-sm outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30';
</script>

<template>
    <Head :title="tab === 'login' ? 'Iniciar sesión' : 'Crear cuenta'" />

    <div
        class="flex min-h-dvh flex-col items-center justify-center bg-background px-4 py-8"
    >
        <div class="w-full max-w-sm">
            <div class="flex flex-col items-center text-center">
                <span
                    class="mb-4 inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground"
                >
                    <ShieldCheck class="size-3.5" /> Acceso privado
                </span>
                <AppMark variant="solid" />
                <h1 class="mt-3 text-xl font-semibold">Mis gastos</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Control personal de finanzas diarias
                </p>
            </div>

            <div
                class="mt-6 rounded-2xl border border-border bg-card p-4 shadow-sm"
            >
                <div
                    class="grid grid-cols-2 gap-1 rounded-lg bg-field p-1"
                    role="tablist"
                >
                    <button
                        v-for="option in [
                            { key: 'login', label: 'Iniciar sesión' },
                            { key: 'register', label: 'Crear cuenta' },
                        ] as const"
                        :key="option.key"
                        type="button"
                        role="tab"
                        :aria-selected="tab === option.key"
                        class="h-9 rounded-md text-sm transition"
                        :class="
                            tab === option.key
                                ? 'border border-border bg-card font-semibold shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="tab = option.key"
                    >
                        {{ option.label }}
                    </button>
                </div>

                <div
                    v-if="status"
                    class="mt-4 rounded-lg bg-accent px-3 py-2 text-center text-sm"
                >
                    {{ status }}
                </div>

                <!-- Iniciar sesión -->
                <form
                    v-if="tab === 'login'"
                    class="mt-5"
                    @submit.prevent="submitLogin"
                >
                    <div v-if="rememberedEmail" class="text-center text-xs">
                        <span class="text-muted-foreground"
                            >Entrando como
                        </span>
                        <span class="font-medium">{{ rememberedEmail }}</span>
                        ·
                        <button
                            type="button"
                            class="text-primary hover:underline"
                            @click="forgetEmail"
                        >
                            Cambiar
                        </button>
                    </div>
                    <div v-else class="space-y-1.5">
                        <label for="login-email" class="text-xs font-medium">
                            Correo
                        </label>
                        <input
                            id="login-email"
                            v-model="login.email"
                            type="email"
                            autocomplete="email"
                            placeholder="tucorreo@ejemplo.com"
                            :class="fieldClass"
                            required
                        />
                    </div>

                    <p class="mt-5 text-center text-[15px] font-semibold">
                        Ingresa tu PIN de 4 dígitos
                    </p>
                    <p class="mb-4 text-center text-xs text-muted-foreground">
                        Desbloquea tu resumen mensual
                    </p>

                    <PinPad
                        v-model="login.password"
                        :disabled="login.processing"
                        @complete="submitLogin"
                    />

                    <InputError
                        class="mt-3 text-center"
                        :message="login.errors.email ?? login.errors.password"
                    />

                    <Button
                        type="submit"
                        size="lg"
                        class="mt-4 h-12 w-full rounded-xl text-[15px]"
                        :disabled="
                            login.processing ||
                            login.password.length !== 4 ||
                            !login.email
                        "
                        data-test="login-button"
                    >
                        <Spinner v-if="login.processing" />
                        <LockKeyhole v-else class="size-4" />
                        Entrar
                    </Button>

                    <div class="mt-3 flex items-center justify-between text-xs">
                        <TextLink v-if="canResetPassword" :href="request()">
                            ¿Olvidaste tu PIN?
                        </TextLink>
                        <span v-else />
                        <button
                            type="button"
                            class="text-foreground underline underline-offset-4"
                            @click="tab = 'register'"
                        >
                            Regístrate aquí
                        </button>
                    </div>

                    <div class="mt-4">
                        <PasskeyVerify
                            label="Entrar con passkey"
                            loading-label="Verificando…"
                            :show-separator="false"
                        />
                    </div>
                </form>

                <!-- Crear cuenta -->
                <div v-else class="mt-5">
                    <form
                        v-if="registerStep === 'details'"
                        class="space-y-4"
                        @submit.prevent="continueToPin"
                    >
                        <div class="space-y-1.5">
                            <label for="name" class="text-xs font-medium">
                                Nombre
                            </label>
                            <input
                                id="name"
                                v-model="register.name"
                                type="text"
                                autocomplete="name"
                                placeholder="Tu nombre"
                                :class="fieldClass"
                                required
                            />
                            <InputError :message="register.errors.name" />
                        </div>
                        <div class="space-y-1.5">
                            <label
                                for="register-email"
                                class="text-xs font-medium"
                            >
                                Correo
                            </label>
                            <input
                                id="register-email"
                                v-model="register.email"
                                type="email"
                                autocomplete="email"
                                placeholder="tucorreo@ejemplo.com"
                                :class="fieldClass"
                                required
                            />
                            <InputError :message="register.errors.email" />
                            <p class="text-[11px] text-muted-foreground">
                                Lo usarás para entrar y para recuperar tu PIN.
                            </p>
                        </div>
                        <Button
                            type="submit"
                            size="lg"
                            class="h-12 w-full rounded-xl text-[15px]"
                            :disabled="!register.name || !register.email"
                        >
                            <UserPlus class="size-4" /> Continuar
                        </Button>
                    </form>

                    <div v-else>
                        <p class="text-center text-[15px] font-semibold">
                            {{
                                registerStep === 'pin'
                                    ? 'Crea un PIN de 4 dígitos'
                                    : 'Repite tu PIN'
                            }}
                        </p>
                        <p
                            class="mb-4 text-center text-xs text-muted-foreground"
                        >
                            {{
                                registerStep === 'pin'
                                    ? 'Evita fechas o números obvios como 1234'
                                    : 'Para confirmar que lo escribiste bien'
                            }}
                        </p>

                        <PinPad
                            v-model="registerPin"
                            :disabled="register.processing"
                            @complete="onRegisterPinComplete"
                        />

                        <InputError
                            class="mt-3 text-center"
                            :message="
                                mismatch
                                    ? 'Los PIN no coinciden. Vuelve a crearlo.'
                                    : register.errors.password
                            "
                        />

                        <div
                            class="mt-4 flex items-center justify-between text-xs"
                        >
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground"
                                @click="
                                    registerStep = 'details';
                                    register.reset(
                                        'password',
                                        'password_confirmation',
                                    );
                                "
                            >
                                ← Cambiar datos
                            </button>
                            <Spinner v-if="register.processing" />
                        </div>
                    </div>
                </div>
            </div>

            <p
                class="mt-4 flex items-center justify-center gap-1.5 text-[11px] text-muted-foreground"
            >
                <Lock class="size-3" /> Tus datos se almacenan protegidos con tu
                PIN
            </p>
        </div>
    </div>
</template>
