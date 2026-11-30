<script setup lang="ts">
// Panel del módulo Cobros QR (Red Enlace).
// Backend: app/Http/Controllers/CobrosQr · Componente: components/cobros-qr · Tipos: types/index.ts
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Ban,
    QrCode,
    RefreshCw,
    ScrollText,
} from 'lucide-vue-next';
import { ref } from 'vue';
import QrPaymentDialog from '@/components/cobros-qr/QrPaymentDialog.vue';
import { statusClasses } from '@/components/cobros-qr/status';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import type { EnlaceInfo, Paginated, QrPayment } from '@/types';

const props = defineProps<{
    payments: Paginated<QrPayment>;
    enlace: EnlaceInfo;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/admin/dashboard' },
            { title: 'Cobros QR', href: '/admin/cobros-qr' },
        ],
    },
});

const { hasPermission } = usePermissions();

const openUuid = ref<string | null>(null);

const form = useForm({
    amount: '',
    description: 'Pago de prueba',
});

function generate() {
    form.post('/admin/cobros-qr', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('amount');
            // El pago recién creado es el primero de la lista (orden descendente).
            const newest = props.payments.data[0];

            if (newest?.status === 'pending') {
                openUuid.value = newest.uuid;
            }
        },
    });
}

function refresh(payment: QrPayment) {
    router.post(
        `/admin/cobros-qr/${payment.uuid}/refresh`,
        {},
        { preserveScroll: true },
    );
}

function cancel(payment: QrPayment) {
    router.post(
        `/admin/cobros-qr/${payment.uuid}/cancel`,
        {},
        { preserveScroll: true },
    );
}

function reloadList() {
    router.reload({ only: ['payments'] });
}

function formatDate(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('es-BO', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

function paginationLabel(label: string) {
    return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
    <Head title="Cobros QR" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <!-- Encabezado -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-foreground">Cobros QR</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Red Enlace · QR simple · {{ payments.total }}
                    {{ payments.total === 1 ? 'pago' : 'pagos' }}
                </p>
            </div>
            <span
                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                :class="
                    enlace.environment === 'sandbox'
                        ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400'
                        : 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400'
                "
            >
                Ambiente: {{ enlace.environment }}
            </span>
        </div>

        <!-- Falta configurar -->
        <div
            v-if="!enlace.configured"
            class="flex gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        >
            <AlertTriangle class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-semibold">Red Enlace no está configurado.</p>
                <p class="mt-1">
                    Completá en el <code>.env</code>:
                    <code>ENLACE_CLIENT_ID</code>,
                    <code>ENLACE_BASIC_TOKEN</code> (o
                    <code>ENLACE_CLIENT_SECRET</code>) y
                    <code>ENLACE_ESTABLISHMENT_ID</code>. Después corré
                    <code>php artisan config:clear</code>.
                </p>
            </div>
        </div>

        <!-- Webhook no alcanzable -->
        <div
            v-else-if="!enlace.webhook_public"
            class="flex gap-3 rounded-xl border border-sky-300 bg-sky-50 p-4 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200"
        >
            <AlertTriangle class="mt-0.5 size-5 shrink-0" />
            <div>
                <p class="font-semibold">
                    Red Enlace no puede avisar los pagos a esta dirección.
                </p>
                <p class="mt-1">
                    Webhook actual: <code>{{ enlace.webhook_url }}</code
                    >. ATC necesita una URL <strong>https pública</strong>. Sin
                    aviso, el pago recién se detecta cuando el QR vence (la
                    conciliación consulta a Enlace cada 5 min) o con el botón ⟳.
                    En local: túnel con
                    <code>cloudflared tunnel --url http://127.0.0.1:8000</code>
                    y poner
                    <code
                        >ENLACE_WEBHOOK_URL=https://…trycloudflare.com/webhooks/enlace</code
                    >.
                </p>
            </div>
        </div>

        <!-- Generar QR -->
        <form
            v-if="hasPermission('payments.create')"
            class="flex flex-wrap items-end gap-4 rounded-xl border border-border bg-card p-4"
            @submit.prevent="generate"
        >
            <div class="grid w-36 gap-1.5">
                <Label for="qr-amount">Monto (Bs)</Label>
                <Input
                    id="qr-amount"
                    v-model="form.amount"
                    type="number"
                    min="0.1"
                    step="0.01"
                    placeholder="10.00"
                    required
                />
                <InputError :message="form.errors.amount" />
            </div>
            <div class="grid min-w-56 flex-1 gap-1.5">
                <Label for="qr-description">Glosa (la ve quien paga)</Label>
                <Input
                    id="qr-description"
                    v-model="form.description"
                    maxlength="120"
                    required
                />
                <InputError :message="form.errors.description" />
            </div>
            <Button
                type="submit"
                :disabled="form.processing || !enlace.configured"
            >
                <QrCode />
                {{ form.processing ? 'Generando…' : 'Generar QR' }}
            </Button>
        </form>

        <!-- Listado -->
        <Table>
            <TableHeader>
                <tr>
                    <TableHead>Fecha</TableHead>
                    <TableHead>Referencia</TableHead>
                    <TableHead>Glosa</TableHead>
                    <TableHead class="text-right">Monto</TableHead>
                    <TableHead>Estado</TableHead>
                    <TableHead>Pagó</TableHead>
                    <TableHead class="text-right">Acciones</TableHead>
                </tr>
            </TableHeader>
            <TableBody>
                <TableRow v-for="payment in payments.data" :key="payment.uuid">
                    <TableCell
                        class="whitespace-nowrap text-muted-foreground"
                        >{{ formatDate(payment.created_at) }}</TableCell
                    >
                    <TableCell class="whitespace-nowrap">
                        <span class="font-medium">{{
                            payment.origin_reference
                        }}</span>
                        <span
                            v-if="payment.enlace_reference"
                            class="block text-xs text-muted-foreground"
                        >
                            Enlace {{ payment.enlace_reference }}
                        </span>
                    </TableCell>
                    <TableCell class="max-w-56 truncate">{{
                        payment.description
                    }}</TableCell>
                    <TableCell class="text-right whitespace-nowrap tabular-nums"
                        >Bs {{ payment.amount }}</TableCell
                    >
                    <TableCell>
                        <span
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="statusClasses[payment.status]"
                        >
                            {{ payment.status_label }}
                        </span>
                    </TableCell>
                    <TableCell class="text-muted-foreground">
                        <template v-if="payment.paid_at">
                            {{ payment.payer_name ?? '—' }}
                            <span class="block text-xs">{{
                                formatDate(payment.paid_at)
                            }}</span>
                        </template>
                        <template v-else>—</template>
                    </TableCell>
                    <TableCell>
                        <div class="flex justify-end gap-1">
                            <Button
                                v-if="payment.status === 'pending'"
                                size="sm"
                                variant="outline"
                                @click="openUuid = payment.uuid"
                            >
                                <QrCode /> Ver QR
                            </Button>
                            <Button
                                v-if="payment.status === 'pending'"
                                size="icon-sm"
                                variant="ghost"
                                title="Consultar estado en Enlace"
                                @click="refresh(payment)"
                            >
                                <RefreshCw />
                            </Button>
                            <Button
                                v-if="
                                    payment.status === 'pending' &&
                                    hasPermission('payments.cancel')
                                "
                                size="icon-sm"
                                variant="ghost"
                                title="Anular QR"
                                @click="cancel(payment)"
                            >
                                <Ban />
                            </Button>
                            <Button
                                v-if="hasPermission('payments.logs')"
                                size="icon-sm"
                                variant="ghost"
                                title="Ver registro (lo enviado y lo recibido)"
                                as-child
                            >
                                <Link
                                    :href="`/admin/cobros-qr/registro?pago=${payment.uuid}`"
                                >
                                    <ScrollText />
                                </Link>
                            </Button>
                        </div>
                    </TableCell>
                </TableRow>

                <TableEmpty
                    v-if="payments.data.length === 0"
                    :colspan="7"
                    message="Todavía no se generó ningún QR."
                />
            </TableBody>
        </Table>

        <!-- Paginación -->
        <div
            v-if="payments.last_page > 1"
            class="flex flex-col items-center justify-between gap-3 sm:flex-row"
        >
            <p class="text-sm text-muted-foreground">
                Mostrando {{ payments.from }} – {{ payments.to }} de
                {{ payments.total }}
            </p>
            <div class="flex items-center gap-1">
                <template v-for="(link, i) in payments.links" :key="i">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="inline-flex h-8 min-w-[2rem] items-center justify-center rounded-lg px-2 text-sm transition-colors"
                        :class="
                            link.active
                                ? 'bg-primary font-semibold text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted'
                        "
                    >
                        {{ paginationLabel(link.label) }}
                    </Link>
                    <span
                        v-else
                        class="inline-flex h-8 min-w-[2rem] items-center justify-center rounded-lg px-2 text-sm text-muted-foreground/40"
                    >
                        {{ paginationLabel(link.label) }}
                    </span>
                </template>
            </div>
        </div>
    </div>

    <QrPaymentDialog
        :uuid="openUuid"
        @close="openUuid = null"
        @changed="reloadList"
    />
</template>
