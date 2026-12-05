-- Correos de agencias: recuperación y notificaciones transaccionales
-- Aplicar con public/api/admin/agencias_emails.php o manualmente en MySQL.

CREATE TABLE IF NOT EXISTS `email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `asunto` varchar(200) NOT NULL,
  `cuerpo_html` text NOT NULL,
  `variables_disponibles` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `password_resets`
  MODIFY COLUMN `tipo` ENUM('usuario','escort','agencia') NOT NULL DEFAULT 'usuario';

INSERT IGNORE INTO `email_templates` (`codigo`, `nombre`, `asunto`, `cuerpo_html`, `variables_disponibles`) VALUES
('agencia_bienvenida', 'Bienvenida Agencia', 'Bienvenida a ConsexVIP - Panel de Agencia', '<p>Hola <strong>{{nombre}}</strong>,</p><p>Tu cuenta de agencia ha sido creada correctamente y está pendiente de aprobación.</p><table class="info"><tr><td>Email:</td><td>{{email}}</td></tr></table><p>Ya puedes ingresar a tu panel para completar el perfil de la agencia. La cuenta queda pendiente de aprobación.</p><p><a href="{{site_url}}/login-agencia" class="btn">Ir al panel de agencia</a></p>', '{"nombre":"Nombre de la agencia","email":"Correo electrónico","site_url":"URL del sitio"}'),
('agencia_aprobada', 'Cuenta de Agencia Aprobada', 'Cuenta de Agencia Aprobada - ConsexVIP', '<p>Hola <strong>{{nombre}}</strong>,</p><p>Tu cuenta de agencia ha sido <strong class="text-green">aprobada</strong>.</p><p>Ya puedes ingresar a tu panel y comenzar a publicar avisos.</p><p><a href="{{site_url}}/login-agencia" class="btn">Ingresar al panel</a></p>', '{"nombre":"Nombre de la agencia","site_url":"URL del sitio"}'),
('agencia_rechazada', 'Cuenta de Agencia Rechazada', 'Cuenta de Agencia Rechazada - ConsexVIP', '<p>Hola <strong>{{nombre}}</strong>,</p><p>Lamentamos informarte que tu cuenta de agencia ha sido rechazada.</p><p><strong class="text-amber">Motivo:</strong> {{motivo}}</p><p>Si crees que esto es un error, contacta al soporte.</p>', '{"nombre":"Nombre de la agencia","motivo":"Motivo del rechazo"}'),
('agencia_cuenta_eliminada', 'Cuenta de Agencia Eliminada', 'Cuenta de Agencia Eliminada - ConsexVIP', '<p>Hola <strong>{{nombre}}</strong>,</p><p>Tu cuenta de agencia y sus datos fueron eliminados.</p><p>Si no realizaste esta acción, contacta al soporte.</p>', '{"nombre":"Nombre de la agencia"}'),
('agencia_recovery', 'Recuperación de Contraseña Agencia', 'Recuperación de Contraseña - Agencia', '<p>Recibimos una solicitud para restablecer la contraseña de tu cuenta de agencia.</p><p class="text-center"><a href="{{reset_url}}" class="btn">Restablecer Contraseña</a></p><p>Este enlace expira en 1 hora. Si no solicitaste este cambio, ignora este correo.</p><p class="fallback">{{reset_url}}</p>', '{"reset_url":"Enlace para restablecer","site_url":"URL del sitio"}');

INSERT IGNORE INTO `configuracion` (`clave`, `valor`, `tipo`, `descripcion`) VALUES
('notify_agencias', '1', 'boolean', 'Notificar nueva agencia registrada o cuenta eliminada'),
('notify_avisos_agencia', '1', 'boolean', 'Notificar nuevo aviso de agencia pendiente'),
('notify_pagos_agencia', '1', 'boolean', 'Notificar nueva solicitud de plan de agencia');
