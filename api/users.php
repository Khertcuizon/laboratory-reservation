<?php
// ============================================================
//  /api/users.php  — Full CRUD for users
//
//  GET    /api/users.php          → list all
//  GET    /api/users.php?id=1     → get one
//  POST   /api/users.php          → create
//  PUT    /api/users.php?id=1     → update
//  DELETE /api/users.php?id=1     → delete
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
        $stmt = $conn->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) respond(false, 'User not found', null, 404);
        respond(true, 'User retrieved', $row);
    }

    $sql    = 'SELECT * FROM users';
    $where  = [];
    $params = [];
    $types  = '';

    if (!empty($_GET['role'])) {
        $where[]  = 'role = ?';
        $params[] = $_GET['role'];
        $types   .= 's';
    }
    if (!empty($_GET['search'])) {
        $like     = '%' . $_GET['search'] . '%';
        $where[]  = '(name LIKE ? OR email LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $types   .= 'ss';
    }

    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY name';

    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(true, 'Users retrieved', $rows);
}

// ── POST ─────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = getBody();
    foreach (['name', 'email'] as $f) {
        if (empty($body[$f])) respond(false, "Field '$f' is required", null, 422);
    }

    if (!filter_var($body['email'], FILTER_VALIDATE_EMAIL)) {
        respond(false, 'Invalid email address', null, 422);
    }

    // Check duplicate email
    $dup = $conn->prepare('SELECT id FROM users WHERE email = ?');
    $dup->bind_param('s', $body['email']);
    $dup->execute();
    if ($dup->get_result()->fetch_assoc()) respond(false, 'Email already exists', null, 409);

    $stmt = $conn->prepare(
        'INSERT INTO users (name, email, role, department) VALUES (?, ?, ?, ?)'
    );
    $role  = $body['role']       ?? 'student';
    $dept  = $body['department'] ?? null;
    $stmt->bind_param('ssss', $body['name'], $body['email'], $role, $dept);

    if (!$stmt->execute()) respond(false, 'Failed to create user', null, 500);

    $newId = $conn->insert_id;
    $row   = $conn->query("SELECT * FROM users WHERE id = $newId")->fetch_assoc();
    respond(true, 'User created', $row, 201);
}

// ── PUT ──────────────────────────────────────────────────────
if ($method === 'PUT') {
    if (!$id) respond(false, 'ID is required', null, 400);
    $body = getBody();

    $check = $conn->prepare('SELECT id FROM users WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    if (!$check->get_result()->fetch_assoc()) respond(false, 'User not found', null, 404);

    $fields = [];
    $params = [];
    $types  = '';

    $allowed = ['name' => 's', 'email' => 's', 'role' => 's', 'department' => 's'];

    foreach ($allowed as $col => $type) {
        if (array_key_exists($col, $body)) {
            if ($col === 'email') {
                if (!filter_var($body[$col], FILTER_VALIDATE_EMAIL)) {
                    respond(false, 'Invalid email address', null, 422);
                }
                // Check unique constraint (exclude self)
                $dup = $conn->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
                $dup->bind_param('si', $body['email'], $id);
                $dup->execute();
                if ($dup->get_result()->fetch_assoc()) respond(false, 'Email already in use', null, 409);
            }
            $fields[]  = "$col = ?";
            $params[]  = $body[$col];
            $types    .= $type;
        }
    }

    if (!$fields) respond(false, 'No fields to update', null, 422);

    $params[] = $id;
    $types   .= 'i';

    $stmt = $conn->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->bind_param($types, ...$params);

    if (!$stmt->execute()) respond(false, 'Failed to update user', null, 500);

    $row = $conn->query("SELECT * FROM users WHERE id = $id")->fetch_assoc();
    respond(true, 'User updated', $row);
}

// ── DELETE ───────────────────────────────────────────────────
if ($method === 'DELETE') {
    if (!$id) respond(false, 'ID is required', null, 400);

    $check = $conn->prepare('SELECT id FROM users WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    if (!$check->get_result()->fetch_assoc()) respond(false, 'User not found', null, 404);

    $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) respond(false, 'Failed to delete user', null, 500);

    respond(true, 'User deleted');
}

respond(false, 'Method not allowed', null, 405);
