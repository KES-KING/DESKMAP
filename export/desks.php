<?php

require_once __DIR__ . '/../lib/Auth.php';
require_once __DIR__ . '/../lib/Database.php';
require_once __DIR__ . '/../lib/Xlsx.php';

Auth::requireLogin();

$stmt = Database::getConnection()->query(
    'SELECT d.name, d.grid_x, d.grid_y, d.width, d.height, g.color_hex
     FROM desks d
     LEFT JOIN desk_groups g ON g.id = d.group_id
     ORDER BY d.grid_y, d.grid_x'
);
$desks = $stmt->fetchAll();

$groupsStmt = Database::getConnection()->query('SELECT name, color_hex FROM desk_groups ORDER BY name');
$groups = $groupsStmt->fetchAll();

$gridCols = 30;
$gridRows = 30;
try {
    $settingsStmt = Database::getConnection()->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('grid_cols', 'grid_rows')");
    $settingsStmt->execute();
    $settings = $settingsStmt->fetchAll();
    foreach ($settings as $row) {
        $key = (string) ($row['setting_key'] ?? '');
        $value = isset($row['setting_value']) ? (int) $row['setting_value'] : 0;
        if ($key === 'grid_cols') {
            $gridCols = max(30, $value);
        }
        if ($key === 'grid_rows') {
            $gridRows = max(30, $value);
        }
    }
} catch (Throwable $e) {
    // ignore, fallback to defaults
}

try {
    $xlsxPath = Xlsx::createDeskLayoutFile($desks, $gridCols, $gridRows, $groups);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'XLSX olusturulamadi.';
    exit;
}

$filename = 'deskmap_' . date('Ymd_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($xlsxPath));
header('Cache-Control: no-store, max-age=0');

readfile($xlsxPath);
@unlink($xlsxPath);
exit;
