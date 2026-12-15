<?php
// public/api/lib/banners.php
// Helpers del módulo de banners publicitarios.
// Uso:
//   require_once __DIR__ . '/bootstrap.php';   // debe cargarse antes
//   require_once __DIR__ . '/lib/banners.php';

if (!defined('BANNERS_LIB')) {
    define('BANNERS_LIB', true);

    // Placements soportados (clave => [etiqueta, ancho max, alto max, numero de carriles])
    // Medida de referencia del banner: 1216 x 280 px.
    // Cada posición puede tener varios CARRILES (lanes): el footer tiene 2 para poder
    // vender 2 anunciantes sin que se pisen. Dentro de un carril pueden convivir varias
    // campañas activas: todas se muestran y rotan automáticamente.
    // Nota: no hay placements de sidebar (descuadraban el layout del sitio).
    function banners_placements(): array
    {
        return [
            'home_top'             => ['Home - Banner superior', 1216, 280, 1],
            'home_entre_secciones' => ['Home - Entre secciones', 1216, 280, 1],
            'home_entre_secciones_2' => ['Home - Entre secciones 2', 1216, 280, 1],
            'ciudad_top'           => ['Ciudad - Banner superior', 1216, 280, 1],
            'perfil_top'           => ['Perfil - Banner superior', 1216, 280, 1],
            'perfil_pre_footer'    => ['Perfil - Antes del pie', 1216, 280, 1],
            'blog_articulo'        => ['Blog - Dentro del artículo', 1216, 280, 1],
            'selector_ciudad'      => ['Entrada - Selector ciudad', 1216, 280, 1],
            'agencias_top'         => ['Agencias - Banner superior', 1216, 280, 1],
            'agencia_aviso_top'    => ['Agencia aviso - Banner superior', 1216, 280, 1],
            'directorio_top'       => ['Directorio - Banner superior', 1216, 280, 1],
            'directorio_aviso_top' => ['Directorio aviso - Banner superior', 1216, 280, 1],
            'blog_top'             => ['Blog - Banner superior', 1216, 280, 1],
            'ciudades_top'         => ['Ciudades - Banner superior', 1216, 280, 1],
            'footer'               => ['Footer', 1216, 280, 2],
        ];
    }

    function banners_placement_valido(?string $p): bool
    {
        return $p !== null && array_key_exists($p, banners_placements());
    }

    /**
     * Número de carriles de un placement.
     */
    function banners_lanes(string $placement): int
    {
        $p = banners_placements();
        return isset($p[$placement]) ? (int)$p[$placement][3] : 0;
    }

    /**
     * Todos los banners activos vigentes para un placement y carril.
     * $ciudad: nombre de la ciudad de la página (null = páginas sin ciudad: home, footer, blog).
     *          Las campañas con ciudad sólo se muestran en esa ciudad.
     */
    function banners_obtener_grupo(string $placement, ?string $ciudad = null, int $lane = 1): array
    {
        if (!banners_placement_valido($placement)) return [];
        if ($lane < 1) $lane = 1;
        if ($lane > banners_lanes($placement)) return [];
        try {
            $pdo = getDBConnection();
            $params = [$placement, $lane];
            if ($ciudad !== null && $ciudad !== '') {
                // Campañas nacionales (ciudad_id NULL) + campañas de esa ciudad
                $ciudadCond = ' AND (b.ciudad_id IS NULL OR LOWER(TRIM(c.nombre)) = LOWER(?))';
                $params[] = $ciudad;
            } else {
                // Sin contexto de ciudad: solo campañas nacionales
                $ciudadCond = ' AND b.ciudad_id IS NULL';
            }
            $sql = "
                SELECT b.*, c.nombre AS ciudad_nombre
                FROM banners b
                LEFT JOIN ciudades c ON c.id = b.ciudad_id
                WHERE b.placement = ?
                  AND b.lane = ?
                  AND b.estado = 'activo'
                  AND b.fecha_inicio <= CURDATE()
                  AND b.fecha_fin >= CURDATE()
                  {$ciudadCond}
                ORDER BY b.orden DESC, b.id DESC
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $filas ?: [];
        } catch (Throwable $e) {
            error_log('banners_obtener_grupo error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Banner principal (de mayor prioridad) para un placement y carril.
     */
    function banners_obtener(string $placement, ?string $ciudad = null, int $lane = 1): ?array
    {
        $filas = banners_obtener_grupo($placement, $ciudad, $lane);
        return $filas[0] ?? null;
    }

    /**
     * Campaña que ocupa un carril (para el aviso de ocupación del panel admin).
     */
    function banners_ocupacion(string $placement, int $lane = 1, ?string $desde = null, ?string $hasta = null): ?array
    {
        if (!banners_placement_valido($placement)) return null;
        if ($lane < 1) $lane = 1;
        if ($lane > banners_lanes($placement)) return null;
        try {
            $pdo = getDBConnection();
            $params = [$placement, $lane];
            $rango = '';
            if ($desde && $hasta) {
                $rango = ' AND b.fecha_inicio <= ? AND b.fecha_fin >= ?';
                $params[] = $desde;
                $params[] = $hasta;
            }
            $stmt = $pdo->prepare("
                SELECT b.id, b.anunciante, b.titulo, b.estado, b.estado_pago, b.fecha_inicio, b.fecha_fin,
                       b.ciudad_id, c.nombre AS ciudad_nombre
                FROM banners b
                LEFT JOIN ciudades c ON c.id = b.ciudad_id
                WHERE b.placement = ? AND b.lane = ?
                  AND b.estado IN ('activo','pendiente_pago','presupuesto','solicitud') {$rango}
                ORDER BY b.orden DESC, b.id DESC
                LIMIT 1
            ");
            $stmt->execute($params);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            return $fila ?: null;
        } catch (Throwable $e) {
            error_log('banners_ocupacion error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Campañas que se solapan con un carril en un rango de fechas (detección de conflictos).
     */
    function banners_conflictos(string $placement, int $lane, string $desde, string $hasta, int $excluirId = 0): array
    {
        if (!banners_placement_valido($placement)) return [];
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("
                SELECT b.id, b.anunciante, b.titulo, b.estado, b.fecha_inicio, b.fecha_fin, b.orden
                FROM banners b
                WHERE b.placement = ? AND b.lane = ?
                  AND b.estado IN ('activo','pendiente_pago','presupuesto')
                  AND b.id <> ?
                  AND b.fecha_inicio <= ?
                  AND b.fecha_fin >= ?
                ORDER BY b.orden DESC, b.id DESC
            ");
            $stmt->execute([$placement, $lane, $excluirId, $hasta, $desde]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('banners_conflictos error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Banners activos que comparten un espacio y carril (opcionalmente solapando un rango).
     */
    function banners_ocupantes_activos(string $placement, int $lane = 1, ?string $desde = null, ?string $hasta = null, int $excluirId = 0): array
    {
        if (!banners_placement_valido($placement)) return [];
        if ($lane < 1) $lane = 1;
        if ($lane > banners_lanes($placement)) return [];
        try {
            $pdo = getDBConnection();
            $params = [$placement, $lane, $excluirId];
            $rango = '';
            if ($desde && $hasta) {
                $rango = ' AND b.fecha_inicio <= ? AND b.fecha_fin >= ?';
                $params[] = $hasta;
                $params[] = $desde;
            }
            $stmt = $pdo->prepare("
                SELECT b.id, b.anunciante, b.titulo, b.estado, b.orden, b.fecha_inicio, b.fecha_fin,
                       b.ciudad_id, c.nombre AS ciudad_nombre
                FROM banners b
                LEFT JOIN ciudades c ON c.id = b.ciudad_id
                WHERE b.placement = ? AND b.lane = ?
                  AND b.estado = 'activo'
                  AND b.id <> ? {$rango}
                ORDER BY b.orden DESC, b.id DESC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('banners_ocupantes_activos error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Solicitudes/presupuestos que se solapan con un espacio y carril.
     */
    function banners_solicitudes_espacio(string $placement, int $lane = 1, ?string $desde = null, ?string $hasta = null, int $excluirId = 0): array
    {
        if (!banners_placement_valido($placement)) return [];
        if ($lane < 1) $lane = 1;
        if ($lane > banners_lanes($placement)) return [];
        try {
            $pdo = getDBConnection();
            $params = [$placement, $lane, $excluirId];
            $rango = '';
            if ($desde && $hasta) {
                $rango = ' AND b.fecha_inicio <= ? AND b.fecha_fin >= ?';
                $params[] = $hasta;
                $params[] = $desde;
            }
            $stmt = $pdo->prepare("
                SELECT b.id, b.anunciante, b.titulo, b.estado, b.fecha_inicio, b.fecha_fin,
                       b.ciudad_id, c.nombre AS ciudad_nombre
                FROM banners b
                LEFT JOIN ciudades c ON c.id = b.ciudad_id
                WHERE b.placement = ? AND b.lane = ?
                  AND b.estado IN ('solicitud','presupuesto','pendiente_pago')
                  AND b.id <> ? {$rango}
                ORDER BY b.fecha_inicio ASC, b.id DESC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('banners_solicitudes_espacio error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Registra una impresión (dedupe por cookie 6h, igual que tracking/visita.php).
     */
    function banners_registrar_impresion(int $bannerId, string $placement): void
    {
        if ($bannerId <= 0) return;
        try {
            $cookie = 'bimp_' . $bannerId;
            if (!empty($_COOKIE[$cookie])) return;
            $pdo = getDBConnection();
            $pdo->prepare("
                INSERT INTO banners_stats (banner_id, fecha, impresiones, clicks)
                VALUES (?, CURDATE(), 1, 0)
                ON DUPLICATE KEY UPDATE impresiones = impresiones + 1
            ")->execute([$bannerId]);
            setcookie($cookie, '1', [
                'expires'  => time() + 21600,
                'path'     => '/',
                'secure'   => true,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } catch (Throwable $e) {
            error_log('banners_registrar_impresion error: ' . $e->getMessage());
        }
    }

    /**
     * Registra un click.
     */
    function banners_registrar_click(int $bannerId, string $placement): void
    {
        if ($bannerId <= 0) return;
        try {
            $pdo = getDBConnection();
            $pdo->prepare("
                INSERT INTO banners_stats (banner_id, fecha, impresiones, clicks)
                VALUES (?, CURDATE(), 0, 1)
                ON DUPLICATE KEY UPDATE clicks = clicks + 1
            ")->execute([$bannerId]);
        } catch (Throwable $e) {
            error_log('banners_registrar_click error: ' . $e->getMessage());
        }
    }

    /**
     * Genera un código de acceso al portal del cliente (8 caracteres, único).
     */
    function banners_generar_codigo(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $codigo = '';
            for ($i = 0; $i < 8; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM banners WHERE codigo_acceso = ?");
                $stmt->execute([$codigo]);
                if ((int)$stmt->fetchColumn() === 0) return $codigo;
            } catch (Throwable $e) {
                return $codigo;
            }
        } while (true);
    }

    /**
     * URL segura de redirección (sólo http/https).
     */
    function banners_url_segura(?string $url): string
    {
        $url = trim((string)$url);
        if ($url === '') return '';
        if (!preg_match('#^https?://#i', $url)) return '';
        return $url;
    }

    /**
     * Adapta la imagen del banner a la caja máxima de 1920 x 520 px
     * escalándola proporcionalmente SOLO si excede la caja (nunca amplía):
     * sin recortes, sin bordes y sin franjas.
     * - GIF animado: se conserva tal cual (el slot lo ajusta visualmente).
     * - Resto: se redimensiona con GD y se guarda en WebP (o PNG/JPG de respaldo).
     * Devuelve ['url'=>..., 'width'=>..., 'height'=>..., 'format'=>...].
     */
    function banner_normalizar_imagen(string $tmpPath, string $destDir, string $prefijo = 'banner'): array
    {
        if (!is_dir($destDir)) {
            @mkdir($destDir, 0755, true);
        }
        $destDir = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR;
        $info = @getimagesize($tmpPath);
        if (!$info) {
            throw new Exception('Imagen inválida');
        }
        $w    = (int)$info[0];
        $h    = (int)$info[1];
        $mime = $info['mime'] ?? '';
        if ($w < 1 || $h < 1) {
            throw new Exception('Imagen inválida');
        }

        $maxW = 1920;
        $maxH = 520;

        $guardarOriginal = function (string $path, string $ext) use ($destDir, $prefijo): array {
            $name = $prefijo . '_' . uniqid('', true) . '.' . $ext;
            $dest = $destDir . $name;
            if (!@move_uploaded_file($path, $dest)) {
                if (!@copy($path, $dest)) {
                    throw new Exception('No se pudo guardar la imagen');
                }
            }
            @chmod($dest, 0644);
            return ['url' => '/uploads/banners/' . $name, 'format' => $ext];
        };

        // GIF animado: se conserva tal cual (no se pierde la animación)
        if ($mime === 'image/gif') {
            $r = $guardarOriginal($tmpPath, 'gif');
            return ['url' => $r['url'], 'width' => $w, 'height' => $h, 'format' => $r['format']];
        }

        switch ($mime) {
            case 'image/jpeg': $src = @imagecreatefromjpeg($tmpPath); break;
            case 'image/png':  $src = @imagecreatefrompng($tmpPath); break;
            case 'image/webp': $src = @imagecreatefromwebp($tmpPath); break;
            default: throw new Exception('Formato de imagen no soportado');
        }
        if (!$src) {
            throw new Exception('No se pudo leer la imagen');
        }

        // Escala proporcional para caber dentro de 1920 x 520 (sin ampliar, recortar ni rellenar)
        $scale = min(1.0, $maxW / $w, $maxH / $h);
        $newW = max(1, (int)round($w * $scale));
        $newH = max(1, (int)round($h * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        if (PHP_VERSION_ID < 80500) {
            @imagedestroy($src);
        }

        $name = $prefijo . '_' . uniqid('', true) . '.webp';
        $dest = $destDir . $name;
        $ok = function_exists('imagewebp') ? @imagewebp($dst, $dest, 85) : false;

        if (!$ok) {
            $conAlfa = ($mime === 'image/png' || $mime === 'image/webp');
            $ext = $conAlfa ? 'png' : 'jpg';
            $name = $prefijo . '_' . uniqid('', true) . '.' . $ext;
            $dest = $destDir . $name;
            $ok = $conAlfa ? @imagepng($dst, $dest, 6) : @imagejpeg($dst, $dest, 85);
        }
        if (PHP_VERSION_ID < 80500) {
            @imagedestroy($dst);
        }
        if (!$ok) {
            throw new Exception('No se pudo guardar la imagen');
        }
        @chmod($dest, 0644);

        return ['url' => '/uploads/banners/' . $name, 'width' => $newW, 'height' => $newH, 'format' => pathinfo($name, PATHINFO_EXTENSION)];
    }

    /**
     * Markup del slot (idéntico al que genera el componente React).
     * La imagen se muestra completa y adaptable; si hay varias campañas activas
     * en el mismo espacio/carril, rotan automáticamente cada 5 segundos.
     */
    function banners_html(string $placement, ?string $ciudad = null, string $claseExtra = '', int $lane = 1): string
    {
        $banners = banners_obtener_grupo($placement, $ciudad, $lane);
        if (!$banners) return '';
        if (count($banners) > 1) {
            shuffle($banners);
        }

        $etiqueta = banners_etiqueta_publicidad();
        $clase = trim('banners-slot ' . $claseExtra);
        $estiloImg = 'display:block;width:auto;height:auto;max-width:min(100%,1216px);max-height:clamp(140px,18vw,280px);margin:0 auto';

        $renderBanner = function (array $banner) use ($estiloImg, $etiqueta): string {
            $enlaceSeguro = banners_url_segura((string)($banner['enlace_url'] ?? ''));
            $imagen = htmlspecialchars((string)$banner['imagen_url'], ENT_QUOTES, 'UTF-8');
            $titulo = htmlspecialchars((string)$banner['titulo'], ENT_QUOTES, 'UTF-8');
            $texto = !empty($banner['texto'])
                ? '<span class="block mt-1 text-[11px] text-gray-400">' . htmlspecialchars((string)$banner['texto'], ENT_QUOTES, 'UTF-8') . '</span>'
                : '';
            $contenido = '<img src="' . $imagen . '" alt="' . $titulo . '" loading="lazy" decoding="async" '
                . 'class="mx-auto block" style="' . $estiloImg . '" />';
            $contenido .= $texto;
            $contenido .= '<span class="block mt-1 text-[10px] uppercase tracking-wider text-gray-600">' . htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') . '</span>';

            $idAttr = 'data-banner-id="' . (int)$banner['id'] . '" data-banner-placement="' . htmlspecialchars((string)$banner['placement'], ENT_QUOTES, 'UTF-8') . '"';
            if ($enlaceSeguro !== '') {
                $href = '/api/banners/click.php?id=' . (int)$banner['id'] . '&p=' . rawurlencode((string)$banner['placement']);
                return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="sponsored nofollow noopener" ' . $idAttr . ' class="block group">' . $contenido . '</a>';
            }
            return '<div ' . $idAttr . ' class="block group" style="cursor:default">' . $contenido . '</div>';
        };

        $html = '<div class="' . htmlspecialchars($clase, ENT_QUOTES, 'UTF-8') . '">';

        if (count($banners) === 1) {
            $html .= $renderBanner($banners[0]);
            $html .= '<script>(function(){var sc=document.currentScript;if(!sc)return;var host=sc.parentNode;'
                . 'var a=host.querySelector("[data-banner-id]");var img=host.querySelector("img");if(!a||!img)return;'
                . 'try{var io=new IntersectionObserver(function(e){if(e[0].isIntersecting){io.disconnect();'
                . 'fetch("/api/banners/impresion.php",{method:"POST",headers:{"Content-Type":"application/json"},'
                . 'body:JSON.stringify({banner_id:a.getAttribute("data-banner-id"),placement:a.getAttribute("data-banner-placement")}),keepalive:true}).catch(function(){});}},{threshold:0.5});'
                . 'io.observe(img);}catch(e){}})();</script>';
            $html .= '</div>';
            return $html;
        }

        $slides = '';
        foreach ($banners as $b) {
            $slides .= '<div class="swiper-slide">' . $renderBanner($b) . '</div>';
        }
        $html .= '<div class="swiper banners-swiper"><div class="swiper-wrapper">' . $slides . '</div></div>';
        $html .= '<script>(function(){var sc=document.currentScript;if(!sc)return;var host=sc.parentNode;'
            . 'function init(){'
            . 'if(typeof Swiper==="undefined")return;'
            . 'var el=host.querySelector(".banners-swiper");if(!el||el.swiper)return;'
            . 'var slides=Array.prototype.slice.call(host.querySelectorAll(".swiper-slide [data-banner-id]"));'
            . 'var visible=false;var active=0;var enviados={};'
            . 'function registrar(i){var a=slides[i];if(!a)return;var id=a.getAttribute("data-banner-id");if(enviados[id])return;enviados[id]=1;'
            . 'fetch("/api/banners/impresion.php",{method:"POST",headers:{"Content-Type":"application/json"},'
            . 'body:JSON.stringify({banner_id:id,placement:a.getAttribute("data-banner-placement")}),keepalive:true}).catch(function(){});}'
            . 'var sw=new Swiper(el,{modules:[Swiper.Autoplay,Swiper.EffectFade],effect:"fade",fadeEffect:{crossFade:true},'
            . 'speed:500,rewind:true,allowTouchMove:false,slidesPerView:1,autoHeight:true,'
            . 'autoplay:{delay:5000,disableOnInteraction:false},'
            . 'on:{slideChange:function(s){active=s.realIndex;if(visible)registrar(active);}}});'
            . 'try{var io=new IntersectionObserver(function(e){visible=!!e[0].isIntersecting;if(visible)registrar(active);},{threshold:0.5});io.observe(host);}catch(e){}'
            . '}'
            . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init();'
            . '})();</script>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Texto de la etiqueta "Publicidad" (configurable en Admin > Contenido).
     */
    function banners_etiqueta_publicidad(): string
    {
        static $etiqueta = null;
        if ($etiqueta !== null) return $etiqueta;
        $etiqueta = 'Publicidad';
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = 'banner_etiqueta_publicidad' LIMIT 1");
            $stmt->execute();
            $v = trim((string)($stmt->fetchColumn() ?: ''));
            if ($v !== '') $etiqueta = $v;
        } catch (Throwable $e) {
            // no-op
        }
        return $etiqueta;
    }
}
