<script setup lang="ts">
// Registro de llamadas de Cobros QR: cada pedido a Red Enlace y cada aviso del webhook,
// con lo que se envió y lo que se respondió. Tokens y secretos llegan enmascarados del backend.
import { Head, Link, router } from '@inertiajs/vue3';
import { Check, ChevronDown, ChevronRight, Copy, X } from 'lucide-vue-next';
import { ref } from 'vue';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { Paginated, QrPaymentLogEntry } from '@/types';

const props = defineProps<{
    events: Paginated<QrPaymentLogEntry>;
    filters: {
        payment: {
            uuid: string;
            origin_reference: string | null;
            enlace_reference: string | null;
        } | null;
        errors_only: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/admin/dashboard' },
            { title: 'Cobros QR', href: '/admin/cobros-qr' },
            { title: 'Registro', href: '/admin/cobros-qr/registro' },
        ],
    },
});

const expanded = ref<Set<number>>(new Set());
const copied = ref<string | null>(null);

function toggle(id: number) {
    const next = new Set(expanded.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    expanded.value = next;
}

function pretty(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '(vacío)';
    }

    return typeof value === 'string' ? value : JSON.stringify(value, null, 2);
}

async function copy(key: string, value: unknown) {
    try {
        await navigator.clipboard.writeText(pretty(value));
        copied.value = key;
        setTimeout(() => (copied.value = null), 1500);
    } catch {
        copied.value = null;
    }
}

function setErrorsOnly(value: boolean) {
    router.get(
        '/admin/cobros-qr/registro',
        {
            ...(props.filters.payment
                ? { pago: props.filters.payment.uuid }
                : {}),
            ...(value ? { errores: 1 } : {}),
        },
        { preserveScroll: true },
    );
}

function formatTime(value: string | null) {
    if (!value) {
        return '—';
    }

    const d = new Date(value);

    return d.toLocaleTimeString('es-BO', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    });
}

function formatDay(value: string | null) {
    return value
        ? new Date(value).toLocaleDateString('es-BO', { dateStyle: 'short' })
        : '';
}

function sentTitle(e: QrPaymentLogEntry) {
    return e.direction === 'in' ? 'Lo que mandó Red Enlace' : 'Lo que mandamos';
}

function receivedTitle(e: QrPaymentLogEntry) {
    return e.direction === 'in'
        ? 'Lo que respondimos'
        : 'Lo que respondió Red Enlace';
}

const resultClasses: Record<QrPaymentLogEntry['result'], string> = {
    ok: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    error: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    note: 'bg-muted text-muted-foreground',
};

const resultLabels: Record<QrPaymentLogEntry['result'], string> = {
    ok: 'Bien',
    error: 'Error',
    note: 'Nota',
};

function paginationLabel(label: string) {
    return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
    <Head title="Registro de Cobros QR" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <!-- Encabezado -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-foreground">
                    Registro de llamadas
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Cada pedido a Red Enlace y cada aviso del webhook, con lo
                    que se envió y lo que se respondió · {{ events.total }}
                    {{ events.total === 1 ? 'registro' : 'registros' }}
                </p>
            </div>
            <label
                class="flex cursor-pointer items-center gap-2 text-sm text-muted-foreground"
            >
                <input
                    type="checkbox"
                    class="size-4 accent-primary"
                    :checked="filters.errors_only"
                    @change="
                        setErrorsOnly(
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Solo errores
            </label>
        </div>

        <!-- Filtro por pago -->
        <div
            v-if="filters.payment"
            class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-muted/40 px-4 py-2 text-sm"
        >
            <span class="text-muted-foreground">Pago</span>
            <span class="font-medium">{{
                filters.payment.origin_reference
            }}</span>
            <span
                v-if="filters.payment.enlace_reference"
                class="text-muted-foreground"
                >· Enlace {{ filters.payment.enlace_reference }}</span
            >
            <Link
                :href="
                    filters.errors_only
                        ? '/admin/cobros-qr/registro?errores=1'
                        : '/admin/cobros-qr/registro'
                "
                class="ml-auto inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
            >
                <X class="size-4" /> Ver todos
            </Link>
        </div>

        <!-- Listado -->
        <Table>
            <TableHeader>
                <tr>
                    <TableHead class="w-8" />
                    <TableHead>Hora</TableHead>
                    <TableHead>Resultado</TableHead>
                    <TableHead>Pedido</TableHead>
                    <TableHead>Pago</TableHead>
                    <TableHead class="text-right">Código</TableHead>
                    <TableHead class="text-right">Tiempo</TableHead>
                    <TableHead>Quién</TableHead>
                </tr>
            </TableHeader>
            <TableBody>
                <template v-for="e in events.data" :key="e.id">
                    <TableRow class="cursor-pointer" @click="toggle(e.id)">
                        <TableCell class="text-muted-foreground">
                            <ChevronDown
                                v-if="expanded.has(e.id)"
                                class="size-4"
                            />
                            <ChevronRight v-else class="size-4" />
                        </TableCell>
                        <TableCell class="whitespace-nowrap tabular-nums">
                            {{ formatTime(e.created_at) }}
                            <span class="block text-xs text-muted-foreground">{{
                                formatDay(e.created_at)
                            }}</span>
                        </TableCell>
                        <TableCell>
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                :class="resultClasses[e.result]"
                            >
                                {{ resultLabels[e.result] }}
                            </span>
                        </TableCell>
                        <TableCell>
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="e.method"
                                    class="rounded bg-muted px-1.5 py-0.5 font-mono text-xs font-semibold"
                                    >{{ e.method }}</span
                                >
                                <span v-if="e.path" class="font-mono text-sm"
                                    >/{{ e.path }}</span
                                >
                            </div>
                            <span class="block text-xs text-muted-foreground">
                                {{
                                    e.direction === 'in'
                                        ? '← '
                                        : e.direction === 'out'
                                          ? '→ '
                                          : ''
                                }}{{ e.type_label }}
                            </span>
                        </TableCell>
                        <TableCell class="whitespace-nowrap">
                            <Link
                                v-if="e.payment"
                                :href="`/admin/cobros-qr/registro?pago=${e.payment.uuid}`"
                                class="text-primary underline-offset-4 hover:underline"
                                @click.stop
                            >
                                {{ e.payment.origin_reference }}
                            </Link>
                            <span v-else class="text-muted-foreground">—</span>
                        </TableCell>
                        <TableCell class="text-right tabular-nums">{{
                            e.http_status ?? '—'
                        }}</TableCell>
                        <TableCell
                            class="text-right whitespace-nowrap tabular-nums"
                            >{{
                                e.duration_ms !== null
                                    ? `${e.duration_ms} ms`
                                    : '—'
                            }}</TableCell
                        >
                        <TableCell class="text-muted-foreground">{{
                            e.who
                        }}</TableCell>
                    </TableRow>

                    <!-- Detalle -->
                    <TableRow
                        v-if="expanded.has(e.id)"
                        class="hover:bg-transparent"
                    >
                        <TableCell colspan="8" class="bg-muted/30">
                            <div class="flex flex-col gap-3 py-2">
                                <p
                                    v-if="e.url"
                                    class="font-mono text-xs break-all text-muted-foreground"
                                >
                                    {{ e.method }} {{ e.url }}
                                </p>

                                <!-- Nota interna (sin llamada HTTP) -->
                                <div
                                    v-if="e.direction === 'note'"
                                    class="rounded-lg border border-border bg-card"
                                >
                                    <div
                                        class="flex items-center justify-between border-b border-border px-3 py-2"
                                    >
                                        <span
                                            class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                            >Detalle</span
                                        >
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                            @click="
                                                copy(`${e.id}-p`, e.payload)
                                            "
                                        >
                                            <Check
                                                v-if="copied === `${e.id}-p`"
                                                class="size-3.5"
                                            /><Copy v-else class="size-3.5" />
                                            Copiar
                                        </button>
                                    </div>
                                    <pre
                                        class="max-h-96 overflow-auto p-3 font-mono text-xs break-all whitespace-pre-wrap"
                                        >{{ pretty(e.payload) }}</pre
                                    >
                                </div>

                                <!-- Llamada: lo enviado y lo recibido -->
                                <div v-else class="grid gap-3 lg:grid-cols-2">
                                    <div
                                        class="min-w-0 rounded-lg border border-border bg-card"
                                    >
                                        <div
                                            class="flex items-center justify-between border-b border-border px-3 py-2"
                                        >
                                            <span
                                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                                >{{ sentTitle(e) }}</span
                                            >
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                                @click="
                                                    copy(
                                                        `${e.id}-req`,
                                                        e.request_body,
                                                    )
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        copied === `${e.id}-req`
                                                    "
                                                    class="size-3.5"
                                                /><Copy
                                                    v-else
                                                    class="size-3.5"
                                                />
                                                Copiar
                                            </button>
                                        </div>
                                        <div
                                            v-if="e.request_headers"
                                            class="border-b border-border px-3 py-2 font-mono text-xs text-muted-foreground"
                                        >
                                            <div
                                                v-for="(
                                                    value, key
                                                ) in e.request_headers"
                                                :key="key"
                                                class="break-all"
                                            >
                                                <span class="text-foreground"
                                                    >{{ key }}:</span
                                                >
                                                {{ value ?? '' }}
                                            </div>
                                        </div>
                                        <pre
                                            class="max-h-96 overflow-auto p-3 font-mono text-xs break-all whitespace-pre-wrap"
                                            >{{ pretty(e.request_body) }}</pre
                                        >
                                    </div>
                                    <div
                                        class="min-w-0 rounded-lg border border-border bg-card"
                                    >
                                        <div
                                            class="flex items-center justify-between border-b border-border px-3 py-2"
                                        >
                                            <span
                                                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                            >
                                                {{ receivedTitle(e)
                                                }}<template
                                                    v-if="e.http_status"
                                                >
                                                    · HTTP
                                                    {{
                                                        e.http_status
                                                    }}</template
                                                >
                                            </span>
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                                @click="
                                                    copy(
                                                        `${e.id}-res`,
                                                        e.response_body,
                                                    )
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        copied === `${e.id}-res`
                                                    "
                                                    class="size-3.5"
                                                /><Copy
                                                    v-else
                                                    class="size-3.5"
                                                />
                                                Copiar
                                            </button>
                                        </div>
                                        <pre
                                            class="max-h-96 overflow-auto p-3 font-mono text-xs break-all whitespace-pre-wrap"
                                            >{{ pretty(e.response_body) }}</pre
                                        >
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                    </TableRow>
                </template>

                <TableEmpty
                    v-if="events.data.length === 0"
                    :colspan="8"
                    message="Todavía no hay llamadas registradas."
                />
            </TableBody>
        </Table>

        <!-- Paginación -->
        <div
            v-if="events.last_page > 1"
            class="flex flex-col items-center justify-between gap-3 sm:flex-row"
        >
            <p class="text-sm text-muted-foreground">
                Mostrando {{ events.from }} – {{ events.to }} de
                {{ events.total }}
            </p>
            <div class="flex items-center gap-1">
                <template v-for="(link, i) in events.links" :key="i">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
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
</template>
