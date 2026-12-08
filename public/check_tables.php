<?php
require __DIR__ . '/api/bootstrap.php';
$pdo = getDBConnection();
$stmt = $pdo->query('SHOW TABLES');
while ($row = $stmt->fetch()) {
    echo $row[0] . "\n";
}