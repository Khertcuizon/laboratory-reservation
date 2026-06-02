<?php
// ============================================================
//  /api/reservations.php  — Full CRUD for reservations
//
//  GET    /api/reservations.php                   → list (filters: status, lab_id, user_id, date)
//  GET    /api/reservations.php?id=1              → get one (with lab & user info)
//  POST   /api/reservations.php                   → create
//  PUT    /api/reservations.php?id=1              → update (fields or status change)
//  DELETE /api/reservations.php?id=1              → delete / cancel
// ============================================================

require_once 'config.php';
require_once 'helpers.php';

setCORSHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int) $_GET['id'] : null;
$conn   = getConnection();

// ── Shared detail query ──────────────────────────────────────
$detailSQL = "
    SELECT
        r.*,
        u.name        AS user_name,
        u.email       AS user_email,
        u.role        AS user_role,
        u.department  AS user_department,
        l.name        AS lab_name,
        l.building    AS lab_building,
        l.room_number AS lab_room,
        l.capacity    AS lab_capacity
    FROM reservations r
    JOIN users u       ON r.user_id = u.id
    JOIN laboratories l ON r.lab_id  = l.id
";

// ── GET ──────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($id) {
        $stmt = $conn->prepare($detailSQL . ' WHERE r.id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) respond(false, 'Reservation not found', null, 404);
        respond(true, 'Reservation retrieved', $row);
    }

    $where  = [];
    $params = [];
    $types  = '';

    if (!empty($_GET['status'])) {
        $where[]  = 'r.status = ?';
        $params[] = $_GET['status'];
        $types   .= 's';
    }
    if (!empty($_GET['lab_id'])) {
        $where[]  = 'r.lab_id = ?';
        $params[] = (int) $_GET['lab_id'];
        $types   .= 'i';
    }
    if (!empty($_GET['user_id'])) {
        $where[]  = 'r.user_id = ?';
        $params[] = (int) $_GET['user_id'];
        $types   .= 'i';
    }
    if (!empty($_GET['date'])) {
        $where[]  = 'r.date = ?';
        $params[] = $_GET['date'];
        $types   .= 's';
    }
    if (!empty($_GET['upcoming'])) {
        $where[]  = "r.date >= CURDATE()";
    }

    $sql = $detailSQL;
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY r.date ASC, r.time_start ASC';

    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    respond(true, 'Reservations retrieved', $rows);
}

// ── Helper: check time slot conflicts ────────────────────────
function hasConflict(mysqli $conn, int $labId, string $date, string $start, string $end, ?int $excludeId = null): bool {
    $sql = "
        SELECT id FROM reservations
        WHERE lab_id = ?
          AND date = ?
          AND status IN ('pending','approved')
          AND time_start < ?
          AND time_end   > ?
    ";
    if ($excludeId) $sql .= " AND id != $excludeId";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('isss', $labId, $date, $end, $start);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

// ── POST ─────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = getBody();
    $required = ['user_id', 'lab_id', 'purpose', 'date', 'time_start', 'time_end'];
    foreach ($required as $f) {
        if (empty($body[$f])) respond(false, "Field '$f' is required", null, 422);
    }

    // Validate time ordering
    if ($body['time_start'] >= $body['time_end']) {
        respond(false, 'time_start must be before time_end', null, 422);
    }

    // Validate date is today or future
    if ($body['date'] < date('Y-m-d')) {
        respond(false, 'Reservation date cannot be in the past', null, 422);
    }

    // Check lab exists and is available
    $labStmt = $conn->prepare("SELECT status, capacity FROM laboratories WHERE id = ?");
    $labStmt->bind_param('i', $body['lab_id']);
    $labStmt->execute();
    $lab = $labStmt->get_result()->fetch_assoc();
    if (!$lab) respond(false, 'Laboratory not found', null, 404);
    if ($lab['status'] !== 'available') respond(false, 'Laboratory is not available', null, 409);

    // Check group size
    $groupSize = (int) ($body['group_size'] ?? 1);
    if ($groupSize > $lab['capacity']) {
        respond(false, "Group size exceeds lab capacity ({$lab['capacity']})", null, 422);
    }

    // Check user exists
    $userStmt = $conn->prepare('SELECT id FROM users WHERE id = ?');
    $userStmt->bind_param('i', $body['user_id']);
    $userStmt->execute();
    if (!$userStmt->get_result()->fetch_assoc()) respond(false, 'User not found', null, 404);

    // Conflict check
    if (hasConflict($conn, $body['lab_id'], $body['date'], $body['time_start'], $body['time_end'])) {
        respond(false, 'Time slot is already reserved for this laboratory', null, 409);
    }

    $stmt = $conn->prepare(
        'INSERT INTO reservations (user_id, lab_id, purpose, date, time_start, time_end, group_size, notes, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "pending")'
    );
    $notes = $body['notes'] ?? null;
    $stmt->bind_param('iissssis',
        $body['user_id'], $body['lab_id'], $body['purpose'],
        $body['date'], $body['time_start'], $body['time_end'],
        $groupSize, $notes
    );

    if (!$stmt->execute()) respond(false, 'Failed to create reservation', null, 500);

    $newId = $conn->insert_id;
    $row   = $conn->prepare($detailSQL . ' WHERE r.id = ?');
    $row->bind_param('i', $newId);
    $row->execute();
    $data = $row->get_result()->fetch_assoc();

    respond(true, 'Reservation created successfully', $data, 201);
}

// ── PUT ──────────────────────────────────────────────────────
if ($method === 'PUT') {
    if (!$id) respond(false, 'ID is required', null, 400);
    $body = getBody();

    $check = $conn->prepare('SELECT * FROM reservations WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    $existing = $check->get_result()->fetch_assoc();
    if (!$existing) respond(false, 'Reservation not found', null, 404);

    // Handle status-only update (approve / reject / cancel)
    if (isset($body['status']) && count($body) === 1) {
        $allowed = ['pending', 'approved', 'rejected', 'cancelled'];
        if (!in_array($body['status'], $allowed)) {
            respond(false, 'Invalid status value', null, 422);
        }
        $stmt = $conn->prepare('UPDATE reservations SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $body['status'], $id);
        $stmt->execute();

        $row = $conn->prepare($detailSQL . ' WHERE r.id = ?');
        $row->bind_param('i', $id);
        $row->execute();
        respond(true, 'Reservation status updated', $row->get_result()->fetch_assoc());
    }

    // Full update
    $fields  = [];
    $params  = [];
    $types   = '';
    $allowed = [
        'purpose'    => 's',
        'date'       => 's',
        'time_start' => 's',
        'time_end'   => 's',
        'group_size' => 'i',
        'notes'      => 's',
        'status'     => 's',
    ];

    foreach ($allowed as $col => $type) {
        if (array_key_exists($col, $body)) {
            $fields[]  = "$col = ?";
            $params[]  = $body[$col];
            $types    .= $type;
        }
    }

    if (!$fields) respond(false, 'No fields to update', null, 422);

    // Re-check conflicts if time/date changed
    $newDate  = $body['date']       ?? $existing['date'];
    $newStart = $body['time_start'] ?? $existing['time_start'];
    $newEnd   = $body['time_end']   ?? $existing['time_end'];
    if ($newStart >= $newEnd) respond(false, 'time_start must be before time_end', null, 422);
    if (hasConflict($conn, $existing['lab_id'], $newDate, $newStart, $newEnd, $id)) {
        respond(false, 'Updated time slot conflicts with an existing reservation', null, 409);
    }

    $params[] = $id;
    $types   .= 'i';
    $stmt     = $conn->prepare('UPDATE reservations SET ' . implode(', ', $fields) . ' WHERE id = ?');
    $stmt->bind_param($types, ...$params);

    if (!$stmt->execute()) respond(false, 'Failed to update reservation', null, 500);

    $row = $conn->prepare($detailSQL . ' WHERE r.id = ?');
    $row->bind_param('i', $id);
    $row->execute();
    respond(true, 'Reservation updated', $row->get_result()->fetch_assoc());
}

// ── DELETE ───────────────────────────────────────────────────
if ($method === 'DELETE') {
    if (!$id) respond(false, 'ID is required', null, 400);

    $check = $conn->prepare('SELECT id, status FROM reservations WHERE id = ?');
    $check->bind_param('i', $id);
    $check->execute();
    $res = $check->get_result()->fetch_assoc();
    if (!$res) respond(false, 'Reservation not found', null, 404);

    $stmt = $conn->prepare('DELETE FROM reservations WHERE id = ?');
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) respond(false, 'Failed to delete reservation', null, 500);

    respond(true, 'Reservation deleted');
}

respond(false, 'Method not allowed', null, 405);
