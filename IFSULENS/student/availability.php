<?php
/**
 * Endpoint JSON: alat mana yang tidak tersedia pada rentang waktu tertentu.
 * GET ?from=2026-12-01T10:00&to=2026-12-02T10:00
 */
define('NO_I18N', true);
require '../config.php';
require_role($pdo, ['student'], '../');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$from = parse_local_datetime($_GET['from'] ?? '');
$to   = parse_local_datetime($_GET['to'] ?? '');
if (!$from || !$to || $to <= $from) {
    echo json_encode(['unavailable' => []]);
    exit;
}

sync_overdue($pdo);
$ids = $pdo->query('SELECT id FROM equipments')->fetchAll(PDO::FETCH_COLUMN);
$list = unavailable_equipment($pdo, $ids, $from->format('Y-m-d H:i:00'), $to->format('Y-m-d H:i:00'));

echo json_encode([
    'unavailable' => array_map(fn($u) => ['id' => $u['id'], 'reason' => $u['reason']], $list),
]);
