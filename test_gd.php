<?php
echo 'GD: ' . (extension_loaded('gd') ? 'SÍ' : 'NO') . "\n";
echo 'PHP: ' . phpversion() . "\n";
if (extension_loaded('gd')) {
    $info = gd_info();
    echo 'GD Version: ' . ($info['GD Version'] ?? 'desconocida') . "\n";
    echo 'JPEG Support: ' . ($info['JPEG Support'] ? 'SÍ' : 'NO') . "\n";
    echo 'PNG Support: ' . ($info['PNG Support'] ? 'SÍ' : 'NO') . "\n";
    echo 'WebP Support: ' . ($info['WebP Support'] ? 'SÍ' : 'NO') . "\n";
    echo 'GIF Support: ' . ($info['GIF Support'] ? 'SÍ' : 'NO') . "\n";
}
echo 'allow_url_fopen: ' . (ini_get('allow_url_fopen') ? 'SÍ' : 'NO') . "\n";
echo 'DOCUMENT_ROOT: ' . ($_SERVER['DOCUMENT_ROOT'] ?? 'no definido') . "\n";
