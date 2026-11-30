# Documentación de Solución Digital

| Documento | Para qué leerlo |
|---|---|
| [SISTEMA.md](SISTEMA.md) | **Empezar aquí.** Qué es el sistema, stack, cómo levantarlo, rutas, autenticación, roles y permisos, frontend, seguridad, despliegue y pendientes. |
| [ENTORNO.md](ENTORNO.md) | Cada variable de `.env`: para qué sirve, valor en local y en producción, credenciales de Red Enlace, problemas comunes. |
| [ESTRUCTURA.md](ESTRUCTURA.md) | Qué hace cada carpeta y cada archivo, y **dónde tocar** para cada tipo de cambio. |
| [integraciones/](integraciones/README.md) | Integraciones con servicios externos. Cada una tiene su plan en `.md` y una página visual en `.html`. |

## Lectura rápida según lo que necesites

- **Instalar el proyecto por primera vez:** [README del repo](../README.md) y [SISTEMA.md § 3](SISTEMA.md#3-puesta-en-marcha)
- **Configurar `.env` o las credenciales de Red Enlace:** [ENTORNO.md](ENTORNO.md)
- **Agregar una pantalla al panel admin:** [SISTEMA.md § 9](SISTEMA.md#agregar-un-módulo-al-admin) y [ESTRUCTURA.md § 11](ESTRUCTURA.md#11-dónde-tocar-para)
- **Entender permisos:** [SISTEMA.md § 8](SISTEMA.md#8-roles-y-permisos)
- **Antes de subir a producción:** [SISTEMA.md § 14](SISTEMA.md#14-despliegue-a-producción)
- **Qué falta o está mal:** [SISTEMA.md § 15](SISTEMA.md#15-pendientes-y-observaciones)

## Mantener esta documentación

- Al agregar un módulo, una ruta, una tabla o un permiso: actualizar SISTEMA.md (rutas, permisos, tablas) y ESTRUCTURA.md (archivos nuevos).
- Al resolver un pendiente: tacharlo o quitarlo de [SISTEMA.md § 15](SISTEMA.md#15-pendientes-y-observaciones).
- Los diagramas están en Mermaid. GitHub los dibuja solo; en VS Code hace falta la extensión *Markdown Preview Mermaid Support*.
