<?php
/**
 * Plugin Name: OpenPrintDesk — Network Printer Inventory
 * Description: ES: Inventario y monitorización de impresoras de red para WordPress. EN: Network printer inventory and monitoring for WordPress.
 * Version: 0.4.3
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: inventario-impresoras
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PI_VERSION', '0.4.3');
define('PI_DB_VERSION', '3');
define('PI_PLUGIN_FILE', __FILE__);
define('PI_PLUGIN_URL', plugin_dir_url(__FILE__));

register_activation_hook(__FILE__, 'pi_activate');
register_deactivation_hook(__FILE__, 'pi_deactivate');
add_filter('cron_schedules', 'pi_cron_schedules');
add_action('pi_check_printers_event', 'pi_check_all_printers');
add_action('admin_menu', 'pi_admin_menu');
add_action('admin_post_pi_save_settings', 'pi_save_settings');
add_action('admin_post_pi_export_csv', 'pi_export_csv');
add_action('admin_enqueue_scripts', 'pi_enqueue_admin_assets');
add_action('wp_enqueue_scripts', 'pi_enqueue_frontend_assets');
add_action('admin_init', 'pi_maybe_upgrade_schema');
add_action('wp_initialize_site', 'pi_initialize_site_schema', 20, 1);
add_shortcode('inventario_impresoras', 'pi_frontend_shortcode');
add_filter('gettext', 'pi_translate_gettext', 20, 3);

foreach (['list', 'directory', 'probe', 'save', 'delete', 'reveal', 'import_csv', 'check'] as $action) {
    add_action('wp_ajax_pi_' . $action, 'pi_ajax_' . $action);
}
add_action('wp_ajax_nopriv_pi_directory', 'pi_ajax_directory');
add_action('wp_ajax_nopriv_pi_reveal', 'pi_ajax_reveal');

function pi_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'network_printers';
}

function pi_language() {
    $language = get_option('pi_language', 'auto');
    if ($language === 'auto') {
        $locale = get_locale();
        return strpos(strtolower($locale), 'en') === 0 ? 'en' : 'es';
    }
    return $language === 'en' ? 'en' : 'es';
}

function pi_t($spanish, $english) {
    return pi_language() === 'en' ? $english : $spanish;
}

function pi_translate_status_message($message) {
    $message = (string) $message;
    if (pi_language() !== 'en' || $message === '') return $message;
    $message = preg_replace_callback('/^Sin respuesta \((\d+)\/(\d+) comprobaciones\)$/u', function ($matches) {
        return sprintf('Offline (%1$s/%2$s checks)', $matches[1], $matches[2]);
    }, $message);
    $message = preg_replace_callback('/^Fallo temporal \((\d+)\/(\d+)\); se volverá a comprobar$/u', function ($matches) {
        return sprintf('Temporary issue (%1$s/%2$s); it will be checked again', $matches[1], $matches[2]);
    }, $message);
    $message = str_replace(
        ['Alta manual', 'Pendiente de comprobación'],
        ['Manual entry', 'Pending check'],
        $message
    );
    if (strpos($message, 'Responde por ') === 0) $message = 'Responds via ' . substr($message, strlen('Responde por '));
    return $message;
}

function pi_translate_gettext($translation, $text, $domain) {
    if ($domain !== 'inventario-impresoras' || pi_language() !== 'en') return $translation;
    static $translations = [
        'Cada cinco minutos' => 'Every five minutes', 'Impresoras' => 'Printers', 'Ajustes' => 'Settings',
        'Selecciona un archivo CSV válido.' => 'Select a valid CSV file.', 'El CSV supera el límite de 2 MB.' => 'The CSV exceeds the 2 MB limit.',
        'No se pudo leer el CSV.' => 'Could not read the CSV.', 'El CSV está vacío.' => 'The CSV is empty.',
        'El CSV debe incluir las columnas queue_name y ip (o Nombre de cola e IP).' => 'The CSV must include the queue_name and ip columns (or Queue name and IP).',
        'Importada desde CSV · alta manual' => 'Imported from CSV · manual entry',
        'Importación completada: %1$d añadidas y %2$d omitidas.' => 'Import complete: %1$d added and %2$d skipped.',
        'No tienes permisos para administrar impresoras.' => 'You do not have permission to manage printers.',
        'La extensión SNMP no está activa en el PHP de WordPress.' => 'The SNMP extension is not enabled in WordPress PHP.',
        'El equipo no respondió a la consulta SNMP. Puedes completar la ficha manualmente.' => 'The device did not respond to the SNMP query. You can complete the record manually.',
        'El equipo no devolvió datos identificativos con esta versión/comunidad.' => 'The device returned no identifying data with this version/community.',
        'IPP no está disponible en este equipo.' => 'IPP is not available on this device.', 'IPP no respondió a la consulta.' => 'IPP did not respond to the query.',
        'IPP no devolvió una respuesta válida.' => 'IPP returned an invalid response.', 'La respuesta IPP estaba incompleta.' => 'The IPP response was incomplete.',
        'La impresora rechazó la consulta IPP.' => 'The printer rejected the IPP query.',
        'IPP respondió, pero no publicó atributos de identificación.' => 'IPP responded, but did not publish identification attributes.',
        'Desconocido' => 'Unknown', 'Otro estado' => 'Other status', 'En espera' => 'Idle', 'Imprimiendo' => 'Printing', 'Calentando' => 'Warming up',
        'SNMP no está disponible porque falta activar la extensión en el PHP de WordPress. La consulta IPP tampoco devolvió datos.' => 'SNMP is unavailable because its extension is not enabled in WordPress PHP. The IPP query returned no data either.',
        'La consulta IPP tampoco devolvió datos.' => 'The IPP query returned no data either.', 'No se obtuvieron datos automáticamente. ' => 'No data was detected automatically. ',
        'Introduce una dirección IPv4 válida.' => 'Enter a valid IPv4 address.',
        'OpenSSL no está disponible; no se guardará el secreto en texto plano.' => 'OpenSSL is unavailable; the secret will not be stored in plain text.',
        'No se pudo cifrar el secreto.' => 'Could not encrypt the secret.', 'La dirección IP y el nombre de cola son obligatorios.' => 'IP address and queue name are required.',
        'Alta manual' => 'Manual entry', 'Pendiente de comprobación' => 'Pending check', 'No se pudo guardar la impresora.' => 'Could not save the printer.',
        'Impresora guardada.' => 'Printer saved.', 'Impresora eliminada.' => 'Printer deleted.', 'Campo no válido.' => 'Invalid field.',
        'Comprobación manual completada para %d impresoras.' => 'Manual check completed for %d printers.', 'No se indicó una impresora.' => 'No printer was specified.',
        'Esta impresora está configurada como entrada manual y no tiene protocolo de comprobación.' => 'This printer is set up as a manual entry and has no check protocol.',
        'Comprobación completada.' => 'Check completed.', 'No hay comunidad SNMP guardada.' => 'No SNMP community is saved.',
        'Sin respuesta (%1$d/%2$d comprobaciones)' => 'Offline (%1$d/%2$d checks)',
        'Fallo temporal (%1$d/%2$d); se volverá a comprobar' => 'Temporary issue (%1$d/%2$d); it will be checked again',
        'Responde por %s' => 'Responds via %s',
    ];
    return $translations[$text] ?? $translation;
}

function pi_create_schema() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = pi_table_name();
    $collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        location varchar(190) NOT NULL DEFAULT '',
        queue_name varchar(190) NOT NULL DEFAULT '',
        ip varchar(45) NOT NULL,
        mac varchar(32) NOT NULL DEFAULT '',
        admin_user varchar(190) NOT NULL DEFAULT '',
        admin_password longtext NOT NULL,
        model varchar(190) NOT NULL DEFAULT '',
        serial_number varchar(190) NOT NULL DEFAULT '',
        notes longtext NOT NULL,
        monitor_group varchar(100) NOT NULL DEFAULT '',
        check_interval smallint(5) unsigned NOT NULL DEFAULT 0,
        custom_data longtext NOT NULL,
        snmp_version varchar(12) NOT NULL DEFAULT 'manual',
        snmp_community longtext NOT NULL,
        status varchar(20) NOT NULL DEFAULT 'unknown',
        fail_count int(10) unsigned NOT NULL DEFAULT 0,
        alert_state longtext NOT NULL,
        status_message varchar(190) NOT NULL DEFAULT '',
        last_check datetime NULL,
        snmp_data longtext NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY ip (ip),
        KEY status (status)
    ) {$collate};";
    dbDelta($sql);
    update_option('pi_db_version', PI_DB_VERSION, false);
    if (!wp_next_scheduled('pi_check_printers_event')) {
        wp_schedule_event(time() + 60, 'pi_five_minutes', 'pi_check_printers_event');
    }
}

function pi_activate($network_wide = false) {
    pi_create_schema();
}

function pi_maybe_upgrade_schema() {
    if (current_user_can('manage_options') && get_option('pi_db_version') !== PI_DB_VERSION) {
        pi_create_schema();
    }
}

function pi_initialize_site_schema($new_site) {
    if (!is_multisite() || empty($new_site->blog_id)) {
        return;
    }
    switch_to_blog((int) $new_site->blog_id);
    pi_create_schema();
    restore_current_blog();
}

function pi_deactivate() {
    $timestamp = wp_next_scheduled('pi_check_printers_event');
    if ($timestamp) {
        wp_unschedule_event($timestamp, 'pi_check_printers_event');
    }
}

function pi_cron_schedules($schedules) {
    $schedules['pi_five_minutes'] = [
        'interval' => 300,
        'display' => __('Cada cinco minutos', 'inventario-impresoras'),
    ];
    return $schedules;
}

function pi_admin_menu() {
    add_menu_page(
        'OpenPrintDesk',
        'OpenPrintDesk',
        'manage_options',
        'inventario-impresoras',
        'pi_render_admin_page',
        'dashicons-printer',
        58
    );
    remove_submenu_page('inventario-impresoras', 'inventario-impresoras');
    add_submenu_page('inventario-impresoras', pi_t('Impresoras', 'Printers'), pi_t('Impresoras', 'Printers'), 'manage_options', 'inventario-impresoras', 'pi_render_admin_page');
    add_submenu_page('inventario-impresoras', pi_t('Ajustes', 'Settings'), pi_t('Ajustes', 'Settings'), 'manage_options', 'inventario-impresoras-ajustes', 'pi_render_settings_page');
}

function pi_enqueue_admin_assets($hook) {
    if (!in_array($hook, ['toplevel_page_inventario-impresoras', 'openprintdesk_page_inventario-impresoras'], true)) return;
    pi_enqueue_assets();
}

function pi_enqueue_assets() {
    wp_enqueue_style('pi-admin', PI_PLUGIN_URL . 'assets/admin.css', [], PI_VERSION);
    wp_enqueue_script('pi-admin', PI_PLUGIN_URL . 'assets/admin.js', [], PI_VERSION, true);
    wp_localize_script('pi-admin', 'PrinterInventory', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('pi_admin'),
        'pollMs' => 60000,
        'lowSupplyThreshold' => max(1, min(50, absint(get_option('pi_alert_supply', 15)))),
        'exportUrl' => wp_nonce_url(admin_url('admin-post.php?action=pi_export_csv'), 'pi_export_printers'),
        'labels' => [
            'confirmDelete' => pi_t('¿Eliminar esta impresora del inventario?', 'Delete this printer from the inventory?'),
            'saveError' => pi_t('No se pudo guardar la impresora.', 'The printer could not be saved.'),
            'networkError' => pi_t('No se pudo conectar con WordPress. Inténtalo de nuevo.', 'Could not connect to WordPress. Please try again.'),
        ],
        'language' => pi_language(),
        'i18n' => [
            'previous' => pi_t('Anterior', 'Previous'),
            'next' => pi_t('Siguiente', 'Next'),
            'perPage' => pi_t('Por página', 'Per page'),
            'showing' => pi_t('Mostrando', 'Showing'),
            'of' => pi_t('de', 'of'),
            'printers' => pi_t('impresoras', 'printers'),
            'printer' => pi_t('impresora', 'printer'),
            'online' => pi_t('En línea', 'Online'),
            'offline' => pi_t('Sin respuesta', 'Offline'),
            'warning' => pi_t('Aviso temporal', 'Temporary issue'),
            'pending' => pi_t('Pendiente', 'Pending'),
        ],
    ]);
}

function pi_enqueue_frontend_assets() {
    if (!is_singular()) {
        return;
    }
    $post = get_post();
    if ($post && has_shortcode($post->post_content, 'inventario_impresoras')) {
        pi_enqueue_directory_assets();
    }
}

function pi_enqueue_directory_assets() {
    wp_enqueue_style('pi-directory', PI_PLUGIN_URL . 'assets/directory.css', [], PI_VERSION);
    wp_enqueue_script('pi-directory', PI_PLUGIN_URL . 'assets/directory.js', [], PI_VERSION, true);
    wp_localize_script('pi-directory', 'PrinterDirectory', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('pi_admin'),
        'pollMs' => 60000,
        'networkError' => pi_t('No se pudo cargar el listado. Inténtalo de nuevo.', 'Could not load the directory. Please try again.'),
        'language' => pi_language(),
        'i18n' => [
            'previous' => pi_t('Anterior', 'Previous'), 'next' => pi_t('Siguiente', 'Next'),
            'perPage' => pi_t('Por página', 'Per page'), 'showing' => pi_t('Mostrando', 'Showing'),
            'of' => pi_t('de', 'of'), 'printers' => pi_t('impresoras', 'printers'),
            'printer' => pi_t('impresora', 'printer'), 'online' => pi_t('En línea', 'Online'),
            'offline' => pi_t('Sin respuesta', 'Offline'), 'warning' => pi_t('Aviso temporal', 'Temporary issue'),
            'pending' => pi_t('Pendiente', 'Pending'),
        ],
    ]);
}

function pi_frontend_shortcode() {
    pi_enqueue_directory_assets();
    return '<section id="pi-directory" class="pi-directory" aria-labelledby="pi-directory-title">'
        . '<header class="pid-header"><h2 id="pi-directory-title">' . esc_html(pi_t('Impresoras de red', 'Network printers')) . '</h2>'
        . '<label class="pid-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg><input id="pid-search" type="search" placeholder="' . esc_attr(pi_t('Buscar en todos los campos…', 'Search all fields…')) . '" autocomplete="off" aria-label="' . esc_attr(pi_t('Buscar en todos los campos', 'Search all fields')) . '" /></label></header>'
        . '<div class="pid-table-wrap"><table class="pid-table"><thead><tr>'
        . '<th><button type="button" data-sort="status">' . esc_html(pi_t('Estado', 'Status')) . ' <span></span></button></th>'
        . '<th><button type="button" data-sort="location">' . esc_html(pi_t('Ubicación', 'Location')) . ' <span></span></button></th>'
        . '<th><button type="button" data-sort="queue_name">' . esc_html(pi_t('Nombre de cola', 'Queue name')) . ' <span></span></button></th>'
        . '<th><button type="button" data-sort="ip">' . esc_html(pi_t('Dirección IP', 'IP address')) . ' <span></span></button></th>'
        . '</tr></thead><tbody id="pid-rows"><tr><td colspan="4" class="pid-empty">' . esc_html(pi_t('Cargando impresoras…', 'Loading printers…')) . '</td></tr></tbody></table></div>'
        . '<footer class="pid-footer"><span id="pid-count"></span><div class="pid-pagination"><label><span>' . esc_html(pi_t('Por página', 'Per page')) . '</span><select id="pid-page-size" aria-label="' . esc_attr(pi_t('Impresoras por página', 'Printers per page')) . '"><option>25</option><option>50</option><option>100</option></select></label><span id="pid-page-info" aria-live="polite"></span><button type="button" id="pid-prev" aria-label="' . esc_attr(pi_t('Página anterior', 'Previous page')) . '">' . esc_html(pi_t('Anterior', 'Previous')) . '</button><button type="button" id="pid-next" aria-label="' . esc_attr(pi_t('Página siguiente', 'Next page')) . '">' . esc_html(pi_t('Siguiente', 'Next')) . '</button></div><button type="button" id="pid-refresh" aria-label="' . esc_attr(pi_t('Actualizar listado', 'Refresh list')) . '">' . esc_html(pi_t('Actualizar', 'Refresh')) . '</button></footer>'
        . '<div class="pid-modal" id="pid-detail-modal" aria-hidden="true"><div class="pid-modal-backdrop" data-modal-close="1"></div><section class="pid-dialog" role="dialog" aria-modal="true" aria-labelledby="pid-dialog-title"><header class="pid-dialog-head"><div><p>' . esc_html(pi_t('FICHA DE IMPRESORA', 'PRINTER DETAILS')) . '</p><h3 id="pid-dialog-title">' . esc_html(pi_t('Detalles del dispositivo', 'Device details')) . '</h3></div><button type="button" class="pid-modal-close" data-modal-close="1" aria-label="' . esc_attr(pi_t('Cerrar', 'Close')) . '">×</button></header><div class="pid-dialog-content" id="pid-detail-content"></div></section></div>'
        . '</section>';
}

function pi_render_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div id="pi-app" class="pi-app">
        <header class="pi-topbar">
            <div class="pi-brand">
                <span class="pi-brand-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 8V3h12v5M6 18H4a2 2 0 0 1-2-2v-5a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/><path d="M18 11h.01"/></svg></span>
                <div><strong>OpenPrintDesk</strong><small><?php echo esc_html(pi_t('Panel de administración', 'Administration panel')); ?></small></div>
            </div>
                <div class="pi-topbar-right"><span class="pi-live-dot"></span><span><?php echo esc_html(pi_t('Supervisión programada', 'Scheduled monitoring')); ?></span><button class="pi-icon-button" id="pi-refresh" type="button" aria-label="<?php echo esc_attr(pi_t('Actualizar listado', 'Refresh list')); ?>" title="<?php echo esc_attr(pi_t('Actualizar', 'Refresh')); ?>"><svg viewBox="0 0 24 24"><path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.5 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.5-3"/></svg></button></div>
        </header>

        <main class="pi-main">
            <section class="pi-page-heading">
                <div><p class="pi-eyebrow"><?php echo esc_html(pi_t('INFRAESTRUCTURA', 'INFRASTRUCTURE')); ?></p><h1><?php echo esc_html(pi_t('Impresoras', 'Printers')); ?></h1><p class="pi-subtitle"><?php echo esc_html(pi_t('Inventario y estado de los dispositivos de impresión de la red.', 'Inventory and status of network printing devices.')); ?></p></div>
                <div class="pi-heading-actions"><button class="pi-secondary-button" id="pi-check-all" type="button"><?php echo esc_html(pi_t('Comprobar todo', 'Check all')); ?></button><a class="pi-secondary-button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=pi_export_csv'), 'pi_export_printers')); ?>"><?php echo esc_html(pi_t('Exportar CSV', 'Export CSV')); ?></a><label class="pi-secondary-button pi-import-button"><?php echo esc_html(pi_t('Importar CSV', 'Import CSV')); ?><input type="file" id="pi-import-file" accept=".csv,text/csv" hidden></label><button class="pi-primary-button" id="pi-add" type="button"><span aria-hidden="true">＋</span> <?php echo esc_html(pi_t('Añadir impresora', 'Add printer')); ?></button></div>
            </section>

            <section class="pi-stat-grid" aria-label="<?php echo esc_attr(pi_t('Resumen', 'Overview')); ?>">
                <article class="pi-stat-card"><span class="pi-stat-label"><?php echo esc_html(pi_t('Total de impresoras', 'Total printers')); ?></span><strong id="pi-total">—</strong><span class="pi-stat-foot"><?php echo esc_html(pi_t('En el inventario', 'In inventory')); ?></span><span class="pi-stat-icon pi-icon-blue">▤</span></article>
                <article class="pi-stat-card"><span class="pi-stat-label"><?php echo esc_html(pi_t('En línea', 'Online')); ?></span><strong id="pi-online">—</strong><span class="pi-stat-foot"><?php echo esc_html(pi_t('Responden a la comprobación', 'Respond to checks')); ?></span><span class="pi-stat-icon pi-icon-green">✓</span></article>
                <article class="pi-stat-card"><span class="pi-stat-label"><?php echo esc_html(pi_t('Avisos', 'Alerts')); ?></span><strong id="pi-alerts">—</strong><span class="pi-stat-foot"><?php echo esc_html(pi_t('Problemas de conexión o consumibles bajos', 'Connection issues or low supplies')); ?></span><span class="pi-stat-icon pi-icon-amber">!</span></article>
            </section>

            <section class="pi-list-card">
                <div class="pi-incident-panel"><div class="pi-incident-summary"><span class="pi-incident-icon">!</span><div><strong id="pi-incident-title"><?php echo esc_html(pi_t('Sin incidencias', 'No incidents')); ?></strong><small id="pi-incident-detail"><?php echo esc_html(pi_t('No hay impresoras con problemas de conexión ni consumibles bajos.', 'No printers have connection issues or low supplies.')); ?></small></div></div><div class="pi-incident-filters" role="group" aria-label="<?php echo esc_attr(pi_t('Filtrar inventario', 'Filter inventory')); ?>"><button type="button" class="is-active" data-filter="all"><?php echo esc_html(pi_t('Todas', 'All')); ?></button><button type="button" data-filter="problems"><?php echo esc_html(pi_t('Con problemas', 'With issues')); ?></button><button type="button" data-filter="supplies"><?php echo esc_html(pi_t('Consumibles bajos', 'Low supplies')); ?></button></div></div>
                <div class="pi-list-head"><div><h2><?php echo esc_html(pi_t('Inventario de red', 'Network inventory')); ?></h2><p><?php echo esc_html(pi_t('Selecciona una fila para consultar o editar la ficha.', 'Select a row to view or edit the record.')); ?></p></div><label class="pi-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg><input id="pi-search" type="search" placeholder="<?php echo esc_attr(pi_t('Buscar impresora…', 'Search printers…')); ?>" autocomplete="off"></label></div>
                <div class="pi-table-wrap"><table class="pi-table"><thead><tr><th><?php echo esc_html(pi_t('Estado', 'Status')); ?></th><th><?php echo esc_html(pi_t('Ubicación', 'Location')); ?></th><th><?php echo esc_html(pi_t('Nombre de cola', 'Queue name')); ?></th><th><?php echo esc_html(pi_t('Dirección IP', 'IP address')); ?></th><th aria-label="<?php echo esc_attr(pi_t('Abrir ficha', 'Open record')); ?>"></th></tr></thead><tbody id="pi-rows"><tr><td colspan="5" class="pi-loading"><?php echo esc_html(pi_t('Cargando inventario…', 'Loading inventory…')); ?></td></tr></tbody></table></div>
                <div class="pi-list-foot"><span id="pi-count">— <?php echo esc_html(pi_t('impresoras', 'printers')); ?></span><span><?php echo esc_html(pi_t('Frecuencia configurable por impresora o grupo', 'Monitoring interval can be set per printer or group')); ?></span></div>
                <div class="pi-pagination" id="pi-pagination"><label><span><?php echo esc_html(pi_t('Por página', 'Per page')); ?></span><select id="pi-page-size" aria-label="<?php echo esc_attr(pi_t('Impresoras por página', 'Printers per page')); ?>"><option>25</option><option>50</option><option>100</option></select></label><span id="pi-page-info" aria-live="polite"></span><button type="button" id="pi-prev" aria-label="<?php echo esc_attr(pi_t('Página anterior', 'Previous page')); ?>"><?php echo esc_html(pi_t('Anterior', 'Previous')); ?></button><button type="button" id="pi-next" aria-label="<?php echo esc_attr(pi_t('Página siguiente', 'Next page')); ?>"><?php echo esc_html(pi_t('Siguiente', 'Next')); ?></button></div>
            </section>
            <p class="pi-caption"><?php echo esc_html(pi_t('Los datos detectados por SNMP o IPP son sugerencias editables. La lectura automática no sobrescribe la ficha.', 'Data detected via SNMP or IPP is editable and will not overwrite the record automatically.')); ?></p>
        </main>

        <div class="pi-modal" id="pi-modal" aria-hidden="true">
            <div class="pi-modal-backdrop" data-close="1"></div>
            <section class="pi-dialog" role="dialog" aria-modal="true" aria-labelledby="pi-dialog-title" tabindex="-1">
                <header class="pi-dialog-head"><div><p class="pi-eyebrow" id="pi-modal-eyebrow"><?php echo esc_html(pi_t('NUEVO DISPOSITIVO', 'NEW DEVICE')); ?></p><h2 id="pi-dialog-title"><?php echo esc_html(pi_t('Añadir impresora', 'Add printer')); ?></h2><p class="pi-dialog-subtitle" id="pi-dialog-subtitle"><?php echo esc_html(pi_t('Introduce la IP para detectar datos o completa la ficha manualmente.', 'Enter an IP to detect data or fill in the record manually.')); ?></p></div><button class="pi-icon-button" type="button" data-close="1" aria-label="<?php echo esc_attr(pi_t('Cerrar', 'Close')); ?>">×</button></header>
                <div class="pi-detect-box" id="pi-detect-box"><label for="pi-detect-ip"><?php echo esc_html(pi_t('Detección automática', 'Automatic detection')); ?> <span><?php echo esc_html(pi_t('Opcional', 'Optional')); ?></span></label><div class="pi-detect-row"><input id="pi-detect-ip" type="text" inputmode="decimal" placeholder="10.0.0.25"><input id="pi-community" type="password" value="public" aria-label="<?php echo esc_attr(pi_t('Comunidad SNMP de lectura', 'SNMP read community')); ?>" placeholder="<?php echo esc_attr(pi_t('Comunidad de lectura', 'Read-only community')); ?>"><button class="pi-secondary-button" type="button" id="pi-probe"><?php echo esc_html(pi_t('Detectar', 'Detect')); ?></button></div><small><?php echo esc_html(pi_t('Prueba SNMP v2c y v1 con la comunidad de lectura indicada, y después IPP si está disponible.', 'Tries SNMP v2c and v1 with the supplied read community, then IPP if available.')); ?></small><div class="pi-probe-result" id="pi-probe-result" aria-live="polite"></div></div>
                <section class="pi-live-panel" id="pi-live-panel" hidden aria-live="polite"></section>
                <form id="pi-form">
                    <input type="hidden" name="id" id="pi-id"><input type="hidden" name="snmp_version" id="pi-snmp-version" value="manual">
                    <div class="pi-form-grid">
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Grupo de monitorización', 'Monitoring group')); ?></span><input name="monitor_group" id="pi-monitor-group" placeholder="<?php echo esc_attr(pi_t('Ej. Planta 1', 'e.g. Floor 1')); ?>"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Intervalo individual', 'Individual interval')); ?></span><select name="check_interval" id="pi-check-interval"><option value="0"><?php echo esc_html(pi_t('Heredar intervalo del grupo', 'Inherit group interval')); ?></option><option value="5"><?php echo esc_html(pi_t('Cada 5 minutos', 'Every 5 minutes')); ?></option><option value="10"><?php echo esc_html(pi_t('Cada 10 minutos', 'Every 10 minutes')); ?></option><option value="15"><?php echo esc_html(pi_t('Cada 15 minutos', 'Every 15 minutes')); ?></option><option value="30"><?php echo esc_html(pi_t('Cada 30 minutos', 'Every 30 minutes')); ?></option><option value="60"><?php echo esc_html(pi_t('Cada 60 minutos', 'Every 60 minutes')); ?></option></select></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Ubicación', 'Location')); ?></span><input name="location" id="pi-location" placeholder="<?php echo esc_attr(pi_t('Ej. Planta 2 · Administración', 'e.g. Floor 2 · Administration')); ?>"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Nombre de cola', 'Queue name')); ?> <b>*</b></span><input name="queue_name" id="pi-queue" required placeholder="<?php echo esc_attr(pi_t('Ej. Impresora-Recepción', 'e.g. Printer-Reception')); ?>"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Dirección IP', 'IP address')); ?> <b>*</b></span><input name="ip" id="pi-ip" required inputmode="decimal" placeholder="10.0.0.25"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Dirección MAC', 'MAC address')); ?></span><input name="mac" id="pi-mac" placeholder="00:11:22:33:44:55"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Fabricante / modelo', 'Manufacturer / model')); ?></span><input name="model" id="pi-model" placeholder="<?php echo esc_attr(pi_t('Marca y modelo', 'Make and model')); ?>"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Número de serie', 'Serial number')); ?></span><input name="serial_number" id="pi-serial" placeholder="<?php echo esc_attr(pi_t('Número de serie', 'Serial number')); ?>"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Usuario de administración', 'Administrator username')); ?></span><input name="admin_user" id="pi-admin-user" autocomplete="off"></label>
                        <label class="pi-field"><span><?php echo esc_html(pi_t('Contraseña de administración', 'Administrator password')); ?></span><span class="pi-password-wrap"><input name="admin_password" id="pi-admin-password" type="password" autocomplete="new-password" placeholder="<?php echo esc_attr(pi_t('Sin cambios', 'No changes')); ?>" data-existing=""><button type="button" class="pi-reveal" id="pi-reveal" aria-label="<?php echo esc_attr(pi_t('Mostrar contraseña', 'Show password')); ?>">◉</button></span><small id="pi-password-hint"><?php echo esc_html(pi_t('Se guardará cifrada en la base de datos.', 'It will be encrypted in the database.')); ?></small></label>
                        <label class="pi-field pi-field-wide"><span><?php echo esc_html(pi_t('Observaciones', 'Notes')); ?></span><textarea name="notes" id="pi-notes" rows="3" placeholder="<?php echo esc_attr(pi_t('Notas visibles en la ficha de la impresora', 'Notes shown in the printer record')); ?>"></textarea></label>
                    </div>
                    <div class="pi-detail-meta" id="pi-detail-meta"></div>
                    <div class="pi-modal-tools"><button type="button" class="pi-secondary-button" id="pi-check-selected"><?php echo esc_html(pi_t('Comprobar ahora', 'Check now')); ?></button></div>
                    <footer class="pi-dialog-actions"><button class="pi-danger-text" type="button" id="pi-delete" hidden><?php echo esc_html(pi_t('Eliminar impresora', 'Delete printer')); ?></button><span class="pi-actions-spacer"></span><button class="pi-secondary-button" type="button" data-close="1"><?php echo esc_html(pi_t('Cancelar', 'Cancel')); ?></button><button class="pi-primary-button" type="submit" id="pi-save"><?php echo esc_html(pi_t('Guardar impresora', 'Save printer')); ?></button></footer>
                </form>
            </section>
        </div>
        <div class="pi-toast" id="pi-toast" role="status" aria-live="polite"></div>
    </div>
    <?php
}

function pi_render_settings_page() {
    if (!current_user_can('manage_options')) return;
    $enabled = (bool) get_option('pi_alerts_enabled', false);
    $recipient = get_option('pi_alert_email', get_option('admin_email'));
    $threshold = absint(get_option('pi_alert_failures', 2));
    $supply = absint(get_option('pi_alert_supply', 15));
    $default_interval = absint(get_option('pi_default_interval', 5));
    $language = get_option('pi_language', 'auto');
    $groups = get_option('pi_group_intervals', []);
    $group_lines = '';
    if (is_array($groups)) foreach ($groups as $group => $minutes) $group_lines .= $group . ' = ' . $minutes . "\n";
    ?>
    <div class="wrap"><h1><?php echo esc_html(pi_t('Ajustes del inventario de impresoras', 'Printer inventory settings')); ?></h1>
    <?php if (!empty($_GET['updated'])) : ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html(pi_t('Ajustes guardados.', 'Settings saved.')); ?></p></div><?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="pi_save_settings"><?php wp_nonce_field('pi_save_settings'); ?>
      <table class="form-table"><tr><th scope="row"><label for="pi-language"><?php echo esc_html(pi_t('Idioma del plugin', 'Plugin language')); ?></label></th><td><select id="pi-language" name="language"><option value="auto" <?php selected($language, 'auto'); ?>><?php echo esc_html(pi_t('Automático (idioma de WordPress)', 'Automatic (WordPress language)')); ?></option><option value="es" <?php selected($language, 'es'); ?>>Castellano</option><option value="en" <?php selected($language, 'en'); ?>>English</option></select><p class="description"><?php echo esc_html(pi_t('Define el idioma predeterminado para todos los usuarios del plugin.', 'Sets the default language for all plugin users.')); ?></p></td></tr>
      <tr><th scope="row"><?php echo esc_html(pi_t('Alertas por correo', 'Email alerts')); ?></th><td><label><input type="checkbox" name="alerts_enabled" value="1" <?php checked($enabled); ?>> <?php echo esc_html(pi_t('Activar avisos de impresora sin respuesta y consumibles bajos', 'Notify when a printer is offline or supplies are low')); ?></label></td></tr>
      <tr><th scope="row"><label for="pi-alert-email"><?php echo esc_html(pi_t('Destinatario', 'Recipient')); ?></label></th><td><input class="regular-text" type="email" id="pi-alert-email" name="alert_email" value="<?php echo esc_attr($recipient); ?>"><p class="description"><?php echo esc_html(pi_t('Por defecto se usa el correo de administración de WordPress.', 'By default, the WordPress admin email is used.')); ?></p></td></tr>
      <tr><th scope="row"><label for="pi-alert-failures"><?php echo esc_html(pi_t('Fallos consecutivos', 'Consecutive failures')); ?></label></th><td><input type="number" min="1" max="10" id="pi-alert-failures" name="alert_failures" value="<?php echo esc_attr($threshold); ?>"> <span class="description"><?php echo esc_html(pi_t('Antes de marcar una impresora como sin respuesta (1–10).', 'Before marking a printer offline (1–10).')); ?></span></td></tr>
      <tr><th scope="row"><label for="pi-alert-supply"><?php echo esc_html(pi_t('Umbral de consumible', 'Supply threshold')); ?></label></th><td><input type="number" min="1" max="50" id="pi-alert-supply" name="alert_supply" value="<?php echo esc_attr($supply); ?>">% <span class="description"><?php echo esc_html(pi_t('Avisar cuando el nivel sea igual o inferior (1–50%).', 'Alert when the level is at or below this value (1–50%).')); ?></span></td></tr>
      <tr><th scope="row"><label for="pi-default-interval"><?php echo esc_html(pi_t('Intervalo predeterminado', 'Default interval')); ?></label></th><td><select id="pi-default-interval" name="default_interval"><?php foreach ([5,10,15,30,60] as $minutes) : ?><option value="<?php echo esc_attr($minutes); ?>" <?php selected($default_interval, $minutes); ?>><?php echo esc_html(sprintf(pi_t('Cada %d minutos', 'Every %d minutes'), $minutes)); ?></option><?php endforeach; ?></select><p class="description"><?php echo esc_html(pi_t('Se aplica si la impresora no tiene intervalo propio ni su grupo tiene uno.', 'Used when the printer and its group have no custom interval.')); ?></p></td></tr>
      <tr><th scope="row"><label for="pi-group-intervals"><?php echo esc_html(pi_t('Intervalos por grupo', 'Intervals by group')); ?></label></th><td><textarea class="large-text code" rows="5" id="pi-group-intervals" name="group_intervals"><?php echo esc_textarea(trim($group_lines)); ?></textarea><p class="description"><?php echo esc_html(pi_t('Una línea por grupo con el formato', 'One line per group in this format')); ?> <code>Planta 1 = 10</code>. <?php echo esc_html(pi_t('El nombre debe coincidir con el grupo indicado en la ficha. Valores: 5, 10, 15, 30 o 60 minutos.', 'The name must match the group in the printer record. Values: 5, 10, 15, 30, or 60 minutes.')); ?></p></td></tr></table>
      <?php submit_button(pi_t('Guardar ajustes', 'Save settings')); ?>
    </form><p><?php echo esc_html(pi_t('Una comprobación fallida aislada se mostrará como aviso temporal. El correo está desactivado inicialmente.', 'A single failed check is shown as a temporary issue. Email alerts are off by default.')); ?></p></div>
    <?php
}

function pi_save_settings() {
    if (!current_user_can('manage_options')) wp_die('No tienes permisos.');
    check_admin_referer('pi_save_settings');
    update_option('pi_alerts_enabled', !empty($_POST['alerts_enabled']));
    $language = sanitize_key(wp_unslash($_POST['language'] ?? 'auto'));
    update_option('pi_language', in_array($language, ['auto', 'es', 'en'], true) ? $language : 'auto');
    $email = sanitize_email(wp_unslash($_POST['alert_email'] ?? ''));
    update_option('pi_alert_email', is_email($email) ? $email : get_option('admin_email'));
    update_option('pi_alert_failures', max(1, min(10, absint($_POST['alert_failures'] ?? 2))));
    update_option('pi_alert_supply', max(1, min(50, absint($_POST['alert_supply'] ?? 15))));
    $allowed_intervals = [5, 10, 15, 30, 60];
    $default_interval = absint($_POST['default_interval'] ?? 5);
    update_option('pi_default_interval', in_array($default_interval, $allowed_intervals, true) ? $default_interval : 5);
    $groups = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) wp_unslash($_POST['group_intervals'] ?? '')) as $line) {
        if (strpos($line, '=') === false) continue;
        [$name, $minutes] = array_map('trim', explode('=', $line, 2));
        $minutes = absint($minutes);
        if ($name !== '' && in_array($minutes, $allowed_intervals, true)) $groups[sanitize_text_field($name)] = $minutes;
    }
    update_option('pi_group_intervals', $groups);
    wp_safe_redirect(add_query_arg(['page' => 'inventario-impresoras-ajustes', 'updated' => '1'], admin_url('admin.php')));
    exit;
}

function pi_export_csv() {
    if (!current_user_can('manage_options')) wp_die('No tienes permisos.');
    check_admin_referer('pi_export_printers');
    global $wpdb;
    $rows = $wpdb->get_results('SELECT location, queue_name, ip, mac, admin_user, model, serial_number, notes, monitor_group, check_interval FROM ' . pi_table_name() . ' ORDER BY location, queue_name', ARRAY_A);
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventario-impresoras.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['location','queue_name','ip','mac','admin_user','model','serial_number','notes','monitor_group','check_interval'], ';');
    foreach ($rows as $row) {
        $safe = array_map(function ($value) {
            $value = (string) $value;
            return preg_match('/^[=+@\-\t\r]/', $value) ? "'" . $value : $value;
        }, array_values($row));
        fputcsv($out, $safe, ';');
    }
    fclose($out);
    exit;
}

function pi_ajax_import_csv() {
    pi_ajax_guard();
    if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) wp_send_json_error(['message' => __('Selecciona un archivo CSV válido.', 'inventario-impresoras')], 400);
    if ((int) $_FILES['file']['size'] > 2 * 1024 * 1024) wp_send_json_error(['message' => __('El CSV supera el límite de 2 MB.', 'inventario-impresoras')], 400);
    $handle = fopen($_FILES['file']['tmp_name'], 'r');
    if (!$handle) wp_send_json_error(['message' => __('No se pudo leer el CSV.', 'inventario-impresoras')], 400);
    $first = fgets($handle);
    rewind($handle);
    $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
    $headers = fgetcsv($handle, 0, $delimiter);
    if (!$headers) { fclose($handle); wp_send_json_error(['message' => __('El CSV está vacío.', 'inventario-impresoras')], 400); }
    $headers = array_map(function ($v) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $v))); }, $headers);
    $map = ['location'=>'location','ubicacion'=>'location','ubicación'=>'location','queue_name'=>'queue_name','nombre cola'=>'queue_name','nombre de cola'=>'queue_name','ip'=>'ip','mac'=>'mac','admin_user'=>'admin_user','usuario'=>'admin_user','model'=>'model','modelo'=>'model','serial_number'=>'serial_number','sn'=>'serial_number','notes'=>'notes','observaciones'=>'notes','monitor_group'=>'monitor_group','grupo'=>'monitor_group','check_interval'=>'check_interval','intervalo'=>'check_interval'];
    $columns = [];
    foreach ($headers as $i => $header) if (isset($map[$header])) $columns[$i] = $map[$header];
    if (!in_array('queue_name', $columns, true) || !in_array('ip', $columns, true)) { fclose($handle); wp_send_json_error(['message' => __('El CSV debe incluir las columnas queue_name y ip (o Nombre de cola e IP).', 'inventario-impresoras')], 400); }
    global $wpdb;
    $table = pi_table_name(); $added = 0; $skipped = 0; $processed = 0; $now = current_time('mysql');
    while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (++$processed > 500) { $skipped++; break; }
        $record = array_fill_keys(array_values($map), '');
        foreach ($columns as $i => $field) $record[$field] = sanitize_text_field($values[$i] ?? '');
        $ip = pi_valid_ip($record['ip']);
        if (!$ip || trim($record['queue_name']) === '' || $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE ip = %s", $ip))) { $skipped++; continue; }
        $interval = absint($record['check_interval']);
        if (!in_array($interval, [0,5,10,15,30,60], true)) $interval = 0;
        $ok = $wpdb->insert($table, ['location'=>$record['location'],'queue_name'=>$record['queue_name'],'ip'=>$ip,'mac'=>$record['mac'],'admin_user'=>$record['admin_user'],'admin_password'=>'','model'=>$record['model'],'serial_number'=>$record['serial_number'],'notes'=>$record['notes'],'monitor_group'=>$record['monitor_group'],'check_interval'=>$interval,'custom_data'=>wp_json_encode([]),'snmp_version'=>'manual','snmp_community'=>'','status'=>'unknown','status_message'=>__('Importada desde CSV · alta manual','inventario-impresoras'),'last_check'=>null,'fail_count'=>0,'alert_state'=>wp_json_encode([]),'snmp_data'=>wp_json_encode([]),'created_at'=>$now,'updated_at'=>$now]);
        if ($ok) $added++; else $skipped++;
    }
    fclose($handle);
    wp_send_json_success(['added'=>$added,'skipped'=>$skipped,'message'=>sprintf(__('Importación completada: %1$d añadidas y %2$d omitidas.', 'inventario-impresoras'), $added, $skipped)]);
}

function pi_ajax_guard() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('No tienes permisos para administrar impresoras.', 'inventario-impresoras')], 403);
    }
    check_ajax_referer('pi_admin', 'nonce');
}

function pi_ajax_list() {
    pi_ajax_guard();
    global $wpdb;
    $rows = $wpdb->get_results('SELECT id, location, queue_name, ip, mac, admin_user, admin_password, model, serial_number, notes, monitor_group, check_interval, snmp_version, snmp_community, status, status_message, last_check, fail_count, snmp_data, created_at, updated_at FROM ' . pi_table_name() . ' ORDER BY location, queue_name', ARRAY_A);
    foreach ($rows as &$row) {
        $row['status_message'] = pi_translate_status_message($row['status_message']);
        $row['has_password'] = !empty($row['admin_password']);
        $row['snmp_configured'] = !empty($row['snmp_community']) && $row['snmp_version'] !== 'manual';
        $row['snmp_data'] = json_decode($row['snmp_data'], true) ?: [];
        unset($row['snmp_data']['vendor_fields'], $row['snmp_data']['sys_object_id']);
        unset($row['admin_password'], $row['snmp_community']);
    }
    wp_send_json_success($rows);
}

function pi_ajax_directory() {
    if (is_user_logged_in()) {
        check_ajax_referer('pi_admin', 'nonce');
    }
    global $wpdb;
    $fields = 'id, location, queue_name, ip, mac, model, serial_number, notes, snmp_version, status, status_message, last_check, snmp_data, admin_user, admin_password';
    $rows = $wpdb->get_results('SELECT ' . $fields . ' FROM ' . pi_table_name() . ' ORDER BY location, queue_name', ARRAY_A);
    foreach ($rows as &$row) {
        $row['status_message'] = pi_translate_status_message($row['status_message']);
        $row['has_password'] = !empty($row['admin_password']);
        unset($row['admin_password']);
        $row['snmp_data'] = json_decode($row['snmp_data'], true) ?: [];
        unset($row['snmp_data']['vendor_fields'], $row['snmp_data']['sys_object_id']);
    }
    wp_send_json_success($rows);
}

function pi_valid_ip($ip) {
    $ip = trim((string) $ip);
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : false;
}

function pi_snmp_read($ip, $community, $version) {
    if (!class_exists('SNMP')) {
        return new WP_Error('snmp_unavailable', __('La extensión SNMP no está activa en el PHP de WordPress.', 'inventario-impresoras'));
    }
    $snmp_version = $version === 'v1' ? SNMP::VERSION_1 : SNMP::VERSION_2c;
    try {
        $session = new SNMP($snmp_version, $ip, $community, 900000, 0);
        $session->valueretrieval = defined('SNMP_VALUE_PLAIN') ? SNMP_VALUE_PLAIN : 0;
        $session->quick_print = true;
        $oids = [
            'description' => '1.3.6.1.2.1.1.1.0',
            'system_name' => '1.3.6.1.2.1.1.5.0',
            'location' => '1.3.6.1.2.1.1.6.0',
            'printer_name' => '1.3.6.1.2.1.43.5.1.1.16.1',
            'serial_number' => '1.3.6.1.2.1.43.5.1.1.17.1',
            'mac' => '1.3.6.1.2.1.2.2.1.6.1',
            'printer_status' => '1.3.6.1.2.1.25.3.5.1.1.1',
            'printer_errors' => '1.3.6.1.2.1.25.3.5.1.2.1',
        ];
        $found = [];
        $description = @$session->get($oids['description']);
        if ($description === false || $description === null || $description === '') {
            @$session->close();
            return new WP_Error('snmp_no_data', __('El equipo no respondió a la consulta SNMP. Puedes completar la ficha manualmente.', 'inventario-impresoras'));
        }
        $found['description'] = trim((string) $description);
        unset($oids['description']);
        foreach ($oids as $key => $oid) {
            $value = @$session->get($oid);
            if ($value !== false && $value !== null && $value !== '') {
                $found[$key] = is_string($value) ? trim($value) : $value;
            }
        }
        if (empty($found['description']) && empty($found['printer_name']) && empty($found['system_name'])) {
            @$session->close();
            return new WP_Error('snmp_no_data', __('El equipo no devolvió datos identificativos con esta versión/comunidad.', 'inventario-impresoras'));
        }
        if (!empty($found['mac']) && preg_match('/[^\x20-\x7E]/', $found['mac'])) {
            $found['mac'] = strtoupper(implode(':', str_split(bin2hex($found['mac']), 2)));
        }
        $found['status_text'] = pi_status_text(isset($found['printer_status']) ? (string) $found['printer_status'] : '');
        $found['consumables'] = pi_snmp_consumables($session);
        $found['method'] = 'snmp_' . $version;
        @$session->close();
        return $found;
    } catch (Throwable $e) {
        return new WP_Error('snmp_error', $e->getMessage());
    }
}

function pi_snmp_consumables($session) {
    if (!method_exists($session, 'walk')) {
        return [];
    }
    $raw = @$session->walk('1.3.6.1.2.1.43.11.1.1', true);
    if (!is_array($raw)) {
        return [];
    }
    $rows = [];
    foreach ($raw as $suffix => $value) {
        $suffix = preg_replace('/^\.?(?:1\.3\.6\.1\.2\.1\.43\.11\.1\.1\.)/', '', (string) $suffix);
        $parts = array_values(array_filter(explode('.', trim($suffix, '.')), 'strlen'));
        if (count($parts) < 2 || !ctype_digit((string) $parts[0])) {
            continue;
        }
        $column = (int) $parts[0];
        $index = implode('.', array_slice($parts, 1));
        if (in_array($column, [6, 8, 9], true)) {
            $rows[$index][$column] = is_string($value) ? trim($value) : $value;
        }
    }
    $supplies = [];
    foreach ($rows as $item) {
        $name = isset($item[6]) ? trim((string) $item[6]) : '';
        if ($name === '') {
            continue;
        }
        $max = isset($item[8]) ? (int) $item[8] : 0;
        $level = isset($item[9]) ? (int) $item[9] : null;
        $percent = ($level !== null && $level >= 0 && $max > 0) ? (int) round(100 * $level / $max) : null;
        $supplies[] = ['name' => $name, 'max' => $max, 'level' => $level, 'percent' => $percent];
    }
    return $supplies;
}

function pi_ipp_attribute($tag, $name, $value) {
    return chr($tag) . pack('n', strlen($name)) . $name . pack('n', strlen($value)) . $value;
}

function pi_ipp_read($ip) {
    $requested = ['printer-name', 'printer-make-and-model', 'printer-serial-number', 'printer-state', 'printer-state-reasons', 'printer-location'];
    $attrs = pi_ipp_attribute(0x47, 'attributes-charset', 'utf-8') . pi_ipp_attribute(0x48, 'attributes-natural-language', 'en') . pi_ipp_attribute(0x45, 'printer-uri', 'ipp://' . $ip . '/ipp/print');
    $first = true;
    foreach ($requested as $attribute) {
        $attrs .= pi_ipp_attribute(0x44, $first ? 'requested-attributes' : '', $attribute);
        $first = false;
    }
    $body = chr(2) . chr(0) . pack('nN', 0x000B, 1) . chr(0x01) . $attrs . chr(0x03);
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client('tcp://' . $ip . ':631', $errno, $errstr, 1.5, STREAM_CLIENT_CONNECT);
    if (!$socket) {
        return new WP_Error('ipp_unavailable', __('IPP no está disponible en este equipo.', 'inventario-impresoras'));
    }
    stream_set_timeout($socket, 2);
    $request = "POST /ipp/print HTTP/1.1\r\nHost: {$ip}\r\nContent-Type: application/ipp\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body;
    fwrite($socket, $request);
    $response = stream_get_contents($socket);
    fclose($socket);
    if (!is_string($response) || $response === '') {
        return new WP_Error('ipp_no_response', __('IPP no respondió a la consulta.', 'inventario-impresoras'));
    }
    $split = strpos($response, "\r\n\r\n");
    if ($split === false || strpos(substr($response, 0, $split), ' 200 ') === false) {
        return new WP_Error('ipp_bad_response', __('IPP no devolvió una respuesta válida.', 'inventario-impresoras'));
    }
    $packet = substr($response, $split + 4);
    if (strlen($packet) < 9) {
        return new WP_Error('ipp_bad_packet', __('La respuesta IPP estaba incompleta.', 'inventario-impresoras'));
    }
    $status = unpack('n', substr($packet, 2, 2))[1];
    if ($status > 1) {
        return new WP_Error('ipp_status', __('La impresora rechazó la consulta IPP.', 'inventario-impresoras'));
    }
    $position = 8;
    $last_name = '';
    $found = [];
    while ($position < strlen($packet)) {
        $tag = ord($packet[$position++]);
        if ($tag === 0x03) {
            break;
        }
        if ($tag <= 0x0F) {
            continue;
        }
        if ($position + 2 > strlen($packet)) {
            break;
        }
        $name_len = unpack('n', substr($packet, $position, 2))[1];
        $position += 2;
        $name = $name_len ? substr($packet, $position, $name_len) : $last_name;
        $position += $name_len;
        if ($position + 2 > strlen($packet)) {
            break;
        }
        $value_len = unpack('n', substr($packet, $position, 2))[1];
        $position += 2;
        $value = substr($packet, $position, $value_len);
        $position += $value_len;
        $last_name = $name;
        if ($name !== '' && in_array($name, $requested, true)) {
            if ($tag === 0x21 && strlen($value) === 4) {
                $value = (string) unpack('N', $value)[1];
            }
            $found[$name] = $value;
        }
    }
    if (!$found) {
        return new WP_Error('ipp_no_data', __('IPP respondió, pero no publicó atributos de identificación.', 'inventario-impresoras'));
    }
    $found['description'] = $found['printer-make-and-model'] ?? '';
    $found['printer_name'] = $found['printer-name'] ?? '';
    $found['serial_number'] = $found['printer-serial-number'] ?? '';
    $found['location'] = $found['printer-location'] ?? '';
    $found['status_text'] = $found['printer-state-reasons'] ?? ($found['printer-state'] ?? '');
    $found['method'] = 'ipp';
    return $found;
}

function pi_status_text($value) {
    $labels = [
        '1' => __('Desconocido', 'inventario-impresoras'),
        '2' => __('Otro estado', 'inventario-impresoras'),
        '3' => __('En espera', 'inventario-impresoras'),
        '4' => __('Imprimiendo', 'inventario-impresoras'),
        '5' => __('Calentando', 'inventario-impresoras'),
    ];
    return $labels[$value] ?? '';
}

function pi_probe_device($ip, $community) {
    $errors = [];
    $snmp_unavailable = false;
    foreach (['v2c', 'v1'] as $version) {
        $result = pi_snmp_read($ip, $community, $version);
        if (!is_wp_error($result)) {
            $result['snmp_version'] = $version;
            return $result;
        }
        $errors[] = $result->get_error_message();
        if ($result->get_error_code() === 'snmp_unavailable') {
            $snmp_unavailable = true;
            break;
        }
    }
    $ipp = pi_ipp_read($ip);
    if (!is_wp_error($ipp)) {
        $ipp['snmp_version'] = 'ipp';
        return $ipp;
    }
    if ($snmp_unavailable) {
        $reason = __('SNMP no está disponible porque falta activar la extensión en el PHP de WordPress. La consulta IPP tampoco devolvió datos.', 'inventario-impresoras');
    } else {
        $reason = implode(' ', array_unique($errors)) . ' ' . __('La consulta IPP tampoco devolvió datos.', 'inventario-impresoras');
    }
    return new WP_Error('probe_failed', __('No se obtuvieron datos automáticamente. ', 'inventario-impresoras') . trim($reason));
}

function pi_ajax_probe() {
    pi_ajax_guard();
    $ip = pi_valid_ip(isset($_POST['ip']) ? wp_unslash($_POST['ip']) : '');
    if (!$ip) {
        wp_send_json_error(['message' => __('Introduce una dirección IPv4 válida.', 'inventario-impresoras')], 400);
    }
    $community = isset($_POST['community']) ? sanitize_text_field(wp_unslash($_POST['community'])) : 'public';
    if ($community === '') {
        $community = 'public';
    }
    $result = pi_probe_device($ip, $community);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message(), 'manual' => true]);
    }
    wp_send_json_success($result);
}

function pi_encrypt_secret($plain) {
    if ($plain === '') {
        return '';
    }
    if (!function_exists('openssl_encrypt')) {
        return new WP_Error('crypto_unavailable', __('OpenSSL no está disponible; no se guardará el secreto en texto plano.', 'inventario-impresoras'));
    }
    $key = hash('sha256', wp_salt('auth'), true);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return new WP_Error('crypto_failed', __('No se pudo cifrar el secreto.', 'inventario-impresoras'));
    }
    $mac = hash_hmac('sha256', $iv . $cipher, $key, true);
    return base64_encode($iv . $mac . $cipher);
}

function pi_decrypt_secret($encoded) {
    if (!$encoded || !function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 49) {
        return '';
    }
    $iv = substr($raw, 0, 16);
    $mac = substr($raw, 16, 32);
    $cipher = substr($raw, 48);
    $key = hash('sha256', wp_salt('auth'), true);
    if (!hash_equals($mac, hash_hmac('sha256', $iv . $cipher, $key, true))) {
        return '';
    }
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}

function pi_ajax_save() {
    pi_ajax_guard();
    global $wpdb;
    $table = pi_table_name();
    $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
    $ip = pi_valid_ip(isset($_POST['ip']) ? wp_unslash($_POST['ip']) : '');
    $queue = sanitize_text_field(wp_unslash($_POST['queue_name'] ?? ''));
    if (!$ip || $queue === '') {
        wp_send_json_error(['message' => __('La dirección IP y el nombre de cola son obligatorios.', 'inventario-impresoras')], 400);
    }
    $existing = $id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A) : null;
    $password = isset($_POST['admin_password']) ? (string) wp_unslash($_POST['admin_password']) : '';
    $community = isset($_POST['community']) ? sanitize_text_field(wp_unslash($_POST['community'])) : '';
    $encrypted_password = $existing ? $existing['admin_password'] : '';
    if ($password !== '') {
        $encrypted_password = pi_encrypt_secret($password);
        if (is_wp_error($encrypted_password)) {
            wp_send_json_error(['message' => $encrypted_password->get_error_message()], 500);
        }
    }
    $encrypted_community = $existing ? $existing['snmp_community'] : '';
    if ($community !== '') {
        $encrypted_community = pi_encrypt_secret($community);
        if (is_wp_error($encrypted_community)) {
            wp_send_json_error(['message' => $encrypted_community->get_error_message()], 500);
        }
    }
    $version = sanitize_key(wp_unslash($_POST['snmp_version'] ?? 'manual'));
    if (!in_array($version, ['v1', 'v2c', 'ipp', 'manual'], true)) {
        $version = 'manual';
    }
    $now = current_time('mysql');
    $data = [
        'location' => sanitize_text_field(wp_unslash($_POST['location'] ?? '')),
        'queue_name' => $queue,
        'ip' => $ip,
        'mac' => sanitize_text_field(wp_unslash($_POST['mac'] ?? '')),
        'admin_user' => sanitize_text_field(wp_unslash($_POST['admin_user'] ?? '')),
        'admin_password' => $encrypted_password,
        'model' => sanitize_text_field(wp_unslash($_POST['model'] ?? '')),
        'serial_number' => sanitize_text_field(wp_unslash($_POST['serial_number'] ?? '')),
        'notes' => sanitize_textarea_field(wp_unslash($_POST['notes'] ?? '')),
        'monitor_group' => sanitize_text_field(wp_unslash($_POST['monitor_group'] ?? '')),
        'check_interval' => in_array(absint($_POST['check_interval'] ?? 0), [0,5,10,15,30,60], true) ? absint($_POST['check_interval'] ?? 0) : 0,
        'snmp_version' => $version,
        'snmp_community' => $encrypted_community,
        'updated_at' => $now,
    ];
    if ($existing) {
        $ok = $wpdb->update($table, $data, ['id' => $id]);
    } else {
        $data['status'] = 'unknown';
        $data['status_message'] = $version === 'manual' ? __('Alta manual', 'inventario-impresoras') : __('Pendiente de comprobación', 'inventario-impresoras');
        $data['fail_count'] = 0;
        $data['alert_state'] = wp_json_encode([]);
        $data['snmp_data'] = wp_json_encode([]);
        $data['created_at'] = $now;
        $ok = $wpdb->insert($table, $data);
        $id = (int) $wpdb->insert_id;
    }
    if ($ok === false) {
        wp_send_json_error(['message' => $wpdb->last_error ?: __('No se pudo guardar la impresora.', 'inventario-impresoras')], 500);
    }
    pi_check_printer($id);
    wp_send_json_success(['id' => $id, 'message' => __('Impresora guardada.', 'inventario-impresoras')]);
}

function pi_ajax_delete() {
    pi_ajax_guard();
    global $wpdb;
    $id = absint($_POST['id'] ?? 0);
    $wpdb->delete(pi_table_name(), ['id' => $id], ['%d']);
    wp_send_json_success(['message' => __('Impresora eliminada.', 'inventario-impresoras')]);
}

function pi_ajax_reveal() {
    $field = sanitize_key(wp_unslash($_POST['field'] ?? ''));
    if (current_user_can('manage_options')) {
        check_ajax_referer('pi_admin', 'nonce');
    } elseif ($field !== 'admin_password') {
        wp_send_json_error(['message' => __('No tienes permisos para revelar este secreto.', 'inventario-impresoras')], 403);
    }
    global $wpdb;
    $id = absint($_POST['id'] ?? 0);
    if (!in_array($field, ['admin_password', 'snmp_community'], true)) {
        wp_send_json_error(['message' => __('Campo no válido.', 'inventario-impresoras')], 400);
    }
    $column = $field === 'admin_password' ? 'admin_password' : 'snmp_community';
    $encoded = $wpdb->get_var($wpdb->prepare('SELECT ' . $column . ' FROM ' . pi_table_name() . ' WHERE id = %d', $id));
    wp_send_json_success(['value' => pi_decrypt_secret($encoded)]);
}

function pi_ajax_check() {
    pi_ajax_guard();
    if (!empty($_POST['all'])) {
        $count = pi_check_all_printers(true);
        wp_send_json_success(['message'=>sprintf(__('Comprobación manual completada para %d impresoras.', 'inventario-impresoras'), $count)]);
    }
    $id = absint($_POST['id'] ?? 0);
    if (!$id) wp_send_json_error(['message'=>__('No se indicó una impresora.', 'inventario-impresoras')], 400);
    $result = pi_check_printer($id);
    if ($result === null) wp_send_json_success(['message'=>__('Esta impresora está configurada como entrada manual y no tiene protocolo de comprobación.', 'inventario-impresoras')]);
    if (is_wp_error($result)) {
        global $wpdb;
        $status = $wpdb->get_var($wpdb->prepare('SELECT status FROM ' . pi_table_name() . ' WHERE id = %d', $id));
        wp_send_json_success(['message'=>$result->get_error_message(), 'status'=>$status]);
    }
    wp_send_json_success(['message'=>__('Comprobación completada.', 'inventario-impresoras'), 'status'=>'online']);
}

function pi_effective_check_interval($row) {
    $allowed = [5, 10, 15, 30, 60];
    $own = absint($row['check_interval'] ?? 0);
    if (in_array($own, $allowed, true)) return $own;
    $group = trim((string) ($row['monitor_group'] ?? ''));
    $groups = get_option('pi_group_intervals', []);
    if ($group !== '' && is_array($groups) && isset($groups[$group]) && in_array((int) $groups[$group], $allowed, true)) return (int) $groups[$group];
    $default = absint(get_option('pi_default_interval', 5));
    return in_array($default, $allowed, true) ? $default : 5;
}

function pi_check_all_printers($force = false) {
    global $wpdb;
    $checked = 0;
    $table = pi_table_name();
    $rows = $wpdb->get_results("SELECT id, check_interval, monitor_group, last_check FROM {$table} WHERE snmp_version IN ('v1','v2c','ipp')", ARRAY_A);
    $now = strtotime(current_time('mysql'));
    foreach ($rows as $row) {
        $last = empty($row['last_check']) ? 0 : strtotime($row['last_check']);
        if ($force || !$last || ($now - $last) >= pi_effective_check_interval($row) * MINUTE_IN_SECONDS) {
            pi_check_printer((int) $row['id']);
            $checked++;
        }
    }
    return $checked ?? 0;
}

function pi_check_printer($id) {
    global $wpdb;
    $table = pi_table_name();
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, ip, queue_name, snmp_version, snmp_community, fail_count, alert_state FROM {$table} WHERE id = %d", $id), ARRAY_A);
    if (!$row || $row['snmp_version'] === 'manual') {
        return null;
    }
    $community = pi_decrypt_secret($row['snmp_community']);
    if ($row['snmp_version'] !== 'ipp' && $community === '') {
        return new WP_Error('missing_community', __('No hay comunidad SNMP guardada.', 'inventario-impresoras'));
    }
    $result = $row['snmp_version'] === 'ipp' ? pi_ipp_read($row['ip']) : pi_snmp_read($row['ip'], $community, $row['snmp_version']);
    $now = current_time('mysql');
    $alerts = json_decode($row['alert_state'] ?: '{}', true) ?: [];
    $enabled = (bool) get_option('pi_alerts_enabled', false);
    $email = sanitize_email(get_option('pi_alert_email', get_option('admin_email')));
    $failure_limit = max(1, min(10, absint(get_option('pi_alert_failures', 2))));
    if (is_wp_error($result)) {
        $fail_count = (int) $row['fail_count'] + 1;
        $status = $fail_count >= $failure_limit ? 'offline' : 'warning';
        $message = $status === 'offline' ? sprintf(__('Sin respuesta (%1$d/%2$d comprobaciones)', 'inventario-impresoras'), $fail_count, $failure_limit) : sprintf(__('Fallo temporal (%1$d/%2$d); se volverá a comprobar', 'inventario-impresoras'), $fail_count, $failure_limit);
        if ($status === 'offline' && empty($alerts['offline'])) {
            if ($enabled && is_email($email)) wp_mail($email, sprintf('[Impresoras] Sin respuesta: %s', $row['queue_name']), sprintf("La impresora %s (%s) no responde tras %d comprobaciones consecutivas.", $row['queue_name'], $row['ip'], $fail_count));
            $alerts['offline'] = true;
        }
        $wpdb->update($table, ['status'=>$status,'status_message'=>$message,'last_check'=>$now,'fail_count'=>$fail_count,'alert_state'=>wp_json_encode($alerts)], ['id'=>$row['id']]);
        return $result;
    }
    if (!empty($alerts['offline']) && $enabled && is_email($email)) wp_mail($email, sprintf('[Impresoras] Recuperada: %s', $row['queue_name']), sprintf("La impresora %s (%s) vuelve a responder.", $row['queue_name'], $row['ip']));
    $alerts['offline'] = false;
    $supply_limit = max(1, min(50, absint(get_option('pi_alert_supply', 15))));
    $low_now = [];
    foreach (($result['consumables'] ?? []) as $supply) {
        if (isset($supply['percent']) && is_numeric($supply['percent']) && (int) $supply['percent'] <= $supply_limit) {
            $key = sanitize_key($supply['name']);
            $low_now[$key] = true;
            if (empty($alerts['supplies'][$key]) && $enabled && is_email($email)) wp_mail($email, sprintf('[Impresoras] Consumible bajo: %s', $row['queue_name']), sprintf("%s (%s): %s está al %s%%.", $row['queue_name'], $row['ip'], $supply['name'], $supply['percent']));
        }
    }
    $alerts['supplies'] = $low_now;
    $detail = $result['status_text'] ?? '';
    $method = $row['snmp_version'] === 'ipp' ? 'IPP' : 'SNMP';
    $wpdb->update($table, [
        'status' => 'online',
        'status_message' => $detail ?: sprintf(__('Responde por %s', 'inventario-impresoras'), $method),
        'last_check' => $now,
        'fail_count' => 0,
        'alert_state' => wp_json_encode($alerts),
        'snmp_data' => wp_json_encode($result),
    ], ['id' => $row['id']]);
    return $result;
}
