<?php
// ============================================================
//  /api/laboratories.php  — Full CRUD for laboratories
//
//  GET    /api/laboratories.php          → list all
//  GET    /api/laboratories.php?id=1     → get one
//  POST   /api/laboratories.php          → create
//  PUT    /api/laboratories.php?id=1     → update
//  DELETE /api/laboratories.php?id=1     → delete
// ============================================================

require_once 'config.php';
require_once 'helpers.php';

setCORSHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int) $_GET['id'] : null;
$conn   = getConnection();

// ── GET ──────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($id) {
        $stmt = $conn->prepare('SELECT * FROM laboratories WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        if (!$result) respond(false, 'Laboratory not found', null, 404);
        respond(true, 'Laboratory retrieved', $result);
    }

    // Optional filters
    $where   = [];
    $params  = [];
    $types   = '';

    if (!empty($_GET['status'])) {
        $where[]  = 'status = ?';
        $params[] = $_GET['status'];
        $types   .= 's';
    }

    $sql = 'SELECT * FROM laboratories';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY building, name';

    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(true, 'Laboratories retrieved', $rows);
}

// ── POST ─────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = getBody();
    $required = ['name', 'building', 'room_number', 'capacity'];
    foreach ($required as $field) {
        if (empty($body[$field])) respond(false, "Field '$field' is required", null, 422);
    }

    $stmt = $conn->prepare(
        'INSERT INTO laboratories (name, building, room_number, capacity, equipment, status)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $status    = $body['status']    ?? 'available';
    $equipment = $body['equipment'] ?? null;

    $stmt->bind_param('sssiss',
        $body['name'], $body['building'], $body['room_number'],
        $body['capacity'], $equipment, $status
    );

    if (!$stmt->execute()) respond(false, 'Failed to create laboratory', null, 500);

    $newId = $conn->insert_id;
    $row   = $conn->query("SELECT * FROM laboratories WHERE id = $newId")->fetch_assoc();
    respond(true, 'Laboratory created', $row, 201);
}

// ── PUT ──────────────────────────────────────────────────────
if ($method === 'PUT') {
    if (!$id) respond(false, 'ID is required', null, 400);
    $body = getBody();

    // Check exists
    $check = $conn->prepare('SELECT id FROM laboratories WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    if (!$check->get_result()->fetch_assoc()) respond(false, 'Laboratory not found', null, 404);

    $fields  = [];
    $params  = [];
    $types   = '';

    $allowed = ['name' => 's', 'building' => 's', 'room_number' => 's',
                'capacity' => 'i', 'equipment' => 's', 'status' => 's'];

    foreach ($allowed as $col => $type) {
        if (array_key_exists($col, $body)) {
            $fields[]  = "$col = ?";
            $params[]  = $body[$col];
            $types    .= $type;
        }
    }

    if (!$fields) respond(false, 'No fields to update', null, 422);

    $params[] = $id;
    $types   .= 'i';

    $stmt = $conn->prepare('UPDATE laboratories SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->bind_param($types, ...$params);

    if (!$stmt->execute()) respond(false, 'Failed to update laboratory', null, 500);

    $row = $conn->query("SELECT * FROM laboratories WHERE id = $id")->fetch_assoc();
    respond(true, 'Laboratory updated', $row);
}

// ── DELETE ───────────────────────────────────────────────────
if ($method === 'DELETE') {
    if (!$id) respond(false, 'ID is required', null, 400);

    $check = $conn->prepare('SELECT id FROM laboratories WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    if (!$check->get_result()->fetch_assoc()) respond(false, 'Laboratory not found', null, 404);

    // Check for active reservations
    $active = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM reservations
         WHERE lab_id = ? AND status IN ('pending','approved') AND date >= CURDATE()"
    );
    $active->bind_param('i', $id);
    $active->execute();
    $cnt = $active->get_result()->fetch_assoc()['cnt'];
    if ($cnt > 0) respond(false, 'Cannot delete: lab has active reservations', null, 409);

    $stmt = $conn->prepare('DELETE FROM laboratories WHERE id = ?');
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) respond(false, 'Failed to delete laboratory', null, 500);

    respond(true, 'Laboratory deleted');
}

respond(false, 'Method not allowed', null, 405);
