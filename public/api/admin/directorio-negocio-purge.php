<?php
// public/api/admin/directorio-negocio-purge.php
// Helper: eliminación definitiva de un negocio del directorio.
// Borra todos sus avisos, fotos, suscripciones, pagos, selección de plan, cuenta de acceso
// y archivos asociados (fotos, comprobantes y logo). La papelera (soft delete) NO usa esto.

if (!function_exists('purgarNegocioDirectorio')) {

    function directorioPurgeTablaExiste(PDO $pdo, string $tabla): bool
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $stmt->execute([$tabla]);
        return (int)$stmt->fetchColumn() > 0;
    }

    function directorioPurgeEliminarArchivo(?string $baseDir, string $prefijo, string $url): void
    {
        $url = trim($url);
        if ($url === '' || !$baseDir || strpos($url, $prefijo) !== 0) return;

        $rel = substr($url, strlen($prefijo));
        if ($rel === '' || strpos($rel, '..') !== false) return;

        $file = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $real = realpath($file);
        $baseReal = realpath($baseDir);
        if ($real === false || $baseReal === false) return;
        if (strpos($real, $baseReal . DIRECTORY_SEPARATOR) !== 0) return;
        if (is_file($real)) @unlink($real);
    }

    /**
     * Elimina un negocio completo por usuario_negocio_id.
     * No exige que el aviso esté en papelera: también se usa desde
     * Suscripciones de Negocio para limpiar negocios sin aviso.
     *
     * @return array{success:bool,status?:int,error?:string,message?:string,usuario_negocio_id?:int,avisos_eliminados?:int,fotos_eliminadas?:int,suscripciones_eliminadas?:int,pagos_eliminados?:int}
     */
    function purgarNegocioDirectorioPorUsuario(PDO $pdo, int $usuarioId, int $adminId, ?string $ip, string $origen = 'usuario'): array
    {
        if ($usuarioId <= 0) {
            return ['success' => false, 'status' => 400, 'error' => 'ID de negocio no válido'];
        }

        $usuarioStmt = $pdo->prepare("SELECT nombre, email FROM usuarios_negocios WHERE id = ? LIMIT 1");
        $usuarioStmt->execute([$usuarioId]);
        $usuario = $usuarioStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $anunciosStmt = $pdo->prepare("SELECT id, nombre_negocio, logo_url, plan_comprobante_url FROM directorio_anuncios WHERE usuario_negocio_id = ?");
        $anunciosStmt->execute([$usuarioId]);
        $anuncios = $anunciosStmt->fetchAll(PDO::FETCH_ASSOC);

        $avisoIds = array_map(static fn($a) => (int)$a['id'], $anuncios);
        $fotos = [];
        if (count($avisoIds) > 0) {
            $in = implode(',', array_fill(0, count($avisoIds), '?'));
            $fotosStmt = $pdo->prepare("SELECT url FROM directorio_fotos WHERE aviso_id IN ($in)");
            $fotosStmt->execute($avisoIds);
            $fotos = $fotosStmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $archivosUploads = $fotos;
        $logos = [];
        foreach ($anuncios as $a) {
            if (!empty($a['plan_comprobante_url'])) $archivosUploads[] = $a['plan_comprobante_url'];
            if (!empty($a['logo_url'])) $logos[] = $a['logo_url'];
        }

        foreach (['suscripciones_negocio', 'pagos_negocio', 'directorio_plan_negocio_usuario'] as $tabla) {
            if (!directorioPurgeTablaExiste($pdo, $tabla)) continue;
            $comprobantesStmt = $pdo->prepare("SELECT comprobante_url FROM $tabla WHERE usuario_negocio_id = ? AND comprobante_url IS NOT NULL AND comprobante_url <> ''");
            $comprobantesStmt->execute([$usuarioId]);
            foreach ($comprobantesStmt->fetchAll(PDO::FETCH_COLUMN) as $urlComprobante) {
                $archivosUploads[] = $urlComprobante;
            }
        }

        $archivosUploads = array_values(array_unique(array_filter($archivosUploads)));
        $logos = array_values(array_unique(array_filter($logos)));

        $suscripcionesEliminadas = 0;
        $pagosEliminados = 0;

        $pdo->beginTransaction();
        try {
            if (count($avisoIds) > 0) {
                $in = implode(',', array_fill(0, count($avisoIds), '?'));
                if (directorioPurgeTablaExiste($pdo, 'directorio_fotos')) {
                    $pdo->prepare("DELETE FROM directorio_fotos WHERE aviso_id IN ($in)")->execute($avisoIds);
                }
                if (directorioPurgeTablaExiste($pdo, 'directorio_comentarios')) {
                    $pdo->prepare("DELETE FROM directorio_comentarios WHERE aviso_id IN ($in)")->execute($avisoIds);
                }
                $pdo->prepare("DELETE FROM directorio_anuncios WHERE usuario_negocio_id = ?")->execute([$usuarioId]);
            }

            if (directorioPurgeTablaExiste($pdo, 'directorio_plan_negocio_usuario')) {
                $pdo->prepare("DELETE FROM directorio_plan_negocio_usuario WHERE usuario_negocio_id = ?")->execute([$usuarioId]);
            }

            // Deletes explícitos: no dependemos de que las FKs CASCADE existan en producción.
            if (directorioPurgeTablaExiste($pdo, 'pagos_negocio')) {
                $stmtPagos = $pdo->prepare("DELETE FROM pagos_negocio WHERE usuario_negocio_id = ?");
                $stmtPagos->execute([$usuarioId]);
                $pagosEliminados = $stmtPagos->rowCount();
            }
            if (directorioPurgeTablaExiste($pdo, 'suscripciones_negocio')) {
                $stmtSn = $pdo->prepare("DELETE FROM suscripciones_negocio WHERE usuario_negocio_id = ?");
                $stmtSn->execute([$usuarioId]);
                $suscripcionesEliminadas = $stmtSn->rowCount();
            }

            $pdo->prepare("DELETE FROM usuarios_negocios WHERE id = ?")->execute([$usuarioId]);

            $pdo->prepare("
                INSERT INTO logs_auditoria (usuario_id, escort_id, accion, tabla_afectada, registro_id, datos_anteriores, datos_nuevos, ip_address)
                VALUES (?, NULL, 'eliminar_negocio_definitivo', 'usuarios_negocios', ?, ?, ?, ?)
            ")->execute([
                $adminId > 0 ? $adminId : null,
                $usuarioId,
                json_encode([
                    'usuario_negocio_id' => $usuarioId,
                    'nombre' => $usuario['nombre'] ?? '',
                    'email' => $usuario['email'] ?? '',
                    'origen' => $origen,
                    'anuncios' => array_map(static function ($a) {
                        return ['id' => (int)$a['id'], 'nombre_negocio' => $a['nombre_negocio']];
                    }, $anuncios),
                ]),
                json_encode([
                    'nombre' => $usuario['nombre'] ?? '',
                    'avisos_eliminados' => count($anuncios),
                    'fotos_eliminadas' => count($fotos),
                    'suscripciones_eliminadas' => $suscripcionesEliminadas,
                    'pagos_eliminados' => $pagosEliminados,
                ]),
                $ip,
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        $uploadsBase = realpath(__DIR__ . '/../directorio/uploads');
        $logosBase = realpath(__DIR__ . '/../../uploads/negocios');
        if ($uploadsBase) {
            foreach ($archivosUploads as $urlArchivo) {
                directorioPurgeEliminarArchivo($uploadsBase, '/api/directorio/uploads/', (string)$urlArchivo);
            }
        }
        if ($logosBase) {
            foreach ($logos as $urlLogo) {
                directorioPurgeEliminarArchivo($logosBase, '/uploads/negocios/', (string)$urlLogo);
            }
        }

        return [
            'success' => true,
            'message' => 'Negocio eliminado definitivamente',
            'usuario_negocio_id' => $usuarioId,
            'avisos_eliminados' => count($anuncios),
            'fotos_eliminadas' => count($fotos),
            'suscripciones_eliminadas' => $suscripcionesEliminadas,
            'pagos_eliminados' => $pagosEliminados,
        ];
    }

    /**
     * @return array{success:bool,status?:int,error?:string,message?:string,usuario_negocio_id?:int,avisos_eliminados?:int,fotos_eliminadas?:int,suscripciones_eliminadas?:int,pagos_eliminados?:int}
     */
    function purgarNegocioDirectorio(PDO $pdo, int $avisoId, int $adminId, ?string $ip): array
    {
        $stmt = $pdo->prepare("SELECT id, usuario_negocio_id, estado FROM directorio_anuncios WHERE id = ? LIMIT 1");
        $stmt->execute([$avisoId]);
        $aviso = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$aviso) {
            return ['success' => false, 'status' => 404, 'error' => 'Anuncio no encontrado'];
        }
        if ($aviso['estado'] !== 'eliminado') {
            return ['success' => false, 'status' => 400, 'error' => 'El anuncio debe estar en la papelera para eliminarlo definitivamente'];
        }

        $usuarioId = (int)$aviso['usuario_negocio_id'];
        if ($usuarioId <= 0) {
            return ['success' => false, 'status' => 400, 'error' => 'El anuncio no tiene un negocio asociado'];
        }

        return purgarNegocioDirectorioPorUsuario($pdo, $usuarioId, $adminId, $ip, 'anuncio');
    }
}
