<?php
defined('ABSPATH') || exit;

class WSE2_Groq {

    private static string $api_url = 'https://api.groq.com/openai/v1/chat/completions';

    /**
     * Genera contenido para un producto usando Groq.
     *
     * @param string $type  'title' | 'description' | 'short_description' | 'tags' | 'all'
     * @param array  $product_data  Datos actuales del producto
     * @return array|WP_Error
     */
    public static function generate( string $type, array $product_data ): array|WP_Error {
        $api_key = get_option('wse2_groq_api_key', '');
        $model   = get_option('wse2_groq_model', 'llama-3.3-70b-versatile');
        $tone    = get_option('wse2_tone', 'profesional');

        if (empty($api_key)) {
            return new WP_Error('no_api_key', 'No hay API key de Groq configurada. Andá a WC Smart Editor → Configuración.');
        }

        $prompt = self::build_prompt($type, $product_data, $tone);

        $response = wp_remote_post(self::$api_url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => json_encode([
                'model'       => $model,
                'messages'    => [
                    ['role' => 'system', 'content' => self::system_prompt($tone)],
                    ['role' => 'user',   'content' => $prompt],
                ],
                'max_tokens'  => 800,
                'temperature' => 0.7,
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!empty($body['error'])) {
            return new WP_Error('groq_error', $body['error']['message'] ?? 'Error desconocido de Groq.');
        }

        $content = $body['choices'][0]['message']['content'] ?? '';
        if (empty($content)) {
            return new WP_Error('empty_response', 'Groq no devolvió contenido.');
        }

        return self::parse_response($type, $content);
    }

    /**
     * Prueba la conexión con la API.
     */
    public static function test_connection( string $api_key, string $model ): bool|WP_Error {
        $response = wp_remote_post(self::$api_url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => json_encode([
                'model'      => $model,
                'messages'   => [['role' => 'user', 'content' => 'Respondé solo: OK']],
                'max_tokens' => 5,
            ]),
        ]);

        if (is_wp_error($response)) return $response;
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body['error'])) return new WP_Error('groq_error', $body['error']['message']);
        return true;
    }

    private static function system_prompt( string $tone ): string {
        $tones = [
            'profesional'      => 'sos un redactor de e-commerce profesional y confiable',
            'descontracturado' => 'sos un redactor de e-commerce cercano, amigable y descontracturado',
            'tecnico'          => 'sos un redactor técnico especializado en especificaciones de productos',
            'vendedor'         => 'sos un copywriter de e-commerce especializado en textos persuasivos y de alta conversión',
        ];
        $tone_desc = $tones[$tone] ?? $tones['profesional'];

        return "Sos un experto en copywriting para tiendas online WooCommerce y {$tone_desc}. "
             . "Escribís siempre en español argentino, sin tutear (usás voseo). "
             . "Tus textos son claros, atractivos y optimizados para ventas online. "
             . "Respondés ÚNICAMENTE con el contenido solicitado en formato JSON, sin explicaciones adicionales.";
    }

    private static function build_prompt( string $type, array $d, string $tone ): string {
        $name     = $d['name']        ?? '';
        $cat      = $d['category']    ?? '';
        $price    = $d['price']       ?? '';
        $sku      = $d['sku']         ?? '';
        $existing = $d['description'] ?? '';
        $short    = $d['short_desc']  ?? '';

        $context = "Producto: {$name}\nCategoría: {$cat}\nPrecio: \${$price}\nSKU: {$sku}";
        if ($existing) $context .= "\nDescripción actual: {$existing}";

        return match($type) {
            'title' =>
                "{$context}\n\nGenerá un título optimizado para este producto de e-commerce. "
                . "Debe ser conciso (máx 70 caracteres), claro y atractivo. "
                . "Respondé SOLO con este JSON: {\"title\": \"...\"}",

            'description' =>
                "{$context}\n\nEscribí una descripción completa para la página del producto. "
                . "Entre 100 y 200 palabras. Destacá beneficios, características principales y por qué comprarlo. "
                . "Podés usar párrafos cortos. Sin HTML. "
                . "Respondé SOLO con este JSON: {\"description\": \"...\"}",

            'short_description' =>
                "{$context}\n\nEscribí una descripción corta para el loop de la tienda. "
                . "Máximo 2 oraciones, muy atractiva y directa. "
                . "Respondé SOLO con este JSON: {\"short_description\": \"...\"}",

            'tags' =>
                "{$context}\n\nGenerá entre 5 y 8 tags/etiquetas relevantes para este producto. "
                . "Solo palabras clave simples, en minúsculas, separadas por coma. "
                . "Respondé SOLO con este JSON: {\"tags\": [\"tag1\", \"tag2\", ...]}",

            'all' =>
                "{$context}\n\nGenerá para este producto:\n"
                . "1. Título optimizado (máx 70 chars)\n"
                . "2. Descripción completa (100-200 palabras, sin HTML)\n"
                . "3. Descripción corta (máx 2 oraciones)\n"
                . "4. Tags (5-8 palabras clave)\n\n"
                . "Respondé SOLO con este JSON:\n"
                . "{\"title\":\"...\",\"description\":\"...\",\"short_description\":\"...\",\"tags\":[...]}",

            default => $context,
        };
    }

    private static function parse_response( string $type, string $content ): array {
        // Limpiar posibles markdown fences
        $content = preg_replace('/```json\s*/i', '', $content);
        $content = preg_replace('/```\s*/i', '', $content);
        $content = trim($content);

        // Intentar extraer JSON
        if (preg_match('/\{.*\}/s', $content, $m)) {
            $decoded = json_decode($m[0], true);
            if ($decoded) return $decoded;
        }

        // Fallback: devolver el texto crudo en el campo correspondiente
        return match($type) {
            'title'             => ['title'             => $content],
            'description'       => ['description'       => $content],
            'short_description' => ['short_description' => $content],
            'tags'              => ['tags'              => array_map('trim', explode(',', $content))],
            default             => ['content'           => $content],
        };
    }
}
