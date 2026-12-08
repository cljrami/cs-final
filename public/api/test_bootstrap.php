<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../bootstrap.php';
echo json_encode(['success' => true, 'bootstrap' => 'ok']);
