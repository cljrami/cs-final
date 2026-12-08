<?php
header('Content-Type: text/plain; charset=utf-8');
$path = __DIR__ . '/fix_fecha_fin_agencias.php';
if (file_exists($path)) {
    echo file_get_contents($path);
} else {
    echo 'FILE NOT FOUND: ' . $path;
}
