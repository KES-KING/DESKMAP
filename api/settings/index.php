<?php

require_once __DIR__ . '/../helpers.php';
ensureLoggedIn();

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        jsonResponse(getSettings());
        break;
    case 'PUT':
        ensureAdmin();
        $payload = getJsonInput();
        updateSettings($payload);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function getSettings(): array
{
    $defaults = ['grid_cols' => 30, 'grid_rows' => 30];
    try {
        $stmt = db()->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('grid_cols', 'grid_rows')");
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        return $defaults;
    }

    $map = [];
    foreach ($rows as $row) {
        if (!isset($row['setting_key'])) {
            continue;
        }
        $map[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
    }

    $cols = (int) ($map['grid_cols'] ?? $defaults['grid_cols']);
    $rowsValue = (int) ($map['grid_rows'] ?? $defaults['grid_rows']);

    return [
        'grid_cols' => max(30, $cols),
        'grid_rows' => max(30, $rowsValue)
    ];
}

function updateSettings(array $data): void
{
    $cols = isset($data['grid_cols']) ? (int) $data['grid_cols'] : 0;
    $rows = isset($data['grid_rows']) ? (int) $data['grid_rows'] : 0;

    if ($cols < 30 || $rows < 30) {
        jsonResponse(['error' => 'Grid minimum degeri 30 olmalidir.'], 400);
    }
    if ($cols > 200 || $rows > 200) {
        jsonResponse(['error' => 'Grid maksimum degeri 200 olmalidir.'], 400);
    }

    try {
        $stmt = db()->query('SELECT COALESCE(MAX(grid_x + width - 1), 1) AS max_x, COALESCE(MAX(grid_y + height - 1), 1) AS max_y FROM desks');
        $limits = $stmt->fetch();
        $maxX = isset($limits['max_x']) ? (int) $limits['max_x'] : 1;
        $maxY = isset($limits['max_y']) ? (int) $limits['max_y'] : 1;
    } catch (Throwable $e) {
        jsonResponse(['error' => 'Grid kontrolu yapilamadi.'], 500);
    }

    if ($cols < $maxX || $rows < $maxY) {
        jsonResponse(
            [
                'error' =>
                    'Grid mevcut masalari kesiyor. Minimum Kolon: ' .
                    max(30, $maxX) .
                    ', Minimum Satir: ' .
                    max(30, $maxY)
            ],
            409
        );
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $upsert = $pdo->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $upsert->execute(['k' => 'grid_cols', 'v' => (string) $cols]);
        $upsert->execute(['k' => 'grid_rows', 'v' => (string) $rows]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['error' => 'Grid ayarlari kaydedilemedi.'], 500);
    }

    jsonResponse(getSettings());
}

