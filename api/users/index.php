<?php

require_once __DIR__ . '/../helpers.php';
ensureAdmin();

Auth::start();
$currentUser = Auth::user();
$currentUserId = isset($currentUser['id']) ? (int) $currentUser['id'] : 0;

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

switch ($method) {
    case 'GET':
        jsonResponse(listUsers());
        break;
    case 'POST':
        $payload = getJsonInput();
        createUser($payload);
        break;
    case 'PUT':
        if (!$id) {
            jsonResponse(['error' => 'Guncelleme icin id zorunlu'], 400);
        }
        $payload = getJsonInput();
        updateUser($id, $payload, $currentUserId);
        break;
    case 'DELETE':
        if (!$id) {
            jsonResponse(['error' => 'Silme icin id zorunlu'], 400);
        }
        deleteUser($id, $currentUserId);
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function listUsers(): array
{
    $stmt = db()->query('SELECT id, username, role, created_at FROM users ORDER BY username');
    $rows = $stmt->fetchAll();
    return array_map('normalizeUser', $rows);
}

function normalizeUser(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'role' => $row['role'],
        'created_at' => $row['created_at']
    ];
}

function findUser(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, username, role, created_at FROM users WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ? normalizeUser($row) : null;
}

function normalizeRole(string $role): string
{
    $role = strtolower(trim($role));
    return in_array($role, ['admin', 'viewer'], true) ? $role : 'viewer';
}

function isLastAdminExcluding(int $excludeId): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND id <> :id");
    $stmt->execute(['id' => $excludeId]);
    return (int) $stmt->fetchColumn() === 0;
}

function createUser(array $data): void
{
    $username = isset($data['username']) ? trim((string) $data['username']) : '';
    $password = isset($data['password']) ? (string) $data['password'] : '';
    $role = normalizeRole(isset($data['role']) ? (string) $data['role'] : 'viewer');

    if ($username === '') {
        jsonResponse(['error' => 'Kullanici adi zorunlu.'], 400);
    }
    if (strlen($username) > 60) {
        jsonResponse(['error' => 'Kullanici adi cok uzun.'], 400);
    }
    if ($password === '' || strlen($password) < 6) {
        jsonResponse(['error' => 'Sifre en az 6 karakter olmali.'], 400);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!$hash) {
        jsonResponse(['error' => 'Sifre olusturulamadi.'], 500);
    }

    try {
        $stmt = db()->prepare('INSERT INTO users (username, password_hash, role) VALUES (:u, :p, :r)');
        $stmt->execute(['u' => $username, 'p' => $hash, 'r' => $role]);
        jsonResponse(findUser((int) db()->lastInsertId()), 201);
    } catch (Throwable $e) {
        jsonResponse(['error' => 'Kullanici eklenemedi (kullanici adi kullaniliyor olabilir).'], 409);
    }
}

function updateUser(int $id, array $data, int $currentUserId): void
{
    $current = findUser($id);
    if (!$current) {
        jsonResponse(['error' => 'Kullanici bulunamadi.'], 404);
    }

    if ($id === $currentUserId && array_key_exists('role', $data)) {
        jsonResponse(['error' => 'Kendi yetkinizi bu ekrandan degistiremezsiniz.'], 409);
    }

    $fields = [];
    $params = ['id' => $id];

    if (array_key_exists('role', $data)) {
        $nextRole = normalizeRole((string) $data['role']);
        if ($current['role'] === 'admin' && $nextRole !== 'admin' && isLastAdminExcluding($id)) {
            jsonResponse(['error' => 'Son admin kullanicinin yetkisi dusurulemez.'], 409);
        }
        $fields[] = 'role = :role';
        $params['role'] = $nextRole;
    }

    if (array_key_exists('password', $data)) {
        $password = (string) $data['password'];
        if ($password !== '') {
            if (strlen($password) < 6) {
                jsonResponse(['error' => 'Sifre en az 6 karakter olmali.'], 400);
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if (!$hash) {
                jsonResponse(['error' => 'Sifre olusturulamadi.'], 500);
            }
            $fields[] = 'password_hash = :password_hash';
            $params['password_hash'] = $hash;
        }
    }

    if (!$fields) {
        jsonResponse(['error' => 'Guncellenecek alan yok.'], 400);
    }

    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id';
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
    } catch (Throwable $e) {
        jsonResponse(['error' => 'Kullanici guncellenemedi.'], 500);
    }

    jsonResponse(findUser($id));
}

function deleteUser(int $id, int $currentUserId): void
{
    if ($id === $currentUserId) {
        jsonResponse(['error' => 'Kendi kullanicinizi silemezsiniz.'], 409);
    }

    $current = findUser($id);
    if (!$current) {
        jsonResponse(['error' => 'Kullanici bulunamadi.'], 404);
    }

    if ($current['role'] === 'admin' && isLastAdminExcluding($id)) {
        jsonResponse(['error' => 'Son admin kullanici silinemez.'], 409);
    }

    try {
        $stmt = db()->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
    } catch (Throwable $e) {
        jsonResponse(['error' => 'Kullanici silinemedi.'], 500);
    }

    jsonResponse(['message' => 'Kullanici silindi.']);
}

