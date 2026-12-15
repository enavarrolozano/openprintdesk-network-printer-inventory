=== OpenPrintDesk — Network Printer Inventory ===
Tags: printer, inventory, monitoring, snmp, network
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.4.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

ES: Plugin de WordPress para inventariar y supervisar impresoras de red. Interfaz en castellano o inglés.
EN: WordPress plugin for inventorying and monitoring network printers. Interface in Spanish or English.

== Description ==

ES: Gestiona impresoras de red, consulta su estado y consumibles, y añade un listado de solo lectura a una página mediante el shortcode [inventario_impresoras]. La administración permite alta manual, detección SNMPv2c/SNMPv1 e IPP, intervalos configurables, comprobaciones manuales, incidencias y CSV.

EN: Manage network printers, check status and supplies, and add a read-only directory to a page with the [inventario_impresoras] shortcode. Administration includes manual entry, SNMPv2c/SNMPv1 and IPP discovery, configurable intervals, manual checks, incidents, and CSV.

== Installation ==

1. Upload the plugin ZIP or copy the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Open **OpenPrintDesk → Impresoras / Printers** in the WordPress administration menu.
4. Add `[inventario_impresoras]` to a Shortcode block to publish the read-only directory.

== Frequently Asked Questions ==

= Is the PHP SNMP extension required? =

ES: Solo para la detección y lectura SNMP. La gestión manual sigue disponible; también se intenta IPP durante la detección.
EN: Only for SNMP discovery and polling. Manual management remains available; IPP is also tried during discovery.

= Can visitors see printer credentials? =

ES: Sí. La ficha pública muestra el usuario y la contraseña enmascarada; cualquier visitante puede pulsar Mostrar. La comunidad SNMP no aparece en el listado público.
EN: Yes. The public record shows the username and a masked password; any visitor can select Show. The SNMP community is not included in the public directory.

= How often are printers checked? =

ES: El intervalo se configura por impresora, grupo o valor predeterminado. WP-Cron inicia las comprobaciones cuando hay visitas; para intervalos regulares, configura un cron del servidor.
EN: The interval is configurable per printer, group, or default. WP-Cron starts checks when the site receives visits; configure a server cron for regular intervals.

== Changelog ==

= 0.4.3 =
* Renamed the WordPress administration menu to OpenPrintDesk and clarified the Printers and Settings submenus.

= 0.4.2 =
* Improved incident summaries and English/Spanish wording.
* Made printer detail text larger and clearer.
* Kept the add-printer dialog at its top when opened and returned focus after closing.

= 0.4.1 =
* The public printer record now shows the administrator username and lets any visitor reveal its password.
* Kept the SNMP community out of the public directory.

= 0.4.0 =
* Added Spanish and English interface strings and an administrator-controlled language setting.
* Added pagination with 25, 50, and 100 rows per page.
* Updated the product name to OpenPrintDesk.
* Expanded monitoring controls and incident summaries.

= 0.3.1 =
* Previous development version.
