<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
require_once __DIR__ . '/includes/db_connect.php';

// One list: every borrow that has gone past its due date.
//   Unpaid -> fine runs from the due date up to TODAY (keeps growing daily).
//   Paid   -> fine is frozen from the due date up to the day it was PAID.
// Rate: FINE_PER_DAY (20 Tk). See compute_fine() in includes/functions.php.
$rows = fetch_fine_rows($conn, is_admin() ? null : (int)$_SESSION['user_id']);

$total_unpaid = 0;
foreach ($rows as $r) {
    if ($r['fine']['status'] === 'Unpaid') $total_unpaid += $r['fine']['amount'];
}

$page_title = "Fine List";
include 'header.php';
?>

<div class="card">
<h2>Fine List</h2>

<p class="fine-rule">
  Fine rate: <b>&#2547;<?php echo (int)FINE_PER_DAY; ?> per day</b> after the due date.
  Unpaid fines are counted from the due date up to <b>today</b>;
  once paid, the fine stops at the <b>date it was paid</b>.
</p>

<div class="table-wrap">
<table>
<tr>
<th>Member</th><th>Book</th><th>Due Date</th><th>Counted Until</th>
<th>Days Late</th><th>Amount</th><th>Status</th>
<?php if (is_admin()): ?><th>Pay</th><?php endif; ?>
</tr>

<?php foreach ($rows as $row): $f = $row['fine']; ?>
<tr>
<td><?php echo h($row['full_name']); ?></td>
<td><?php echo h($row['title']); ?></td>
<td><?php echo h($row['due_date']); ?></td>
<td>
<?php if ($f['status'] === 'Paid'): ?>
  <?php echo $f['until'] ? h($f['until']) . ' <small class="muted">(paid)</small>' : '&mdash;'; ?>
<?php else: ?>
  <?php echo h($f['until']); ?> <small class="muted">(today)</small>
<?php endif; ?>
</td>
<td><?php echo (int)$f['days']; ?></td>
<td><b><?php echo h(number_format($f['amount'], 2)); ?></b></td>
<td>
<?php if ($f['status'] === 'Paid'): ?>
  <span class="badge badge-ok">Paid</span>
<?php else: ?>
  <span class="badge badge-bad">Unpaid</span>
  <?php if ($row['borrow_status'] !== 'Returned'): ?><br><small class="muted">book not returned</small><?php endif; ?>
<?php endif; ?>
</td>
<?php if (is_admin()): ?>
<td>
<?php if ($f['status'] === 'Unpaid'): ?>
  <form method="POST" action="pay_fine.php" onsubmit="return confirm('Mark this fine as paid today? The fine will stop growing at &#2547;<?php echo h(number_format($f['amount'], 2)); ?>.');" style="display:inline;">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="borrow_id" value="<?php echo (int)$row['borrow_id']; ?>">
    <button type="submit" class="btn-sm">Pay</button>
  </form>
<?php else: ?>
  <span class="badge badge-ok">Paid</span>
<?php endif; ?>
</td>
<?php endif; ?>
</tr>
<?php endforeach; ?>
<?php if (!$rows): ?>
<tr><td colspan="<?php echo is_admin() ? 8 : 7; ?>" style="text-align:center;">No fines &mdash; nothing is overdue.</td></tr>
<?php endif; ?>
</table>
</div>

<?php if ($total_unpaid > 0): ?>
<p class="fine-total">Total unpaid today: <b>&#2547;<?php echo h(number_format($total_unpaid, 2)); ?></b></p>
<?php endif; ?>
</div>

<?php include 'footer.php'; ?>
