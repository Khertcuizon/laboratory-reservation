<?php
// ============================================================
//  /api/dashboard.php  — Summary statistics for the dashboard
// ============================================================

require_once 'config.php';
require_once 'helpers.php';

setCORSHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(false, 'Method not allowed', null, 405);
}

$conn = getConnection();

$stats = [];

// Totals
$stats['total_labs']         = $conn->query("SELECT COUNT(*) AS n FROM laboratories")->fetch_assoc()['n'];
$stats['available_labs']     = $conn->query("SELECT COUNT(*) AS n FROM laboratories WHERE status='available'")->fetch_assoc()['n'];
$stats['total_users']        = $conn->query("SELECT COUNT(*) AS n FROM users")->fetch_assoc()['n'];
$stats['total_reservations'] = $conn->query("SELECT COUNT(*) AS n FROM reservations")->fetch_assoc()['n'];
$stats['pending_count']      = $conn->query("SELECT COUNT(*) AS n FROM reservations WHERE status='pending'")->fetch_assoc()['n'];
$stats['approved_count']     = $conn->query("SELECT COUNT(*) AS n FROM reservations WHERE status='approved'")->fetch_assoc()['n'];
$stats['today_count']        = $conn->query("SELECT COUNT(*) AS n FROM reservations WHERE date=CURDATE() AND status='approved'")->fetch_assoc()['n'];

// Upcoming (next 7 days) approved
$upcoming = $conn->query("
    SELECT r.id, r.date, r.time_start, r.time_end, r.purpose, r.status,
           u.name AS user_name, l.name AS lab_name, l.room_number
    FROM reservations r
    JOIN users u        ON r.user_id = u.id
    JOIN laboratories l ON r.lab_id  = l.id
    WHERE r.date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
      AND r.status IN ('pending','approved')
    ORDER BY r.date, r.time_start
    LIMIT 8
")->fetch_all(MYSQLI_ASSOC);

// Most reserved labs
$topLabs = $conn->query("
    SELECT l.name, l.room_number, COUNT(r.id) AS reservation_count
    FROM laboratories l
    LEFT JOIN reservations r ON l.id = r.lab_id
    GROUP BY l.id
    ORDER BY reservation_count DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Recent activity
$recent = $conn->query("
    SELECT r.id, r.date, r.purpose, r.status, r.created_at,
           u.name AS user_name, l.name AS lab_name
    FROM reservations r
    JOIN users u        ON r.user_id = u.id
    JOIN laboratories l ON r.lab_id  = l.id
    ORDER BY r.created_at DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

respond(true, 'Dashboard data retrieved', [
    'stats'    => $stats,
    'upcoming' => $upcoming,
    'top_labs' => $topLabs,
    'recent'   => $recent,
]);
