<?php
/**
 * public/api/directorio/validar.php
 * Funciones de validación para endpoints del directorio de negocios.
 * Reutilizable en cualquier endpoint que reciba parámetros de usuario.
 */

require_once __DIR__ . '/../bootstrap.php';

if (!function_exists('validarRequerido')) {
    /**
     * Valida que un campo no esté vacío.
     * Retorna null si es válido, o un mensaje de error.
     */
    function validarRequerido(?string $valor, string $nombre): ?string {
        if ($valor === null || trim((string)$valor) === '') {
            return "El campo '$nombre' es requerido";
        }
        return null;
    }

    /**
     * Valida longitud máxima de un string.
     */
    function validarLongitudMaxima(string $valor, int $max, string $nombre): ?string {
        if (strlen($valor) > $max) {
            return "El campo '$nombre' no debe exceder los $max caracteres";
        }
        return null;
    }

    /**
     * Valida formato de email.
     */
    function validarEmail(?string $email): ?string {
        if ($email === null || trim($email) === '') {
            return null; // opcional y vacío: válido
        }
        if (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            return 'El formato del correo electrónico es inválido';
        }
        return null;
    }

    /**
     * Valida teléfono (7-20 dígitos, puede llevar + al inicio).
     */
    function validarTelefono(?string $tel): ?string {
        if ($tel === null || trim($tel) === '') {
            return null; // opcional y vacío: válido
        }
        $limpio = preg_replace('/[\s\-\(\)]/', '', $tel);
        if (!preg_match('/^\+?\d{7,20}$/', $limpio)) {
            return 'El número de teléfono es inválido';
        }
        return null;
    }

    /**
     * Valida slug (slugify: letras, números y guiones).
     */
    function validarSlug(string $slug): ?string {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            return 'El slug solo puede contener letras minúsculas, números y guiones';
        }
        return null;
    }

    /**
     * Valida URL opcional.
     */
    function validarUrl(?string $url): ?string {
        if ($url === null || trim($url) === '') {
            return null;
        }
        if (!filter_var(trim($url), FILTER_VALIDATE_URL)) {
            return 'La URL es inválida';
        }
        return null;
    }

    /**
     * Valida URL de imagen opcional.
     * Acepta URLs absolutas http(s) y rutas relativas seguras de /uploads/.
     */
    function validarImagenUrl(?string $url): ?string {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $url = trim($url);
        if (str_contains($url, '..') || str_contains($url, "\0")) {
            return 'La URL de la imagen es inválida';
        }
        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL)
                ? null
                : 'La URL de la imagen es inválida';
        }
        if (preg_match('#^/uploads/[A-Za-z0-9._/-]+\.(?:jpe?g|png|gif|webp)$#i', $url)) {
            return null;
        }
        return 'La URL de la imagen es inválida';
    }

    /**
     * Valida Instagram (usuario sin @).
     */
    function validarInstagram(?string $ig): ?string {
        if ($ig === null || trim($ig) === '') {
            return null;
        }
        $limpio = ltrim(trim($ig), '@');
        if (!preg_match('/^[a-zA-Z0-9_.]{1,30}$/', $limpio)) {
            return 'El usuario de Instagram es inválido';
        }
        return null;
    }

    /**
     * Responde con error 400 y lista de errores de validación.
     */
    function responderErrorValidacion(array $errores): void {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => 'Validación fallida',
            'errores' => $errores
        ]);
        exit;
    }
}