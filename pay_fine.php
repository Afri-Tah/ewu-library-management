<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['borrow_id'])) {
    header("Location: view_fines.php");
    exit();
}
verify_csrf();

$borrow_id = (int)$_POST['borrow_id'];
$today     = date('Y-m-d');

$conn->begin_transaction();
try {
    $stmt = $conn->prepare(
        "SELECT borrows.due_date, fines.status AS fine_status
         FROM borrows
         LEFT JOIN fines ON fines.borrow_id = borrows.borrow_id
         WHERE borrows.borrow_id = ? FOR UPDATE"
    );
    $stmt->bind_param("i", $borrow_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $days = $row ? days_late($row['due_date'], $today) : 0;

    // Only an existing, still-unpaid, actually-late fine can be paid.
    if ($row && $row['fine_status'] !== 'Paid' && $days > 0) {
        // Freeze the fine: due date -> TODAY (the day it is paid) x 20 Tk.
        $amount = $days * FINE_PER_DAY;
        $stmt = $conn->prepare(
            "INSERT INTO fines (borrow_id, amount, status, paid_date) VALUES (?, ?, 'Paid', ?)
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), status = 'Paid', paid_date = VALUES(paid_date)"
        );
        $stmt->bind_param("ids", $borrow_id, $amount, $today);
        $stmt->execute();
        $stmt->close();
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    die("Could not record the payment. Please try again.");
}

header("Location: view_fines.php");
exit();
