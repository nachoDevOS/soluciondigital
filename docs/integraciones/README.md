# Integraciones

Cada integración con un servicio externo tiene su propia carpeta, con el mismo formato:

```
integraciones/
  <nombre>/
    plan.md            plan escrito: flujo, endpoints, tablas, reglas, fases (Mermaid)
    implementacion.md  qué está hecho, archivos, cómo probar
    index.html         página visual con diagramas interactivos (abrir en el navegador)
```

## Integraciones

| Integración | Servicio | Estado | Plan | Página visual |
|---|---|---|---|---|
| Central de cobros QR | Red Enlace (QR interoperable) | **En curso**: conector, pagos, webhook y panel listos y probados en sandbox ([implementacion.md](cobros-qr/implementacion.md)); el pago se confirma con el webhook (verify solo si no llega, pedido de ATC); faltan clientes, facturas y API | [cobros-qr/plan.md](cobros-qr/plan.md) | [cobros-qr/index.html](cobros-qr/index.html) |

## Cómo ver la página visual

- **Local:** doble clic en el `index.html`, o abrirlo con *Open with Live Server* en VS Code. Funciona sin servidor. Las fuentes cargan desde Google Fonts; sin internet se ve con la fuente del sistema.
- **En línea:** la versión publicada de cobros QR es el artifact "Central de cobros QR" en claude.ai (privado, solo lo ve su dueño).

## Agregar una integración nueva

1. Crear `integraciones/<nombre>/` con `plan.md` (y `index.html` si suma).
2. Agregar una fila en la tabla de arriba.
3. Cuando se implemente, documentar las rutas, tablas y permisos nuevos en [../SISTEMA.md](../SISTEMA.md) y los archivos en [../ESTRUCTURA.md](../ESTRUCTURA.md).
4. Las credenciales del servicio van solo en `.env` (y su lectura en `config/services.php`), nunca en estos documentos.
