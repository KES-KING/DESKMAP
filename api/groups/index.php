<?php

require_once __DIR__ . '/../helpers.php';
ensureLoggedIn();

$method = $_SERVER['REQUEST_METHOD'];

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

switch ($method) {
    case 'GET':
        if ($id) {
            $group = findGroup($id);
            if (!$group) {
                jsonResponse(['error' => 'Grup bulunamadi'], 404);
            }
            jsonResponse($group);
        }
        jsonResponse(listGroups());
        break;
    case 'POST':
        ensureAdmin();
        $payload = getJsonInput();
        createGroup($payload);
        break;
    case 'PUT':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Grup guncellemek icin id zorunlu'], 400);
        }
        $payload = getJsonInput();
        updateGroup($id, $payload);
        break;
    case 'DELETE':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Silinecek grup icin id zorunlu'], 400);
        }
        deleteGroup($id);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function listGroups(): array
{
    $stmt = db()->query('SELECT id, name, color_hex FROM desk_groups ORDER BY name');
    $rows = $stmt->fetchAll();
    return array_map('normalizeGroup', $rows);
}

function findGroup(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, name, color_hex FROM desk_groups WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ? normalizeGroup($row) : null;
}

function normalizeGroup(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'color_hex' => $row['color_hex']
    ];
}

function createGroup(array $data): void
{
    $name = isset($data['name']) ? trim((string) $data['name']) : '';
    $color = isset($data['color_hex']) ? trim((string) $data['color_hex']) : '';

    if ($name === '') {
        jsonResponse(['error' => 'name zorunlu'], 400);
    }

    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        jsonResponse(['error' => 'color_hex formati gecersiz (#RRGGBB)'], 400);
    }

    $stmt = db()->prepare('INSERT INTO desk_groups (name, color_hex) VALUES (:name, :color)');
    $stmt->execute([
        'name' => $name,
        'color' => strtolower($color)
    ]);

    jsonResponse(findGroup((int) db()->lastInsertId()), 201);
}

function updateGroup(int $id, array $data): void
{
    $current = findGroup($id);
    if (!$current) {
        jsonResponse(['error' => 'Grup bulunamadi'], 404);
    }

    $fields = [];
    $params = ['id' => $id];

    if (array_key_exists('name', $data)) {
        $name = trim((string) $data['name']);
        if ($name === '') {
            jsonResponse(['error' => 'name zorunlu'], 400);
        }
        $fields[] = 'name = :name';
        $params['name'] = $name;
    }

    if (array_key_exists('color_hex', $data)) {
        $color = trim((string) $data['color_hex']);
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            jsonResponse(['error' => 'color_hex formati gecersiz (#RRGGBB)'], 400);
        }
        $fields[] = 'color_hex = :color_hex';
        $params['color_hex'] = strtolower($color);
    }

    if (!$fields) {
        jsonResponse(['error' => 'Guncellenecek alan bulunamadi'], 400);
    }

    $stmt = db()->prepare('UPDATE desk_groups SET ' . implode(', ', $fields) . ' WHERE id = :id');
    $stmt->execute($params);

    jsonResponse(findGroup($id));
}

function deleteGroup(int $id): void
{
    $current = findGroup($id);
    if (!$current) {
        jsonResponse(['error' => 'Grup bulunamadi'], 404);
    }

    $stmt = db()->prepare('SELECT COUNT(*) FROM desks WHERE group_id = :id');
    $stmt->execute(['id' => $id]);
    $count = (int) $stmt->fetchColumn();

    if ($count > 0) {
        jsonResponse(['error' => 'Bu gruba atanmis masa var. Once masalari gruptan cikarin.'], 409);
    }

    try {
        $delete = db()->prepare('DELETE FROM desk_groups WHERE id = :id');
        $delete->execute(['id' => $id]);
    } catch (Throwable $e) {
        jsonResponse(['error' => 'Grup silinemedi.'], 500);
    }

    jsonResponse(['message' => 'Grup silindi']);
}
