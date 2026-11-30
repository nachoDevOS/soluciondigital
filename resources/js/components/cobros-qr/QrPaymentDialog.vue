<script setup lang="ts">
// Modal que muestra el QR de un pago y consulta su estado cada 4 segundos
// hasta que se paga, vence o se anula. La consulta va a /admin/cobros-qr/{uuid}/status,
// que solo lee la base: el pago lo confirma el aviso (webhook) de Red Enlace.
import { CheckCircle2, Clock, Loader2, XCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { statusClasses } from '@/components/cobros-qr/status';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { QrPayment } from '@/types';

const props = defineProps<{ uuid: string | null }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const payment = ref<QrPayment | null>(null);
const qrImage = ref<string | null>(null);
const error = ref<string | null>(null);
const now = ref(Date.now());

let pollTimer: ReturnType<typeof setInterval> | undefined;
let clockTimer: ReturnType<typeof setInterval> | undefined;

const open = computed(() => props.uuid !== null);

const qrSrc = computed(() => {
    if (!qrImage.value) {
        return null;
    }

    return qrImage.value.startsWith('data:') ? qrImage.value : `data:image/png;base64,${qrImage.value}`;
});

const secondsLeft = computed(() => {
    if (!payment.value?.expires_at) {
        return null;
    }

    return Math.max(0, Math.floor((new Date(payment.value.expires_at).getTime() - now.value) / 1000));
});

const countdown = computed(() => {
    if (secondsLeft.value === null) {
        return '';
    }

    const m = Math.floor(secondsLeft.value / 60);
    const s = String(secondsLeft.value % 60).padStart(2, '0');

    return `${m}:${s}`;
});

async function load() {
    if (!props.uuid) {
        return;
    }

    try {
        const response = await fetch(`/admin/cobros-qr/${props.uuid}/status`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const data = (await response.json()) as QrPayment;
        const before = payment.value?.status;

        payment.value = data;
        error.value = null;

        if (data.qr_image) {
            qrImage.value = data.qr_image;
        }

        if (data.status !== 'pending') {
            stop();

            if (before === 'pending') {
                emit('changed');
            }
        }
    } catch {
        error.value = 'No se pudo consultar el estado. Reintentando…';
    }
}

function start() {
    stop();
    payment.value = null;
    qrImage.value = null;
    error.value = null;
    void load();
    pollTimer = setInterval(load, 4000);
    clockTimer = setInterval(() => (now.value = Date.now()), 1000);
}

function stop() {
    clearInterval(pollTimer);
    clearInterval(clockTimer);
}

watch(
    () => props.uuid,
    (uuid) => (uuid ? start() : stop()),
    { immediate: true },
);

onBeforeUnmount(stop);
</script>

<template>
    <Dialog :open="open" @update:open="(val) => !val && emit('close')">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>Cobro por QR</DialogTitle>
                <DialogDescription v-if="payment">
                    {{ payment.description }}
                </DialogDescription>
            </DialogHeader>

            <div v-if="!payment" class="flex items-center justify-center py-16 text-muted-foreground">
                <Loader2 class="size-6 animate-spin" />
            </div>

            <div v-else class="flex flex-col items-center gap-4">
                <p class="text-3xl font-bold tabular-nums">Bs {{ payment.amount }}</p>

                <!-- Pendiente: QR + cuenta regresiva -->
                <template v-if="payment.status === 'pending'">
                    <img
                        v-if="qrSrc"
                        :src="qrSrc"
                        alt="Código QR para pagar"
                        class="size-64 rounded-lg border border-border bg-white p-2"
                    />
                    <div class="flex items-center gap-2 text-sm text-muted-foreground">
                        <Clock class="size-4" />
                        <span v-if="secondsLeft !== null && secondsLeft > 0">Vence en {{ countdown }}</span>
                        <span v-else>Venció: confirmando con Red Enlace…</span>
                    </div>
                    <p class="text-center text-sm text-muted-foreground">
                        Escaneá con la app de cualquier banco. Esta ventana se actualiza sola.
                    </p>
                    <a
                        v-if="qrSrc"
                        :href="qrSrc"
                        :download="`qr-${payment.origin_reference}.png`"
                        class="text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Descargar QR
                    </a>
                </template>

                <!-- Pagado -->
                <div v-else-if="payment.status === 'paid'" class="flex flex-col items-center gap-2 py-4 text-center">
                    <CheckCircle2 class="size-14 text-green-600" />
                    <p class="text-lg font-semibold">Pago confirmado</p>
                    <p v-if="payment.payer_name" class="text-sm text-muted-foreground">
                        {{ payment.payer_name }}<span v-if="payment.payer_bank"> · {{ payment.payer_bank }}</span>
                    </p>
                </div>

                <!-- Cualquier otro estado final -->
                <div v-else class="flex flex-col items-center gap-2 py-4 text-center">
                    <XCircle class="size-14 text-muted-foreground" />
                    <span
                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="statusClasses[payment.status]"
                    >
                        {{ payment.status_label }}
                    </span>
                    <p v-if="payment.status === 'review'" class="text-sm text-muted-foreground">
                        Se pagó, pero el monto o la moneda no coinciden. Revisar a mano.
                    </p>
                </div>

                <p v-if="error" class="text-sm text-destructive">{{ error }}</p>

                <p class="text-xs text-muted-foreground">
                    Ref. {{ payment.origin_reference }}
                    <span v-if="payment.enlace_reference"> · Enlace {{ payment.enlace_reference }}</span>
                </p>

                <Button variant="outline" class="w-full" @click="emit('close')">Cerrar</Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
