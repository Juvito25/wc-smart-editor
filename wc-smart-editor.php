<?php
/**
 * Plugin Name: WC Smart Editor
 * Plugin URI:  https://example.com/wc-smart-editor
 * Description: Editor masivo de productos WooCommerce con IA (Groq). Editá precios, stock, títulos y generá descripciones con IA para toda una categoría sin entrar producto por producto.
 * Version:     1.0.0
 * Author:      Juvi Web
 * Author URI:  https://juviweb.com
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License:     GPL-2.0+
 */

defined('ABSPATH') || exit;

define('WSE2_VERSION',    '1.0.0');
define('WSE2_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WSE2_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WSE2_SLUG',       'wc-smart-editor');

// Verificar WooCommerce
function wse2_check_woocommerce(): bool {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>WC Smart Editor</strong> requiere WooCommerce activo.</p></div>';
        });
        return false;
    }
    return true;
}

// Cargar clases
function wse2_load(): void {
    if (!wse2_check_woocommerce()) return;
    require_once WSE2_PLUGIN_DIR . 'includes/class-settings.php';
    require_once WSE2_PLUGIN_DIR . 'includes/class-editor.php';
    require_once WSE2_PLUGIN_DIR . 'includes/class-ajax.php';
    require_once WSE2_PLUGIN_DIR . 'includes/class-groq.php';
    WSE2_Settings::init();
    WSE2_Editor::init();
    WSE2_Ajax::init();
}
add_action('plugins_loaded', 'wse2_load');

// Activación
register_activation_hook(__FILE__, function () {
    add_option('wse2_groq_api_key', '');
    add_option('wse2_groq_model', 'llama-3.3-70b-versatile');
    add_option('wse2_tone', 'profesional');
    add_option('wse2_language', 'es');
});

// Desinstalación
register_uninstall_hook(__FILE__, 'wse2_uninstall');
function wse2_uninstall(): void {
    delete_option('wse2_groq_api_key');
    delete_option('wse2_groq_model');
    delete_option('wse2_tone');
    delete_option('wse2_language');
}
