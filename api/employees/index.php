<?php

require_once __DIR__ . '/../helpers.php';
ensureLoggedIn();

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

switch ($method) {
    case 'GET':
        if ($id) {
            $employee = findEmployee($id);
            if (!$employee) {
                jsonResponse(['error' => 'Calisan bulunamadi'], 404);
            }
            jsonResponse($employee);
        }
        jsonResponse(listEmployees());
        break;
    case 'POST':
        ensureAdmin();
        $payload = getJsonInput();
        createEmployee($payload);
        break;
    case 'PUT':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Guncelleme icin id gereklidir'], 400);
        }
        $payload = getJsonInput();
        updateEmployee($id, $payload);
        break;
    case 'DELETE':
        ensureAdmin();
        if (!$id) {
            jsonResponse(['error' => 'Silme icin id gereklidir'], 400);
        }
        deleteEmployee($id);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function listEmployees(): array
{
    $stmt = db()->query('SELECT * FROM employees ORDER BY full_name');
    $rows = $stmt->fetchAll();
    return array_map('normalizeEmployee', $rows);
}

function findEmployee(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM employees WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ? normalizeEmployee($row) : null;
}

function normalizeEmployee(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'full_name' => $row['full_name'],
        'title' => $row['title']
    ];
}

function createEmployee(array $data): void
{
    if (empty($data['full_name']) || empty($data['title'])) {
        jsonResponse(['error' => 'full_name ve title zorunludur'], 400);
    }
    $stmt = db()->prepare('INSERT INTO employees (full_name, title) VALUES (:name, :title)');
    $stmt->execute([
        'name' => $data['full_name'],
        'title' => $data['title']
    ]);
    jsonResponse(findEmployee((int) db()->lastInsertId()), 201);
}

function updateEmployee(int $id, array $data): void
{
    $fields = [];
    $params = ['id' => $id];
    foreach (['full_name', 'title'] as $field) {
        if (!empty($data[$field])) {
            $fields[] = "{$field} = :{$field}";
            $params[$field] = $data[$field];
        }
    }
    if (!$fields) {
        jsonResponse(['error' => 'Guncellenecek alan bulunamadi'], 400);
    }
    $sql = 'UPDATE employees SET ' . implode(', ', $fields) . ' WHERE id = :id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    jsonResponse(findEmployee($id));
}

function deleteEmployee(int $id): void
{
    $stmt = db()->prepare('DELETE FROM employees WHERE id = :id');
    $stmt->execute(['id' => $id]);
    jsonResponse(['message' => 'Calisan silindi']);
}
