<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
require_once __DIR__ . '/includes/db_connect.php';

$page_title = "My Dashboard";
include 'header.php';

$user_id = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("SELECT member_id, full_name FROM members WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$member = $stmt->get_result()->fetch_assoc();
$stmt->close();

/** Small cover tile: real image if we have one, generated cover underneath as the fallback. */
function mini_cover(array $b): string {
    $hue = crc32($b['title']) % 360;
    $style = '--a:hsl(' . $hue . ',45%,34%);--b:hsl(' . (($hue + 40) % 360) . ',55%,18%)';
    $img = cover_url_for($b);
    return '<div class="cov" style="' . h($style) . '"><span>' . h($b['title']) . '</span>'
         . ($img ? '<img src="' . h($img) . '" alt="" loading="lazy" onerror="this.remove()">' : '') . '</div>';
}

$loans = []; $history = []; $fine_by_borrow = [];
$owed = 0; $paid = 0; $overdue = 0;

if ($member) {
    // Same fine list as the Fines page: unpaid = due date -> today, paid = due date -> paid date.
    foreach (fetch_fine_rows($conn, $user_id) as $fr) {
        $fine_by_borrow[$fr['borrow_id']] = $fr['fine'];
        if ($fr['fine']['status'] === 'Paid') $paid += $fr['fine']['amount'];
        else $owed += $fr['fine']['amount'];
    }
    $stmt = $conn->prepare(
        "SELECT borrows.borrow_id, borrows.borrow_date, borrows.due_date, borrows.return_date, borrows.status,
                books.title, books.isbn, books.cover_image, authors.author_name
         FROM borrows
         INNER JOIN books ON borrows.book_id = books.book_id
         INNER JOIN authors ON books.author_id = authors.author_id
         WHERE borrows.member_id = ?
         ORDER BY borrows.borrow_date DESC, borrows.borrow_id DESC"
    );
    $stmt->bind_param("i", $member['member_id']);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $r['fine'] = $fine_by_borrow[$r['borrow_id']] ?? null;
        if ($r['status'] === 'Returned') {
            $history[] = $r;
        } else {
            $r['late'] = days_late($r['due_date']);
            if ($r['late'] > 0) $overdue++;
            $loans[] = $r;
        }
    }
    $stmt->close();
}
$first = $member ? explode(' ', trim($member['full_name']))[0] : $_SESSION['username'];
$total_all = $paid + $owed;
?>
<link rel="stylesheet" href="assets/css/dashboard.css">

<div class="dash">
<?php if (!$member): ?>
  <div class="c"><div class="alert alert-error">Your account is not yet linked to a member profile. Please contact the library admin.</div></div>
<?php else: ?>
  <section class="hello">
    <div>
      <h1>Hello, <?php echo h($first); ?></h1>
      <p>
        <?php echo count($loans); ?> book<?php echo count($loans) === 1 ? '' : 's'; ?> out<?php if ($overdue): ?>, <b><?php echo $overdue; ?> overdue</b><?php endif; ?>.
        <?php echo $owed > 0 ? 'Fines owed today: &#2547;' . h(number_format($owed, 0)) . '.' : 'You have no unpaid fines.'; ?>
      </p>
    </div>
    <div class="acts">
      <a class="btn btn-primary" href="view_books.php">Browse books</a>
      <a class="btn btn-outline" href="view_fines.php">My fines</a>
    </div>
  </section>

  <div class="grid">
    <article class="c s8">
      <h2>Currently borrowed</h2>
      <p class="sub">Return books by their due date to avoid fines</p>
      <?php if (!$loans): ?>
        <p class="empty">You have no books out right now. Browse the catalogue to find your next read.</p>
      <?php endif; ?>
      <?php foreach ($loans as $l):
          $left = (int)floor((strtotime($l['due_date']) - strtotime(date('Y-m-d'))) / 86400); ?>
      <div class="mloan">
        <?php echo mini_cover($l); ?>
        <div class="mi">
          <b><?php echo h($l['title']); ?></b>
          <span class="muted"><?php echo h($l['author_name']); ?></span>
          <span class="muted">Borrowed <?php echo h($l['borrow_date']); ?> &middot; due <?php echo h($l['due_date']); ?></span>
        </div>
        <div class="mr">
          <?php if ($l['late'] > 0): ?>
            <span class="pill"><?php echo (int)$l['late']; ?> day<?php echo $l['late'] === 1 ? '' : 's'; ?> overdue</span>
            <?php if ($l['fine'] && $l['fine']['status'] === 'Unpaid'): ?><span class="fine">&#2547;<?php echo h(number_format($l['fine']['amount'], 0)); ?></span><?php endif; ?>
          <?php elseif ($left === 0): ?><span class="pill soon">Due today</span>
          <?php else: ?><span class="pill ok">Due in <?php echo $left; ?> day<?php echo $left === 1 ? '' : 's'; ?></span><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </article>

    <article class="c s4">
      <h2>At a glance</h2><p class="sub">Your library activity</p>
      <div class="kpis">
        <div class="kpi one"><div><div class="n"><?php echo count($loans) + count($history); ?></div><div class="l">Books borrowed in total</div></div></div>
        <div class="kpi one"><div><div class="n"><?php echo count($loans); ?></div><div class="l">Currently out</div></div></div>
        <div class="kpi one"><div><div class="n <?php echo $overdue ? 'dn' : ''; ?>"><?php echo $overdue; ?></div><div class="l">Overdue</div></div></div>
      </div>
    </article>

    <article class="c s5">
      <h2>My fines</h2><p class="sub">&#2547;<?php echo (int)FINE_PER_DAY; ?> per day after the due date</p>
      <div class="owed <?php echo $owed > 0 ? 'dn' : 'up'; ?>">&#2547;<?php echo h(number_format($owed, 0)); ?></div>
      <div class="sub" style="margin:0 0 12px">still owed today</div>
      <div class="bar"><i style="width:<?php echo $total_all > 0 ? round($paid / $total_all * 100) : 0; ?>%"></i></div>
      <div class="lg"><span>Paid &#2547;<?php echo h(number_format($paid, 0)); ?></span><span>Owed &#2547;<?php echo h(number_format($owed, 0)); ?></span></div>
      <p class="sub" style="margin-top:14px">Unpaid fines grow daily until paid. Please pay at the library desk.</p>
    </article>

    <article class="c s7">
      <h2>Borrowing history</h2><p class="sub">Books you have returned</p>
      <?php if (!$history): ?><p class="empty">Nothing returned yet.</p><?php else: ?>
      <div class="orow oh"><span>Book</span><span>Borrowed</span><span>Returned</span><span>Fine</span></div>
      <?php foreach ($history as $r): ?>
      <div class="orow hrow">
        <span><?php echo h($r['title']); ?></span>
        <span><?php echo h($r['borrow_date']); ?></span>
        <span><?php echo h($r['return_date'] ?: '—'); ?></span>
        <span>
          <?php if (!$r['fine']): ?>&mdash;
          <?php elseif ($r['fine']['status'] === 'Paid'): ?>&#2547;<?php echo h(number_format($r['fine']['amount'], 0)); ?> <span class="pill ok">Paid</span>
          <?php else: ?><span class="fine">&#2547;<?php echo h(number_format($r['fine']['amount'], 0)); ?></span><?php endif; ?>
        </span>
      </div>
      <?php endforeach; endif; ?>
    </article>
  </div>
<?php endif; ?>
</div>

<?php include 'footer.php'; ?>
