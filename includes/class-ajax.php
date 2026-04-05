<?php
defined('ABSPATH') || exit;

class WSE2_Ajax {

    public static function init(): void {
        add_action('wp_ajax_wse2_save_products',    [self::class, 'save_products']);
        add_action('wp_ajax_wse2_generate_ai',      [self::class, 'generate_ai']);
        add_action('wp_ajax_wse2_test_api',         [self::class, 'test_api']);
        add_action('wp_ajax_wse2_bulk_price',       [self::class, 'bulk_price']);
    }

    // ── Guardar productos ──────────────────────────────────────────────

    public static function save_products(): void {
        check_ajax_referer('wse2_nonce', 'nonce');
        if (!current_user_can('manage_woocommerce')) wp_send_json_error('Sin permisos.');

        $changes = json_decode(stripslashes($_POST['changes'] ?? '[]'), true);
        if (empty($changes) || !is_array($changes)) {
            wp_send_json_error('No hay cambios para guardar.');
        }

        $saved   = 0;
        $errors  = [];

        foreach ($changes as $change) {
            $product_id = absint($change['id'] ?? 0);
            $field      = sanitize_key($change['field'] ?? '');
            $value      = $change['value'] ?? '';

            if (!$product_id || !$field) continue;

            $product = wc_get_product($product_id);
            if (!$product) { $errors[] = "Producto #{$product_id} no encontrado."; continue; }

            $ok = self::apply_field($product, $field, $value);
            if ($ok) {
                $product->save();
                $saved++;
            } else {
                $errors[] = "Campo '{$field}' no reconocido en producto #{$product_id}.";
            }
        }

        wp_send_json_success([
            'saved'  => $saved,
            'errors' => $errors,
            'message'=> "Se guardaron {$saved} cambio(s) correctamente." . (count($errors) ? ' ' . count($errors) . ' error(es).' : ''),
        ]);
    }

    private static function apply_field( WC_Product $product, string $field, mixed $value ): bool {
        switch ($field) {
            case 'name':
                $product->set_name(sanitize_text_field($value));
                return true;
            case 'sku':
                try { $product->set_sku(sanitize_text_field($value)); } catch (\Exception $e) { return false; }
                return true;
            case 'regular_price':
                $product->set_regular_price(wc_format_decimal($value));
                return true;
            case 'sale_price':
                $val = trim($value);
                $product->set_sale_price($val === '' || $val === '—' ? '' : wc_format_decimal($val));
                return true;
            case 'stock_quantity':
                $product->set_manage_stock(true);
                $product->set_stock_quantity(absint($value));
                return true;
            case 'status':
                $allowed = ['publish','draft','private'];
                if (in_array($value, $allowed)) $product->set_status($value);
                return true;
            case 'description':
                $product->set_description(wp_kses_post($value));
                return true;
            case 'short_description':
                $product->set_short_description(wp_kses_post($value));
                return true;
            case 'tags':
                // $value es array de nombres
                if (is_string($value)) $value = array_map('trim', explode(',', $value));
                $term_ids = [];
                foreach ((array)$value as $tag_name) {
                    $tag_name = sanitize_text_field($tag_name);
                    if (!$tag_name) continue;
                    $term = get_term_by('name', $tag_name, 'product_tag');
                    if (!$term) $term = wp_insert_term($tag_name, 'product_tag');
                    if (!is_wp_error($term)) $term_ids[] = is_object($term) ? $term->term_id : $term['term_id'];
                }
                wp_set_post_terms($product->get_id(), $term_ids, 'product_tag');
                return true;
            default:
                return false;
        }
    }

    // ── Generar con IA ─────────────────────────────────────────────────

    public static function generate_ai(): void {
        check_ajax_referer('wse2_nonce', 'nonce');
        if (!current_user_can('manage_woocommerce')) wp_send_json_error('Sin permisos.');

        $product_id = absint($_POST['product_id'] ?? 0);
        $type       = sanitize_key($_POST['type']       ?? 'all');

        if (!$product_id) wp_send_json_error('ID de producto inválido.');

        $product = wc_get_product($product_id);
        if (!$product) wp_send_json_error("Producto #{$product_id} no encontrado.");

        // Obtener categorías del producto
        $cats = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);

        $product_data = [
            'name'        => $product->get_name(),
            'category'    => implode(', ', $cats),
            'price'       => $product->get_regular_price(),
            'sku'         => $product->get_sku(),
            'description' => $product->get_description(),
            'short_desc'  => $product->get_short_description(),
        ];

        $result = WSE2_Groq::generate($type, $product_data);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        wp_send_json_success([
            'product_id' => $product_id,
            'type'       => $type,
            'data'       => $result,
        ]);
    }

    // ── Probar API ─────────────────────────────────────────────────────

    public static function test_api(): void {
        check_ajax_referer('wse2_test_api', 'nonce');
        if (!current_user_can('manage_woocommerce')) wp_send_json_error('Sin permisos.');

        $api_key = sanitize_text_field($_POST['api_key'] ?? '');
        $model   = sanitize_text_field($_POST['model']   ?? 'llama-3.3-70b-versatile');

        if (empty($api_key)) { wp_send_json_error('Ingresá una API key.'); }

        $result = WSE2_Groq::test_connection($api_key, $model);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success('Conexión exitosa.');
    }

    // ── Acción masiva de precios ───────────────────────────────────────

    public static function bulk_price(): void {
        check_ajax_referer('wse2_nonce', 'nonce');
        if (!current_user_can('manage_woocommerce')) wp_send_json_error('Sin permisos.');

        $action      = sanitize_key($_POST['bulk_action'] ?? '');
        $value       = floatval($_POST['value']           ?? 0);
        $product_ids = array_map('absint', json_decode(stripslashes($_POST['product_ids'] ?? '[]'), true) ?: []);

        if (empty($product_ids)) wp_send_json_error('No hay productos seleccionados.');
        if ($value <= 0)         wp_send_json_error('El valor debe ser mayor a 0.');

        $updated   = 0;
        $new_prices = [];

        foreach ($product_ids as $pid) {
            $product = wc_get_product($pid);
            if (!$product) continue;

            $regular = floatval($product->get_regular_price());
            if ($regular <= 0) continue;

            switch ($action) {
                case 'bulk_price_increase':
                    $new_price = $regular * (1 + $value / 100);
                    $product->set_regular_price(wc_format_decimal($new_price));
                    $new_prices[$pid] = ['field' => 'regular_price', 'value' => wc_format_decimal($new_price, 2)];
                    break;
                case 'bulk_price_decrease':
                    $new_price = max(0.01, $regular * (1 - $value / 100));
                    $product->set_regular_price(wc_format_decimal($new_price));
                    $new_prices[$pid] = ['field' => 'regular_price', 'value' => wc_format_decimal($new_price, 2)];
                    break;
                case 'bulk_sale_discount':
                    $sale_price = max(0.01, $regular * (1 - $value / 100));
                    $product->set_sale_price(wc_format_decimal($sale_price));
                    $new_prices[$pid] = ['field' => 'sale_price', 'value' => wc_format_decimal($sale_price, 2)];
                    break;
                case 'bulk_clear_sale':
                    $product->set_sale_price('');
                    $new_prices[$pid] = ['field' => 'sale_price', 'value' => ''];
                    break;
            }

            $product->save();
            $updated++;
        }

        wp_send_json_success([
            'updated'    => $updated,
            'new_prices' => $new_prices,
            'message'    => "Se actualizaron {$updated} producto(s).",
        ]);
    }
}
