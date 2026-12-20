<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
require_once __DIR__ . '/includes/db_connect.php';

$page_title = "My Dashboard";
include 'header.php';

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT member_id FROM members WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$member = $stmt->get_result()->fetch_assoc();
$stmt->close();

$rows = [];
$fine_by_borrow = [];
$active_count = 0;
$returned_count = 0;

if ($member) {
    $id = $member['member_id'];
    // Same fine list as the Fines page: unpaid = due date -> today, paid = due date -> paid date.
    foreach (fetch_fine_rows($conn, (int)$user_id) as $fr) {
        $fine_by_borrow[$fr['borrow_id']] = $fr['fine'];
    }
    $stmt = $conn->prepare(
        "SELECT borrows.borrow_id, books.title, borrows.borrow_date, borrows.due_date, borrows.status
         FROM borrows
         INNER JOIN books ON borrows.book_id = books.book_id
         WHERE borrows.member_id = ?
         ORDER BY borrows.borrow_date DESC"
    );
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $rows = $stmt->get_result();
}
?>

<div class="page-title-row">
  <h2 style="border:none;">My Borrowed Books</h2>
</div>

<?php if (!$member): ?>
<div class="card">
  <div class="alert alert-error">Your account is not yet linked to a member profile. Please contact the library admin.</div>
</div>
<?php else: ?>

<div class="card">
  <div class="table-wrap">
    <table>
      <tr><th>Book</th><th>Borrow Date</th><th>Due Date</th><th>Status</th><th>Fine Due</th></tr>
      <?php while ($row = $rows->fetch_assoc()):
          $status = effective_borrow_status($row['status'], $row['due_date']);
          $badge_class = $status === 'Returned' ? 'badge-ok' : ($status === 'Overdue' ? 'badge-bad' : 'badge-warn');
          $fine = $fine_by_borrow[$row['borrow_id']] ?? null;   // null = never late, no fine
      ?>
      <tr>
        <td><?php echo h($row['title']); ?></td>
        <td><?php echo h($row['borrow_date']); ?></td>
        <td><?php echo h($row['due_date']); ?></td>
        <td><span class="badge <?php echo $badge_class; ?>"><?php echo h($status); ?></span></td>
        <td>
          <?php if (!$fine): ?>&mdash;
          <?php elseif ($fine['status'] === 'Paid'): ?><?php echo h(number_format($fine['amount'], 2)); ?> <span class="badge badge-ok">Paid</span>
          <?php else: ?><b><?php echo h(number_format($fine['amount'], 2)); ?></b> <small class="muted">(<?php echo (int)$fine['days']; ?> days &times; &#2547;<?php echo (int)FINE_PER_DAY; ?>, unpaid)</small>
          <?php endif; ?>
        </td>
      </tr>
      <?php endwhile; ?>
    </table>
  </div>
</div>

<?php endif; ?>

<?php include 'footer.php'; ?>
