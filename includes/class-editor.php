<?php
defined('ABSPATH') || exit;

class WSE2_Editor {

    public static function init(): void {
        add_action('admin_menu',            [self::class, 'add_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
    }

    public static function add_menu(): void {
        add_menu_page(
            'WC Smart Editor',
            'Smart Editor',
            'manage_woocommerce',
            'wc-smart-editor',
            [self::class, 'render'],
            'dashicons-editor-table',
            57
        );
        
        add_submenu_page(
            'wc-smart-editor',
            'Configuración',
            'Configuración',
            'manage_woocommerce',
            'wc-smart-editor-settings',
            ['WSE2_Settings', 'render_settings']
        );
    }

    public static function enqueue( string $hook ): void {
        if ( strpos($hook, 'wc-smart-editor') === false ) return;
        wp_enqueue_style('wse2-admin',  WSE2_PLUGIN_URL . 'admin/css/editor.css',  [], WSE2_VERSION);
        wp_enqueue_script('wse2-admin', WSE2_PLUGIN_URL . 'admin/js/editor.js', ['jquery'], WSE2_VERSION, true);
        wp_localize_script('wse2-admin', 'wse2', [
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('wse2_nonce'),
            'hasApiKey'=> !empty(get_option('wse2_groq_api_key')),
            'settingsUrl' => admin_url('admin.php?page=wc-smart-editor-settings'),
        ]);
    }

    public static function render(): void {
        // Categorías disponibles
        $categories = get_terms([
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
            'orderby'    => 'name',
        ]);

        // Filtros activos
        $cat_id    = absint($_GET['cat']    ?? 0);
        $status    = sanitize_text_field($_GET['status'] ?? 'publish');
        $price_min = floatval($_GET['price_min'] ?? 0);
        $price_max = floatval($_GET['price_max'] ?? 0);
        $search    = sanitize_text_field($_GET['search'] ?? '');

        // Query de productos
        $products = self::get_products($cat_id, $status, $price_min, $price_max, $search);
        $has_key  = !empty(get_option('wse2_groq_api_key'));
        ?>
        <div class="wrap wse2-wrap">

          <div class="wse2-header">
            <div class="wse2-header-left">
              <h1>🧠 WC Smart Editor</h1>
              <span class="wse2-subtitle">Editor masivo de productos con IA</span>
            </div>
            <div class="wse2-header-right">
              <?php if (!$has_key): ?>
                <a href="<?= admin_url('admin.php?page=wc-smart-editor-settings') ?>" class="button wse2-btn-warning">
                  ⚠️ Configurar API Key de Groq
                </a>
              <?php else: ?>
                <span class="wse2-api-badge">🤖 Groq IA activa</span>
              <?php endif; ?>
              <button id="wse2_save_all" class="button button-primary wse2-btn-save" disabled>
                💾 Guardar todos los cambios (<span id="wse2_change_count">0</span>)
              </button>
            </div>
          </div>

          <!-- Barra de filtros -->
          <div class="wse2-filters">
            <form method="get" action="" id="wse2_filter_form">
              <input type="hidden" name="page" value="wc-smart-editor">

              <div class="wse2-filter-group">
                <label>Categoría</label>
                <select name="cat" id="wse2_filter_cat">
                  <option value="0">Todas las categorías</option>
                  <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat->term_id ?>" <?= selected($cat_id, $cat->term_id, false) ?>>
                      <?= esc_html($cat->name) ?> (<?= $cat->count ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="wse2-filter-group">
                <label>Estado</label>
                <select name="status">
                  <option value="publish" <?= selected($status,'publish',false) ?>>Publicado</option>
                  <option value="draft"   <?= selected($status,'draft',false)   ?>>Borrador</option>
                  <option value="any"     <?= selected($status,'any',false)     ?>>Todos</option>
                </select>
              </div>

              <div class="wse2-filter-group">
                <label>Precio mín.</label>
                <input type="number" name="price_min" value="<?= esc_attr($price_min ?: '') ?>" placeholder="0" min="0" step="0.01">
              </div>

              <div class="wse2-filter-group">
                <label>Precio máx.</label>
                <input type="number" name="price_max" value="<?= esc_attr($price_max ?: '') ?>" placeholder="Sin límite" min="0" step="0.01">
              </div>

              <div class="wse2-filter-group wse2-filter-search">
                <label>Buscar</label>
                <input type="text" name="search" value="<?= esc_attr($search) ?>" placeholder="Nombre o SKU...">
              </div>

              <button type="submit" class="button wse2-btn-filter">🔍 Filtrar</button>
              <a href="<?= admin_url('admin.php?page=wc-smart-editor') ?>" class="button">✕ Limpiar</a>
            </form>
          </div>

          <!-- Barra de acciones masivas IA -->
          <div class="wse2-bulk-bar">
            <span class="wse2-bulk-label">
              <strong><?= count($products) ?></strong> productos encontrados
            </span>
            <div class="wse2-bulk-actions">
              <span class="wse2-bulk-hint">Acciones masivas:</span>

              <button class="button wse2-bulk-btn" data-action="bulk_price_increase">
                📈 Aumentar precios %
              </button>
              <button class="button wse2-bulk-btn" data-action="bulk_price_decrease">
                📉 Reducir precios %
              </button>
              <button class="button wse2-bulk-btn" data-action="bulk_sale_discount">
                🏷️ Aplicar descuento %
              </button>
              <button class="button wse2-bulk-btn" data-action="bulk_clear_sale">
                ✖️ Quitar ofertas
              </button>

              <?php if ($has_key): ?>
              <span class="wse2-divider">|</span>
              <button class="button wse2-bulk-btn wse2-ai-btn" data-action="ai_all_descriptions" <?= empty($products) ? 'disabled' : '' ?>>
                🤖 Generar descripciones IA (todos)
              </button>
              <?php endif; ?>
            </div>
          </div>

          <!-- Tabla editable -->
          <?php if (empty($products)): ?>
            <div class="wse2-empty">
              <div class="wse2-empty-icon">📦</div>
              <p>No se encontraron productos con los filtros aplicados.</p>
              <a href="<?= admin_url('admin.php?page=wc-smart-editor') ?>" class="button">Ver todos los productos</a>
            </div>
          <?php else: ?>
          <div class="wse2-table-wrap">
            <table class="wse2-table" id="wse2_table">
              <thead>
                <tr>
                  <th class="col-check"><input type="checkbox" id="wse2_check_all" title="Seleccionar todos"></th>
                  <th class="col-img">Imagen</th>
                  <th class="col-name">Nombre del producto</th>
                  <th class="col-sku">SKU</th>
                  <th class="col-cat">Categoría</th>
                  <th class="col-price">Precio regular</th>
                  <th class="col-sale">Precio oferta</th>
                  <th class="col-stock">Stock</th>
                  <th class="col-status">Estado</th>
                  <th class="col-short">Desc. corta</th>
                  <th class="col-ia">Acciones IA</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($products as $product):
                    $id         = $product->get_id();
                    $img        = get_the_post_thumbnail_url($id, [48, 48]);
                    $cats       = wc_get_product_category_list($id, ', ');
                    $tags       = implode(', ', wp_get_post_terms($id, 'product_tag', ['fields' => 'names']));
                    $short_desc = $product->get_short_description();
                    $manage_st  = $product->get_manage_stock();
                    $stock_qty  = $product->get_stock_quantity();
                    $status     = $product->get_status();
                ?>
                <tr class="wse2-row" data-id="<?= $id ?>"
                    data-name="<?= esc_attr($product->get_name()) ?>"
                    data-category="<?= esc_attr(strip_tags($cats)) ?>"
                    data-price="<?= esc_attr($product->get_regular_price()) ?>"
                    data-description="<?= esc_attr($product->get_description()) ?>"
                    data-short-desc="<?= esc_attr($short_desc) ?>"
                    data-sku="<?= esc_attr($product->get_sku()) ?>">

                  <td class="col-check">
                    <input type="checkbox" class="wse2-row-check" value="<?= $id ?>">
                  </td>

                  <td class="col-img">
                    <?php if ($img): ?>
                      <img src="<?= esc_url($img) ?>" width="48" height="48" style="border-radius:6px;object-fit:cover">
                    <?php else: ?>
                      <div class="wse2-no-img">📦</div>
                    <?php endif; ?>
                  </td>

                  <td class="col-name">
                    <div class="wse2-cell-editable" data-field="name" data-id="<?= $id ?>">
                      <?= esc_html($product->get_name()) ?>
                    </div>
                    <div class="wse2-desc-row">
                      <span class="wse2-desc-toggle" data-id="<?= $id ?>">▶ Descripción completa</span>
                      <div class="wse2-desc-full" id="desc_<?= $id ?>" style="display:none">
                        <div class="wse2-cell-editable wse2-textarea" data-field="description" data-id="<?= $id ?>">
                          <?= esc_html($product->get_description() ?: '(sin descripción)') ?>
                        </div>
                      </div>
                    </div>
                  </td>

                  <td class="col-sku">
                    <div class="wse2-cell-editable" data-field="sku" data-id="<?= $id ?>">
                      <?= esc_html($product->get_sku() ?: '—') ?>
                    </div>
                  </td>

                  <td class="col-cat">
                    <span class="wse2-cat-label"><?= wp_kses_post($cats ?: '—') ?></span>
                  </td>

                  <td class="col-price">
                    <div class="wse2-cell-editable wse2-price-cell" data-field="regular_price" data-id="<?= $id ?>">
                      <?= esc_html($product->get_regular_price() ?: '0') ?>
                    </div>
                  </td>

                  <td class="col-sale">
                    <div class="wse2-cell-editable wse2-price-cell" data-field="sale_price" data-id="<?= $id ?>">
                      <?= esc_html($product->get_sale_price() ?: '—') ?>
                    </div>
                  </td>

                  <td class="col-stock">
                    <?php if ($manage_st): ?>
                      <div class="wse2-cell-editable wse2-stock-cell" data-field="stock_quantity" data-id="<?= $id ?>">
                        <?= esc_html($stock_qty ?? '0') ?>
                      </div>
                    <?php else: ?>
                      <span class="wse2-no-stock-mgmt" title="Gestión de stock desactivada">—</span>
                    <?php endif; ?>
                  </td>

                  <td class="col-status">
                    <select class="wse2-status-select" data-field="status" data-id="<?= $id ?>">
                      <option value="publish" <?= selected($status,'publish',false) ?>>Publicado</option>
                      <option value="draft"   <?= selected($status,'draft',false)   ?>>Borrador</option>
                      <option value="private" <?= selected($status,'private',false) ?>>Privado</option>
                    </select>
                  </td>

                  <td class="col-short">
                    <div class="wse2-cell-editable wse2-short-cell" data-field="short_description" data-id="<?= $id ?>">
                      <?= esc_html($short_desc ?: '—') ?>
                    </div>
                  </td>

                  <td class="col-ia">
                    <?php if ($has_key): ?>
                    <div class="wse2-ai-actions">
                      <button class="wse2-ai-single" data-id="<?= $id ?>" data-type="title"             title="Generar título">T</button>
                      <button class="wse2-ai-single" data-id="<?= $id ?>" data-type="short_description" title="Generar desc. corta">S</button>
                      <button class="wse2-ai-single" data-id="<?= $id ?>" data-type="description"       title="Generar descripción completa">D</button>
                      <button class="wse2-ai-single" data-id="<?= $id ?>" data-type="tags"              title="Generar tags">🏷</button>
                      <button class="wse2-ai-single wse2-ai-all" data-id="<?= $id ?>" data-type="all"   title="Generar todo con IA">✨</button>
                    </div>
                    <?php else: ?>
                    <span class="wse2-no-key">—</span>
                    <?php endif; ?>
                  </td>

                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div class="wse2-footer-bar">
            <button id="wse2_save_all_bottom" class="button button-primary wse2-btn-save" disabled>
              💾 Guardar todos los cambios (<span class="wse2_change_count_ref">0</span>)
            </button>
            <span class="wse2-save-hint">Los cambios se aplican directamente a WooCommerce.</span>
          </div>

          <?php endif; ?>

        </div>

        <!-- Modal de acción masiva -->
        <div id="wse2_bulk_modal" class="wse2-modal" style="display:none">
          <div class="wse2-modal-box">
            <h3 id="wse2_modal_title">Acción masiva</h3>
            <div class="wse2-modal-body">
              <label id="wse2_modal_label">Valor:</label>
              <input type="number" id="wse2_modal_input" min="0" max="100" step="0.01" value="10">
              <p id="wse2_modal_desc" class="description"></p>
            </div>
            <div class="wse2-modal-footer">
              <button id="wse2_modal_confirm" class="button button-primary">Aplicar</button>
              <button id="wse2_modal_cancel"  class="button">Cancelar</button>
            </div>
          </div>
        </div>

        <!-- Modal IA en proceso -->
        <div id="wse2_ai_modal" class="wse2-modal" style="display:none">
          <div class="wse2-modal-box wse2-ai-modal-box">
            <div class="wse2-ai-spinner">🤖</div>
            <h3 id="wse2_ai_modal_title">Generando con IA...</h3>
            <div class="wse2-progress-wrap">
              <div class="wse2-progress-bar" id="wse2_progress_bar"></div>
            </div>
            <p id="wse2_ai_modal_status">Preparando solicitud...</p>
            <button id="wse2_ai_cancel" class="button" style="margin-top:12px">Cancelar</button>
          </div>
        </div>
        <?php
    }

    private static function get_products( int $cat_id, string $status, float $price_min, float $price_max, string $search ): array {
        $args = [
            'status'   => $status === 'any' ? ['publish','draft','private'] : $status,
            'limit'    => 200,
            'orderby'  => 'title',
            'order'    => 'ASC',
        ];

        if ($cat_id)  $args['category'] = [get_term($cat_id, 'product_cat')->slug ?? ''];
        if ($search)  $args['s']        = $search;
        if ($price_min > 0) $args['price_filter'] = true;

        $products = wc_get_products($args);

        // Filtro por precio (WC no lo soporta nativamente en todos los casos)
        if ($price_min > 0 || $price_max > 0) {
            $products = array_filter($products, function($p) use ($price_min, $price_max) {
                $price = floatval($p->get_regular_price());
                if ($price_min > 0 && $price < $price_min) return false;
                if ($price_max > 0 && $price > $price_max) return false;
                return true;
            });
        }

        return array_values($products);
    }
}
