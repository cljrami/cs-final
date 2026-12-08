<?php
// public/api/migrations/10_directorio_suscripciones_negocio.php
// Migración idempotente: crea suscripciones_negocio + pagos_negocio y hace backfill
// desde directorio_plan_negocio_usuario / directorio_anuncios (compatibilidad).
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';

try {
    $pdo = getDBConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sqlSql = file_get_contents(__DIR__ . '/10_directorio_suscripciones_negocio.sql');
    // Ejecutar sentencias separadas por punto y coma
    $statements = array_filter(array_map('trim', explode(';', $sqlSql)));
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }

    // Backfill idempotente: crear suscripciones actuales desde directorio_plan_negocio_usuario
    // (una fila "actual" por usuario, sin duplicar si ya existe)
    $pdo->exec("
        INSERT INTO suscripciones_negocio (
            usuario_negocio_id, plan_negocio_id, estado, comprobante_url, motivo_rechazo, notas_admin,
            fecha_solicitud, fecha_aprobacion, fecha_fin, aprobado_por, rechazado_por, actualizado_en
        )
        SELECT
            u.usuario_negocio_id,
            u.plan_negocio_id,
            u.estado_pago,
            u.comprobante_url,
            u.pago_nota,
            NULL,
            u.solicitado_en,
            u.aprobado_en,
            NULL,
            NULL,
            NULL,
            u.actualizado_en
        FROM directorio_plan_negocio_usuario u
        LEFT JOIN suscripciones_negocio s
          ON s.usuario_negocio_id = u.usuario_negocio_id
         AND s.plan_negocio_id = u.plan_negocio_id
        WHERE s.id IS NULL AND u.plan_negocio_id IS NOT NULL
    ");

    // Backfill desde directorio_anuncios que tengan plan asignado y no tengan suscripción correspondiente
    $pdo->exec("
        INSERT INTO suscripciones_negocio (
            usuario_negocio_id, plan_negocio_id, anuncio_id, estado, comprobante_url, motivo_rechazo, notas_admin,
            fecha_solicitud, fecha_aprobacion, fecha_fin, aprobado_por, rechazado_por, actualizado_en
        )
        SELECT
            da.usuario_negocio_id,
            da.plan_negocio_id,
            da.id,
            da.plan_estado_pago,
            da.plan_comprobante_url,
            da.plan_pago_nota,
            NULL,
            da.plan_solicitado_en,
            da.plan_aprobado_en,
            da.fecha_expiracion,
            NULL,
            NULL,
            da.actualizado_en
        FROM directorio_anuncios da
        LEFT JOIN suscripciones_negocio s
          ON s.anuncio_id = da.id
        WHERE s.id IS NULL
          AND da.plan_negocio_id IS NOT NULL
          AND da.usuario_negocio_id IS NOT NULL
    ");

    // Backfill pagos: una fila por suscripción creada/actual que no tenga pago asociado
    $pdo->exec("
        INSERT INTO pagos_negocio (
            suscripcion_negocio_id, usuario_negocio_id, monto, moneda, metodo_pago, estado_pago,
            comprobante_url, notas, creado_en, actualizado_en
        )
        SELECT
            s.id,
            s.usuario_negocio_id,
            COALESCE(p.precio, 0),
            'CLP',
            'transferencia',
            CASE s.estado
                WHEN 'aprobado' THEN 'verificado'
                WHEN 'rechazado' THEN 'rechazado'
                ELSE 'pendiente'
            END,
            s.comprobante_url,
            NULL,
            s.creado_en,
            s.actualizado_en
        FROM suscripciones_negocio s
        LEFT JOIN pagos_negocio pn ON pn.suscripcion_negocio_id = s.id
        JOIN planes_negocio p ON p.id = s.plan_negocio_id
        WHERE pn.id IS NULL
    ");

    // Conteo para respuesta
    $countSuscripciones = (int)$pdo->query("SELECT COUNT(*) FROM suscripciones_negocio")->fetchColumn();
    $countPagos = (int)$pdo->query("SELECT COUNT(*) FROM pagos_negocio")->fetchColumn();

    echo json_encode([
        'success' => true,
        'message' => 'Migración 10 ejecutada',
        'suscripciones_negocio' => $countSuscripciones,
        'pagos_negocio' => $countPagos,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
