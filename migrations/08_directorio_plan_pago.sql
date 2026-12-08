-- Migración 08: columnas de plan/pago para directorio_anuncios (negocio)
-- Agrega: plan_estado_pago, plan_comprobante_url, plan_pago_nota, plan_solicitado_en, plan_aprobado_en
-- Estados de plan_estado_pago: sin_plan | pendiente_comprobante | comprobante_subido | aprobado | rechazado
ALTER TABLE directorio_anuncios
    ADD COLUMN IF NOT EXISTS plan_estado_pago VARCHAR(40) NULL DEFAULT NULL COMMENT 'sin_plan|pendiente_comprobante|comprobante_subido|aprobado|rechazado',
    ADD COLUMN IF NOT EXISTS plan_comprobante_url VARCHAR(500) NULL,
    ADD COLUMN IF NOT EXISTS plan_pago_nota TEXT NULL,
    ADD COLUMN IF NOT EXISTS plan_solicitado_en DATETIME NULL,
    ADD COLUMN IF NOT EXISTS plan_aprobado_en DATETIME NULL;

-- Backfill: anuncios que ya tienen plan y están aprobados quedan con plan_estado_pago = aprobado
UPDATE directorio_anuncios
SET plan_estado_pago = 'aprobado',
    plan_aprobado_en = COALESCE(plan_aprobado_en, actualizado_en)
WHERE plan_negocio_id IS NOT NULL
  AND estado = 'aprobado';
