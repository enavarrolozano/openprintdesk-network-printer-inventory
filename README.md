# OpenPrintDesk — Network Printer Inventory

OpenPrintDesk is a WordPress plugin for keeping an inventory of network printers and checking their availability and reported consumable levels. Its interface can follow the WordPress site language or be set to Spanish or English by an administrator.

## Screenshots / Capturas

These are illustrative interface previews with fictional sample data; they are not connected to a live printer inventory.

Estas vistas son ilustrativas y utilizan datos ficticios; no están conectadas a un inventario real de impresoras.

| Administration / Administración | Public directory / Listado público |
| --- | --- |
| ![OpenPrintDesk administration dashboard, illustrative sample data](assets/screenshots/admin-overview.svg) | ![OpenPrintDesk read-only printer directory, illustrative sample data](assets/screenshots/public-directory.svg) |

## Documentation

- [Documentación en español](#documentación-en-español)
- [English documentation](#english-documentation)

## Documentación en español

### Requisitos

- WordPress 6.0 o posterior.
- PHP 7.4 o posterior.
- La extensión SNMP de PHP para detección y lectura SNMP. Si no está instalada, se puede completar la ficha manualmente; la detección también prueba IPP.
- WordPress Multisite es compatible: cada sitio de la red mantiene su propio inventario.

### Instalación

1. Copia la carpeta `inventario-impresoras` en `wp-content/plugins/`, o instala el ZIP desde **Plugins → Añadir nuevo → Subir plugin**.
2. Activa **OpenPrintDesk — Network Printer Inventory**.
3. Abre **OpenPrintDesk → Impresoras** en el menú de administración.

### Añadir y gestionar impresoras

1. En **Impresoras**, selecciona **Añadir impresora**.
2. Introduce la IP y, si quieres, pulsa **Detectar**. El plugin intenta SNMPv2c, luego SNMPv1 y después IPP.
3. Revisa los datos detectados y completa o corrige la ficha. Las sugerencias automáticas no reemplazan los datos ya guardados.
4. Guarda la ficha. Para editarla, selecciona su fila. Desde la ficha también puedes iniciar una comprobación manual.

Las comprobaciones SNMP usan la comunidad de lectura indicada por el administrador; el valor inicial del formulario es `public`. No se prueban comunidades automáticamente y SNMPv3 no está implementado. Si la detección falla, se puede crear y gestionar el registro manualmente.

### Panel y monitorización

- El panel resume el total, las impresoras en línea y las incidencias de conexión o consumibles bajos.
- Los filtros del panel permiten ver todas las impresoras, las que tienen problemas o las que tienen consumibles bajos.
- Las comprobaciones pueden lanzarse manualmente desde el panel o desde la ficha de una impresora.
- El intervalo puede configurarse por impresora o por grupo. Si no hay un intervalo propio, se usa el del grupo y, en último término, el predeterminado.
- WP-Cron ejecuta las comprobaciones cuando WordPress procesa visitas. Para intervalos regulares en una instalación con pocas visitas, configura el cron del servidor para invocar `wp-cron.php` cada cinco minutos.
- Un fallo aislado se presenta como aviso temporal. El número de fallos consecutivos requerido para marcar una impresora sin respuesta se puede configurar.
- Las alertas por correo están desactivadas inicialmente y se pueden configurar desde **OpenPrintDesk → Ajustes**.

### Idioma y paginación

En **OpenPrintDesk → Ajustes**, el administrador puede elegir automático (idioma de WordPress), castellano o inglés. El ajuste es común para quienes usan el plugin en ese sitio.

Las listas del panel y del shortcode muestran 25 filas por página inicialmente. Cuando hay más de 25 resultados, se puede elegir 50 o 100. La búsqueda y los filtros se aplican antes de paginar.

### Listado público con shortcode

1. Crea o edita una página de WordPress.
2. Añade un bloque **Shortcode** con `[inventario_impresoras]`.
3. Publica la página con la visibilidad que necesites.

El listado permite buscar y ordenar; al seleccionar una fila se abre una ficha de solo lectura. El acceso a la página depende de la visibilidad configurada en WordPress. La ficha pública muestra el usuario de administración y la contraseña enmascarada; cualquier visitante puede pulsar **Mostrar** para revelar la contraseña. La comunidad SNMP no se muestra en la página pública y sigue reservada a la administración.

### Importar y exportar CSV

En el panel puedes importar y exportar CSV. La importación admite coma o punto y coma, hasta 2 MB y 500 filas por operación. Se requieren las columnas `queue_name` e `ip`; también se reconocen nombres como `Nombre de cola` e `IP`. Las IP inválidas y duplicadas se omiten. La importación no incluye contraseñas ni comunidades SNMP.

### Datos, seguridad y límites

- Las contraseñas de administración y las comunidades SNMP se cifran con OpenSSL usando `wp_salt('auth')` de WordPress. La contraseña de administración se puede revelar desde la ficha pública a cualquier visitante; la comunidad SNMP no se expone allí.
- Conserva las sales de WordPress al migrar o restaurar el sitio. Si se cambian, los secretos existentes no podrán descifrarse.
- El inventario se almacena en una tabla propia por sitio. Desactivar o eliminar el plugin no borra los registros.
- SNMP obtiene datos generales. Los modelos pueden publicar información adicional o representar los consumibles de otra forma.
- IPP prueba HTTP en el puerto 631 y la ruta `/ipp/print`; algunos dispositivos requieren otra ruta o HTTPS.

## English documentation

### Requirements

- WordPress 6.0 or later.
- PHP 7.4 or later.
- The PHP SNMP extension for SNMP discovery and polling. If it is unavailable, records can still be entered manually; discovery also tries IPP.
- WordPress Multisite is supported. Each site has its own printer inventory.

### Installation

1. Copy the `inventario-impresoras` folder to `wp-content/plugins/`, or upload the ZIP from **Plugins → Add New → Upload Plugin**.
2. Activate **OpenPrintDesk — Network Printer Inventory**.
3. Open **OpenPrintDesk → Printers** in the WordPress administration menu.

### Add and manage printers

1. Select **Add printer** on the **Printers** screen.
2. Enter the IP address and optionally select **Detect**. The plugin tries SNMPv2c, then SNMPv1, then IPP.
3. Review the detected suggestions and complete or correct the record. Automatic suggestions do not overwrite saved values.
4. Save the record. Select its row to edit it. A manual check is also available from the record.

SNMP checks use the read community supplied by the administrator; the form defaults to `public`. The plugin does not try communities automatically and does not implement SNMPv3. If discovery fails, the record can be entered and managed manually.

### Dashboard and monitoring

- The dashboard summarizes total printers, online printers, connection issues and low supplies.
- Dashboard filters show all printers, printers with issues, or printers with low supplies.
- Checks can be started manually from the dashboard or an individual printer record.
- The monitoring interval can be set per printer or per group. If there is no printer-specific interval, the group interval is used, followed by the default interval.
- WP-Cron runs checks when WordPress processes visits. For regular intervals on a low-traffic site, configure the server cron to invoke `wp-cron.php` every five minutes.
- A single failure is shown as a temporary issue. The number of consecutive failures required to mark a printer offline is configurable.
- Email alerts are disabled by default and can be configured under **OpenPrintDesk → Settings**.

### Language and pagination

Under **OpenPrintDesk → Settings**, an administrator can choose automatic (the WordPress site language), Spanish, or English. This setting applies to all users of the plugin on that site.

The dashboard and shortcode lists show 25 rows per page by default. When there are more than 25 results, users can choose 50 or 100. Search and filters are applied before pagination.

### Public directory shortcode

1. Create or edit a WordPress page.
2. Add a **Shortcode** block containing `[inventario_impresoras]`.
3. Publish the page with the visibility you need.

The directory supports search and sorting. Selecting a row opens a read-only record. Access to the page follows its WordPress visibility setting. The public record shows the administrator username and a masked password; any visitor can select **Show** to reveal the password. The SNMP community is not shown on the public page and remains available only in administration.

### CSV import and export

The dashboard supports CSV import and export. Import accepts comma or semicolon separators, up to 2 MB and 500 rows per operation. The required columns are `queue_name` and `ip`; labels such as `Queue name` and `IP` are also recognized. Invalid and duplicate IP addresses are skipped. Passwords and SNMP communities are not imported or exported.

### Data, security and limitations

- Administrator passwords and SNMP communities are encrypted with OpenSSL using WordPress's `wp_salt('auth')`. The administrator password can be revealed by any visitor from the public record; the SNMP community is not exposed there.
- Keep the WordPress salts unchanged when migrating or restoring the site. Changing them prevents existing secrets from being decrypted.
- The inventory is stored in a dedicated table per site. Deactivating or deleting the plugin does not remove records.
- SNMP reads general data. Some printer models expose additional information or report supply levels differently.
- IPP checks HTTP on port 631 at `/ipp/print`; some devices require another path or HTTPS.

## Release status

The current code version is **0.4.3**, published as a pre-1.0 preview. It is not the stable 1.0 release. Version **1.0.0** will be tagged after the release review checklist is complete.

## License / Licencia

OpenPrintDesk is licensed under the **GNU General Public License v2.0 or any later version** (`GPL-2.0-or-later`). You may use, modify, and redistribute it under those terms. See [LICENSE](LICENSE) for the license reference. / OpenPrintDesk se distribuye bajo la **Licencia Pública General de GNU, versión 2 o cualquier versión posterior** (`GPL-2.0-or-later`). Puedes usarlo, modificarlo y redistribuirlo bajo esas condiciones. Consulta [LICENSE](LICENSE).
