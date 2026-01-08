<?php

require_once __DIR__ . '/../helpers.php';
ensureLoggedIn();

$method = $_SERVER['REQUEST_METHOD'];
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$action = $_GET['action'] ?? null;

switch ($method) {
    case 'GET':
        if ($id) {
            $desk = findDesk($id);
            if (!$desk) {
                jsonResponse(['error' => 'Masa bulunamadi'], 404);
            }
            jsonResponse($desk);
        }
        jsonResponse(listDesks());
        break;
    case 'POST':
        ensureAdmin();
        $payload = getJsonInput();
        if ($action === 'assign') {
            assignDesk($payload);
        } else {
            createDesk($payload);
        }
        break;
    case 'PUT':
        ensureAdmin();
        $payload = getJsonInput();
        if (($payload['action'] ?? null) === 'assignment') {
            updateAssignment($payload);
        } else {
            if (!$id) {
                jsonResponse(['error' => 'Masayi guncellemek icin id zorunlu'], 400);
            }
            updateDesk($id, $payload);
        }
        break;
    case 'DELETE':
        ensureAdmin();
        if ($action === 'vacate') {
            $deskId = $id ?? (int) ($_GET['desk_id'] ?? 0);
            vacateDesk($deskId);
        } else {
            if (!$id) {
                jsonResponse(['error' => 'Silinecek masa bulunamadi'], 400);
            }
            deleteDesk($id);
        }
        break;
    default:
        jsonResponse(['error' => 'Yontem desteklenmiyor'], 405);
}

function listDesks(): array
{
    $rows = fetchDeskRows();
    $grouped = groupDeskRows($rows);
    return array_values($grouped);
}

function findDesk(int $id): ?array
{
    $rows = fetchDeskRows($id);
    $grouped = groupDeskRows($rows);
    return $grouped[$id] ?? null;
}

function createDesk(array $data): void
{
    $required = ['name', 'grid_x', 'grid_y'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            jsonResponse(['error' => sprintf('%s alani zorunludur', $field)], 400);
        }
    }

    $x = (int) $data['grid_x'];
    $y = (int) $data['grid_y'];
    $w = isset($data['width']) ? (int) $data['width'] : 1;
    $h = isset($data['height']) ? (int) $data['height'] : 1;

    ensureDeskPlacementAvailable(db(), 0, $x, $y, $w, $h);

    $stmt = db()->prepare('INSERT INTO desks (name, grid_x, grid_y, width, height, group_id) VALUES (:name, :x, :y, :w, :h, :group_id)');
    $stmt->execute([
        'name' => $data['name'],
        'x' => $x,
        'y' => $y,
        'w' => $w,
        'h' => $h,
        'group_id' => isset($data['group_id']) && $data['group_id'] !== '' ? (int) $data['group_id'] : null
    ]);

    $desk = findDesk((int) db()->lastInsertId());
    jsonResponse($desk, 201);
}

function updateDesk(int $id, array $data): void
{
    $current = fetchDeskPlacement(db(), $id);
    if (!$current) {
        jsonResponse(['error' => 'Masa bulunamadi'], 404);
    }

    $willValidatePlacement = false;
    $targetX = (int) $current['grid_x'];
    $targetY = (int) $current['grid_y'];
    $targetW = (int) $current['width'];
    $targetH = (int) $current['height'];

    foreach (['grid_x', 'grid_y', 'width', 'height'] as $field) {
        if (array_key_exists($field, $data)) {
            $willValidatePlacement = true;
            $value = (int) $data[$field];
            if ($field === 'grid_x') $targetX = $value;
            if ($field === 'grid_y') $targetY = $value;
            if ($field === 'width') $targetW = $value;
            if ($field === 'height') $targetH = $value;
        }
    }

    if ($willValidatePlacement) {
        ensureDeskPlacementAvailable(db(), $id, $targetX, $targetY, $targetW, $targetH);
    }

    $fields = [];
    $params = ['id' => $id];

    foreach (['name', 'grid_x', 'grid_y', 'width', 'height'] as $field) {
        if (isset($data[$field])) {
            $fields[] = "{$field} = :{$field}";
            $params[$field] = in_array($field, ['name'], true) ? $data[$field] : (int) $data[$field];
        }
    }

    if (array_key_exists('group_id', $data)) {
        $fields[] = 'group_id = :group_id';
        $params['group_id'] = $data['group_id'] !== '' ? (int) $data['group_id'] : null;
    }

    if (!$fields) {
        jsonResponse(['error' => 'Guncellenecek alan bulunamadi'], 400);
    }

    $sql = 'UPDATE desks SET ' . implode(', ', $fields) . ' WHERE id = :id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    jsonResponse(findDesk($id));
}

function deleteDesk(int $id): void
{
    $stmt = db()->prepare('DELETE FROM desks WHERE id = :id');
    $stmt->execute(['id' => $id]);
    jsonResponse(['message' => 'Masa silindi']);
}

function assignDesk(array $data): void
{
    $deskId = isset($data['desk_id']) ? (int) $data['desk_id'] : 0;
    if ($deskId <= 0) {
        jsonResponse(['error' => 'desk_id zorunlu'], 400);
    }

    $desk = handleAssignmentMutation($deskId, $data);
    jsonResponse($desk);
}

function updateAssignment(array $data): void
{
    $deskId = isset($data['desk_id']) ? (int) $data['desk_id'] : 0;
    if ($deskId <= 0) {
        jsonResponse(['error' => 'desk_id zorunlu'], 400);
    }

    if (!array_key_exists('employee_ids', $data) && !array_key_exists('employee_id', $data) && !array_key_exists('computer_id', $data)) {
        jsonResponse(['error' => 'Guncellenecek atama alani yok'], 400);
    }

    $desk = handleAssignmentMutation($deskId, $data);
    jsonResponse($desk);
}

function vacateDesk(int $deskId): void
{
    if ($deskId <= 0) {
        jsonResponse(['error' => 'desk_id gerekli'], 400);
    }

    $desk = handleAssignmentMutation($deskId, [
        'employee_ids' => [],
        'computer_id' => null
    ]);

    jsonResponse($desk);
}

function fetchDeskRows(?int $deskId = null): array
{
    $sql = "
        SELECT d.*, da.id AS desk_assignment_id, da.employee_id, da.computer_id, da.status,
               e.full_name, e.title,
               c.inventory_number, c.brand, c.model, c.cpu, c.ram, c.disk, c.os, c.serial_number,
               g.name AS group_name, g.color_hex AS group_color
        FROM desks d
        LEFT JOIN desk_assignments da ON da.desk_id = d.id
        LEFT JOIN employees e ON e.id = da.employee_id
        LEFT JOIN computers c ON c.id = da.computer_id
        LEFT JOIN desk_groups g ON g.id = d.group_id
    ";

    $params = [];
    if ($deskId !== null) {
        $sql .= " WHERE d.id = :id";
        $params['id'] = $deskId;
    }

    $sql .= " ORDER BY d.grid_y, d.grid_x, CASE WHEN da.employee_id IS NULL THEN 0 ELSE 1 END, e.full_name";

    if ($params) {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
    } else {
        $stmt = db()->query($sql);
    }

    return $stmt->fetchAll();
}

function groupDeskRows(array $rows): array
{
    $desks = [];
    foreach ($rows as $row) {
        $deskId = (int) $row['id'];
        if (!isset($desks[$deskId])) {
            $desks[$deskId] = [
                'id' => $deskId,
                'name' => $row['name'],
                'grid_x' => (int) $row['grid_x'],
                'grid_y' => (int) $row['grid_y'],
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'assignment' => [
                    'status' => 'vacant',
                    'employees' => [],
                    'computer' => null
                ],
                'group' => null
            ];
        }

        if (!empty($row['employee_id'])) {
            $desks[$deskId]['assignment']['employees'][] = [
                'id' => (int) $row['employee_id'],
                'full_name' => $row['full_name'],
                'title' => $row['title']
            ];
        }

        if (!empty($row['computer_id']) && $desks[$deskId]['assignment']['computer'] === null) {
            $desks[$deskId]['assignment']['computer'] = [
                'id' => (int) $row['computer_id'],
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

        if (!empty($row['group_id'])) {
            $desks[$deskId]['group'] = [
                'id' => (int) $row['group_id'],
                'name' => $row['group_name'],
                'color_hex' => $row['group_color']
            ];
        }
    }

    foreach ($desks as &$desk) {
        if (!empty($desk['assignment']['employees']) || $desk['assignment']['computer']) {
            $desk['assignment']['status'] = 'active';
        }
    }
    unset($desk);

    return $desks;
}

function handleAssignmentMutation(int $deskId, array $data): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();

        if (array_key_exists('employee_ids', $data) || array_key_exists('employee_id', $data)) {
            $ids = processEmployeeIds($data);
            if ($ids !== null) {
                syncDeskEmployees($pdo, $deskId, $ids);
            }
        }

        if (array_key_exists('computer_id', $data)) {
            $computerId = $data['computer_id'];
            $computerId = ($computerId === null || $computerId === '') ? null : (int) $computerId;
            syncDeskComputer($pdo, $deskId, $computerId);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['error' => 'Atama islemi basarisiz'], 500);
    }

    return findDesk($deskId);
}

function processEmployeeIds(array $data): ?array
{
    if (array_key_exists('employee_ids', $data)) {
        if (!is_array($data['employee_ids'])) {
            jsonResponse(['error' => 'employee_ids listesi gecersiz'], 400);
        }
        $ids = array_filter(array_map('intval', $data['employee_ids']), fn ($value) => $value > 0);
        return array_values(array_unique($ids));
    }

    if (array_key_exists('employee_id', $data)) {
        $value = $data['employee_id'];
        if ($value === null || $value === '') {
            return [];
        }
        $int = (int) $value;
        return $int > 0 ? [$int] : [];
    }

    return null;
}

function syncDeskEmployees(PDO $pdo, int $deskId, array $employeeIds): void
{
    $delete = $pdo->prepare('DELETE FROM desk_assignments WHERE desk_id = :desk_id AND employee_id IS NOT NULL');
    $delete->execute(['desk_id' => $deskId]);

    if (!$employeeIds) {
        return;
    }

    $insert = $pdo->prepare('INSERT INTO desk_assignments (desk_id, employee_id, computer_id, status) VALUES (:desk_id, :employee_id, NULL, :status)');
    foreach ($employeeIds as $employeeId) {
        $insert->execute([
            'desk_id' => $deskId,
            'employee_id' => $employeeId,
            'status' => 'active'
        ]);
    }
}

function syncDeskComputer(PDO $pdo, int $deskId, ?int $computerId): void
{
    $select = $pdo->prepare('SELECT id FROM desk_assignments WHERE desk_id = :desk_id AND employee_id IS NULL LIMIT 1');
    $select->execute(['desk_id' => $deskId]);
    $row = $select->fetch();

    if ($row) {
        $update = $pdo->prepare('UPDATE desk_assignments SET computer_id = :computer_id, status = :status, assigned_at = NOW() WHERE id = :id');
        $update->execute([
            'computer_id' => $computerId,
            'status' => $computerId ? 'active' : 'vacant',
            'id' => $row['id']
        ]);
        return;
    }

    if ($computerId === null) {
        return;
    }

    $insert = $pdo->prepare('INSERT INTO desk_assignments (desk_id, employee_id, computer_id, status) VALUES (:desk_id, NULL, :computer_id, :status)');
    $insert->execute([
        'desk_id' => $deskId,
        'computer_id' => $computerId,
        'status' => 'active'
    ]);
}

function fetchDeskPlacement(PDO $pdo, int $deskId): ?array
{
    $stmt = $pdo->prepare('SELECT id, grid_x, grid_y, width, height FROM desks WHERE id = :id');
    $stmt->execute(['id' => $deskId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'grid_x' => (int) $row['grid_x'],
        'grid_y' => (int) $row['grid_y'],
        'width' => (int) $row['width'],
        'height' => (int) $row['height']
    ];
}

function ensureDeskPlacementAvailable(PDO $pdo, int $deskId, int $x, int $y, int $width, int $height): void
{
    if ($x < 1 || $y < 1) {
        jsonResponse(['error' => 'Grid koordinatlari 1 veya daha buyuk olmali'], 400);
    }
    if ($width < 1 || $height < 1) {
        jsonResponse(['error' => 'Masa boyutu 1 veya daha buyuk olmali'], 400);
    }

    $limits = fetchGridLimits($pdo);
    $maxCols = (int) ($limits['cols'] ?? 30);
    $maxRows = (int) ($limits['rows'] ?? 30);

    if ($x + $width - 1 > $maxCols || $y + $height - 1 > $maxRows) {
        jsonResponse(['error' => 'Masa grid siniri disinda'], 400);
    }

    $stmt = $deskId > 0
        ? $pdo->prepare('SELECT id, grid_x, grid_y, width, height FROM desks WHERE id <> :id')
        : $pdo->prepare('SELECT id, grid_x, grid_y, width, height FROM desks');

    if ($deskId > 0) {
        $stmt->execute(['id' => $deskId]);
    } else {
        $stmt->execute();
    }

    $candidate = [
        'x' => $x,
        'y' => $y,
        'width' => $width,
        'height' => $height
    ];

    foreach ($stmt->fetchAll() as $row) {
        $other = [
            'x' => (int) $row['grid_x'],
            'y' => (int) $row['grid_y'],
            'width' => (int) $row['width'],
            'height' => (int) $row['height']
        ];

        if (rectsOverlap($candidate, $other)) {
            jsonResponse(['error' => 'Bu konumda baska bir masa var'], 409);
        }
    }
}

function rectsOverlap(array $a, array $b): bool
{
    return !(
        $a['x'] + $a['width'] - 1 < $b['x'] ||
        $b['x'] + $b['width'] - 1 < $a['x'] ||
        $a['y'] + $a['height'] - 1 < $b['y'] ||
        $b['y'] + $b['height'] - 1 < $a['y']
    );
}

function fetchGridLimits(PDO $pdo): array
{
    $defaults = ['cols' => 30, 'rows' => 30];
    try {
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('grid_cols', 'grid_rows')");
        $stmt->execute();
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        return $defaults;
    }

    $map = [];
    foreach ($rows as $row) {
        $key = (string) ($row['setting_key'] ?? '');
        if ($key === '') {
            continue;
        }
        $map[$key] = (string) ($row['setting_value'] ?? '');
    }

    $cols = isset($map['grid_cols']) ? (int) $map['grid_cols'] : $defaults['cols'];
    $rowsValue = isset($map['grid_rows']) ? (int) $map['grid_rows'] : $defaults['rows'];

    return [
        'cols' => max(30, $cols),
        'rows' => max(30, $rowsValue)
    ];
}
