<?php
defined('ABSPATH') || exit;

class WSE2_Settings {

    public static function init(): void {
        add_action('admin_menu', [self::class, 'add_settings_page']);
        add_action('admin_init', [self::class, 'register_settings']);
    }

    public static function add_settings_page(): void {
        add_submenu_page(
            'woocommerce',
            'Configuración — WC Smart Editor',
            'WC Smart Editor Config',
            'manage_woocommerce',
            'wc-smart-editor-settings',
            [self::class, 'render_settings']
        );
    }

    public static function register_settings(): void {
        register_setting('wse2_settings', 'wse2_groq_api_key',  ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('wse2_settings', 'wse2_groq_model',    ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('wse2_settings', 'wse2_tone',          ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('wse2_settings', 'wse2_language',    ['sanitize_callback' => 'sanitize_text_field']);
    }

    public static function render_settings(): void {
        $api_key = get_option('wse2_groq_api_key', '');
        $model   = get_option('wse2_groq_model', 'llama-3.3-70b-versatile');
        $tone    = get_option('wse2_tone', 'profesional');
        $models  = [
            'llama-3.3-70b-versatile' => 'Llama 3.3 70B (Recomendado — mejor calidad)',
            'llama3-8b-8192'          => 'Llama 3 8B (Más rápido)',
            'mixtral-8x7b-32768'      => 'Mixtral 8x7B (Contexto largo)',
        ];
        $tones = [
            'profesional'     => 'Profesional y confiable',
            'descontracturado'=> 'Descontracturado y cercano',
            'tecnico'         => 'Técnico y detallado',
            'vendedor'        => 'Persuasivo / vendedor',
        ];
        ?>
        <div class="wrap wse2-settings-wrap">
          <h1>⚙️ Configuración — WC Smart Editor</h1>

          <div class="wse2-settings-card">
            <h2>🤖 Conexión con Groq AI</h2>
            <p>Obtené tu API key gratuita en <a href="https://console.groq.com" target="_blank">console.groq.com</a> → API Keys → Create API Key.</p>

            <form method="post" action="options.php">
              <?php settings_fields('wse2_settings'); ?>

              <table class="form-table">
                <tr>
                  <th><label for="wse2_groq_api_key">API Key de Groq</label></th>
                  <td>
                    <input type="password" id="wse2_groq_api_key" name="wse2_groq_api_key"
                           value="<?= esc_attr($api_key) ?>" class="regular-text"
                           placeholder="gsk_...">
                    <button type="button" id="wse2_test_api" class="button" style="margin-left:8px">
                      🔌 Probar conexión
                    </button>
                    <span id="wse2_test_result" style="margin-left:8px;font-weight:600"></span>
                    <p class="description">Tu API key se guarda de forma segura en la base de datos de WordPress.</p>
                  </td>
                </tr>
                <tr>
                  <th><label for="wse2_groq_model">Modelo de IA</label></th>
                  <td>
                    <select id="wse2_groq_model" name="wse2_groq_model">
                      <?php foreach ($models as $val => $label): ?>
                        <option value="<?= esc_attr($val) ?>" <?= selected($model, $val, false) ?>>
                          <?= esc_html($label) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                </tr>
                <tr>
                  <th><label for="wse2_tone">Tono de escritura</label></th>
                  <td>
                    <select id="wse2_tone" name="wse2_tone">
                      <?php foreach ($tones as $val => $label): ?>
                        <option value="<?= esc_attr($val) ?>" <?= selected($tone, $val, false) ?>>
                          <?= esc_html($label) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <p class="description">Define el estilo de las descripciones generadas por IA.</p>
                  </td>
                </tr>
              </table>

              <?php submit_button('Guardar configuración'); ?>
            </form>
          </div>

          <div class="wse2-settings-card wse2-info-card">
            <h2>📋 Cómo usar WC Smart Editor</h2>
            <ol>
              <li>Configurá tu API key de Groq arriba (es gratuita).</li>
              <li>Andá a <strong>WC Smart Editor → Editor de Productos</strong>.</li>
              <li>Filtrá por categoría, estado o rango de precio.</li>
              <li>Editá celdas directamente haciendo clic sobre ellas.</li>
              <li>Usá los botones de IA para generar título, descripción o tags.</li>
              <li>Guardá todos los cambios con un solo clic.</li>
            </ol>
          </div>
        </div>

        <script>
        document.getElementById('wse2_test_api').addEventListener('click', function() {
            var btn    = this;
            var result = document.getElementById('wse2_test_result');
            var key    = document.getElementById('wse2_groq_api_key').value;
            btn.disabled = true;
            btn.textContent = 'Probando...';
            result.textContent = '';
            fetch(ajaxurl, {
                method: 'POST',
                headers: {'Content-Type':'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    action: 'wse2_test_api',
                    nonce:  '<?= wp_create_nonce('wse2_test_api') ?>',
                    api_key: key,
                    model: document.getElementById('wse2_groq_model').value,
                })
            })
            .then(r => r.json())
            .then(data => {
                result.textContent = data.success ? '✅ Conexión exitosa' : '❌ ' + (data.data || 'Error');
                result.style.color = data.success ? '#00a651' : '#c00';
                btn.disabled = false;
                btn.textContent = '🔌 Probar conexión';
            });
        });
        </script>
        <?php
    }
}
