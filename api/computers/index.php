<?php

require_once __DIR__ . '/../helpers.php';
ensureLoggedIn();

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

switch ($method) {
    case 'GET':
        if ($id) {
            $computer = findComputer($id);
            if (!$computer) {
                jsonResponse(['error' => 'Bilgisayar bulunamadi'], 404);
            }
            jsonResponse($computer);
        }
        jsonResponse(listComputers());
        break;
    case 'POST':
        ensureAdmin();
        $payload = getJsonInput();
        createComputer($payload);
        break;
    case 'PUT':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Guncelleme icin id gerekli'], 400);
        }
        $payload = getJsonInput();
        updateComputer($id, $payload);
        break;
    case 'DELETE':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Silme icin id gerekli'], 400);
        }
        deleteComputer($id);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function listComputers(): array
{
    $stmt = db()->query('SELECT * FROM computers');
    $rows = $stmt->fetchAll();
    usort($rows, function ($a, $b) {
        return strnatcasecmp($a['inventory_number'], $b['inventory_number']);
    });
    return array_map('normalizeComputer', $rows);
}

function findComputer(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM computers WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ? normalizeComputer($row) : null;
}

function normalizeComputer(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'inventory_number' => $row['inventory_number'],
        'brand' => $row['brand'],
        'model' => $row['model'],
        'cpu' => $row['cpu'],
        'ram' => $row['ram'],
        'disk' => $row['disk'],
        'os' => $row['os'],
        'serial_number' => $row['serial_number']
    ];
}

function createComputer(array $data): void
{
    $required = ['inventory_number', 'brand', 'model', 'cpu', 'ram', 'disk', 'os'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            jsonResponse(['error' => sprintf('%s zorunlu', $field)], 400);
        }
    }

    $serial = null;
    if (array_key_exists('serial_number', $data)) {
        $serialValue = is_string($data['serial_number']) ? trim($data['serial_number']) : $data['serial_number'];
        $serial = $serialValue === '' ? null : $serialValue;
    }

    $stmt = db()->prepare('INSERT INTO computers (inventory_number, brand, model, cpu, ram, disk, os, serial_number) VALUES (:inv, :brand, :model, :cpu, :ram, :disk, :os, :serial)');
    $stmt->execute([
        'inv' => $data['inventory_number'],
        'brand' => $data['brand'],
        'model' => $data['model'],
        'cpu' => $data['cpu'],
        'ram' => $data['ram'],
        'disk' => $data['disk'],
        'os' => $data['os'],
        'serial' => $serial
    ]);
    jsonResponse(findComputer((int) db()->lastInsertId()), 201);
}

function updateComputer(int $id, array $data): void
{
    $fields = [];
    $params = ['id' => $id];
    foreach (['inventory_number', 'brand', 'model', 'cpu', 'ram', 'disk', 'os'] as $field) {
        if (!empty($data[$field])) {
            $fields[] = "{$field} = :{$field}";
            $params[$field] = $data[$field];
        }
    }

    if (array_key_exists('serial_number', $data)) {
        $serialValue = is_string($data['serial_number']) ? trim($data['serial_number']) : $data['serial_number'];
        $fields[] = "serial_number = :serial_number";
        $params['serial_number'] = $serialValue === '' ? null : $serialValue;
    }

    if (!$fields) {
        jsonResponse(['error' => 'Guncellenecek alan bulunamadi'], 400);
    }
    $sql = 'UPDATE computers SET ' . implode(', ', $fields) . ' WHERE id = :id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    jsonResponse(findComputer($id));
}

function deleteComputer(int $id): void
{
    $stmt = db()->prepare('DELETE FROM computers WHERE id = :id');
    $stmt->execute(['id' => $id]);
    jsonResponse(['message' => 'Bilgisayar silindi']);
}
