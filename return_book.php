<?php
require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['id'])) {
    header("Location: view_borrows.php");
    exit();
}
verify_csrf();

$borrow_id = (int)$_POST['id'];

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT book_id, due_date, status FROM borrows WHERE borrow_id = ? FOR UPDATE");
    $stmt->bind_param("i", $borrow_id);
    $stmt->execute();
    $borrow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$borrow || $borrow['status'] === 'Returned') {
        $conn->rollback();
        die("This borrow record is invalid or already returned.");
    }

    $book_id     = $borrow['book_id'];
    $due_date    = $borrow['due_date'];
    $return_date = date("Y-m-d");

    $stmt = $conn->prepare("UPDATE borrows SET return_date = ?, status = 'Returned' WHERE borrow_id = ?");
    $stmt->bind_param("si", $return_date, $borrow_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE books SET available_copies = available_copies + 1 WHERE book_id = ?");
    $stmt->bind_param("i", $book_id);
    $stmt->execute();
    $stmt->close();

    // The fine itself is always computed live from the due date (see
    // compute_fine() in includes/functions.php): while unpaid it runs up to
    // today, once paid it stops at the payment date. We still record a row
    // here so the fine has an ID and can be marked paid later; the amount
    // stored on an unpaid row is only a snapshot and is never shown.
    $late_days = days_late($due_date, $return_date);
    if ($late_days > 0) {
        $amount = $late_days * FINE_PER_DAY;
        $stmt = $conn->prepare(
            "INSERT INTO fines (borrow_id, amount, status) VALUES (?, ?, 'Unpaid')
             ON DUPLICATE KEY UPDATE amount = IF(status = 'Unpaid', VALUES(amount), amount)"
        );
        $stmt->bind_param("id", $borrow_id, $amount);
        $stmt->execute();
        $stmt->close();
    }

    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    die("Could not process the return. Please try again.");
}

header("Location: view_borrows.php");
exit();