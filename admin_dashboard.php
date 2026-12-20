<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();
require_once __DIR__ . '/includes/db_connect.php';

$page_title = "Admin Dashboard";
include 'header.php';

$today = date('Y-m-d');
$one = fn(string $sql) => (int)$conn->query($sql)->fetch_row()[0];

$n_books   = $one("SELECT COUNT(*) FROM books");
$n_members = $one("SELECT COUNT(*) FROM members");
$n_out     = $one("SELECT COUNT(*) FROM borrows WHERE status <> 'Returned'");

// Borrowed / returned per day for the last 30 days (oldest -> today).
$start = date('Y-m-d', strtotime('-29 days'));
$per_day = function (string $col) use ($conn, $start, $today) {
    $stmt = $conn->prepare("SELECT $col AS d, COUNT(*) AS n FROM borrows WHERE $col BETWEEN ? AND ? GROUP BY $col");
    $stmt->bind_param("ss", $start, $today);
    $stmt->execute();
    $map = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'n', 'd');
    $stmt->close();
    $out = [];
    for ($i = 29; $i >= 0; $i--) $out[] = (int)($map[date('Y-m-d', strtotime("-$i days"))] ?? 0);
    return $out;
};
$trend_b = $per_day('borrow_date');
$trend_r = $per_day('return_date');

// Last 6 calendar months, for the "6 months" chart view.
$months = []; $m_labels = [];
for ($i = 5; $i >= 0; $i--) { $t = strtotime(date('Y-m-01') . " -$i months"); $months[date('Y-m', $t)] = $i; $m_labels[] = date('M', $t); }
$per_month = function (string $col) use ($conn, $months) {
    $first = array_key_first($months) . '-01';
    $stmt = $conn->prepare("SELECT DATE_FORMAT($col, '%Y-%m') AS m, COUNT(*) AS n FROM borrows WHERE $col >= ? GROUP BY m");
    $stmt->bind_param("s", $first);
    $stmt->execute();
    $map = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'n', 'm');
    $stmt->close();
    return array_map(fn($k) => (int)($map[$k] ?? 0), array_keys($months));
};
$month_b = $per_month('borrow_date');
$month_r = $per_month('return_date');

// Borrows by category (all time).
$cats = array_map(fn($r) => [$r['category_name'], (int)$r['n']], $conn->query(
    "SELECT categories.category_name, COUNT(*) AS n
     FROM borrows INNER JOIN books ON borrows.book_id = books.book_id
     INNER JOIN categories ON books.category_id = categories.category_id
     GROUP BY categories.category_id ORDER BY n DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC));

// Every book with its borrow count (drives "Most borrowed" + "Book of the day").
$all = [];
$res = $conn->query(
    "SELECT books.title, books.isbn, books.cover_image, books.shelf_no, authors.author_name, categories.category_name,
            (SELECT COUNT(*) FROM borrows WHERE borrows.book_id = books.book_id) AS n
     FROM books INNER JOIN authors ON books.author_id = authors.author_id
     INNER JOIN categories ON books.category_id = categories.category_id");
foreach ($res->fetch_all(MYSQLI_ASSOC) as $b) {
    $img = cover_src($b['cover_image']);
    if (!$img && ($isbn = preg_replace('/[^0-9Xx]/', '', (string)$b['isbn'])) !== '') {
        $img = 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false';
    }
    $all[] = ['title' => $b['title'], 'author' => $b['author_name'], 'n' => (int)$b['n'], 'img' => $img,
              'blurb' => $b['category_name'] . ', shelf ' . ($b['shelf_no'] ?: '—') . '.'];
}

// Fines: same rules as the Fines page (unpaid -> due date..today, paid -> due date..paid date).
$owed = 0; $paid = 0; $due = [];
foreach (fetch_fine_rows($conn) as $r) {
    if ($r['fine']['status'] === 'Paid') { $paid += $r['fine']['amount']; continue; }
    $owed += $r['fine']['amount'];
    if ($r['borrow_status'] !== 'Returned') $due[] = [$r['full_name'], $r['title'], $r['due_date']];
}
usort($due, fn($a, $b) => strcmp($a[2], $b[2]));

// Latest activity: borrows, returns and fine payments, newest first.
$ev = [];
$q = $conn->query("SELECT members.full_name, books.title, borrows.borrow_date, borrows.return_date, fines.paid_date
                   FROM borrows INNER JOIN members ON borrows.member_id = members.member_id
                   INNER JOIN books ON borrows.book_id = books.book_id
                   LEFT JOIN fines ON fines.borrow_id = borrows.borrow_id");
foreach ($q->fetch_all(MYSQLI_ASSOC) as $r) {
    $ev[] = [$r['borrow_date'], 'out',  $r['full_name'] . ' borrowed ' . $r['title']];
    if ($r['return_date']) $ev[] = [$r['return_date'], 'back', $r['full_name'] . ' returned ' . $r['title']];
    if ($r['paid_date'])   $ev[] = [$r['paid_date'],   'fine', $r['full_name'] . ' paid the fine for ' . $r['title']];
}
usort($ev, fn($a, $b) => strcmp($b[0], $a[0]));
$feed = array_map(fn($e) => [$e[1], $e[2], date('j M Y', strtotime($e[0]))], array_slice($ev, 0, 6));

$data = [
    'today' => $today, 'name' => $_SESSION['username'],
    'books' => $n_books, 'members' => $n_members, 'out' => $n_out,
    'b' => $trend_b, 'r' => $trend_r, 'mb' => $month_b, 'mr' => $month_r, 'ml' => $m_labels, 'cats' => $cats, 'all' => $all,
    'owed' => $owed, 'paid' => $paid, 'due' => $due, 'feed' => $feed,
];
?>
<link rel="stylesheet" href="assets/css/dashboard.css">

<div class="dash">
  <section class="hello">
    <div>
      <h1 id="greet">Hello</h1>
      <p id="sum"></p>
    </div>
    <div class="acts">
      <a class="btn btn-primary" href="add_book.php">Add book</a>
      <a class="btn btn-outline" href="add_member.php">Add member</a>
      <a class="btn btn-outline" href="borrow_book.php">Borrow book</a>
      <a class="btn btn-outline" href="view_fines.php">Manage fines</a>
    </div>
  </section>

  <div class="grid">
    <article class="c s8">
      <div class="head"><div><h2>Borrowing activity</h2><p class="sub">Books going out and coming back each day</p></div>
        <div class="seg" id="rng"><button type="button" data-d="7">7 days</button><button type="button" data-d="14" class="on">14 days</button><button type="button" data-d="30">30 days</button><button type="button" data-d="m">6 months</button></div></div>
      <div class="chart" id="trend"><div class="tip" id="tip"></div></div>
      <div class="lg"><span><i style="background:var(--navy2)"></i>Borrowed</span><span><i style="background:var(--gold)"></i>Returned</span></div>
    </article>

    <article class="c s4"><h2>At a glance</h2><p class="sub">Right now</p><div class="kpis" id="kpis"></div></article>

    <article class="c s4 gauge"><h2 style="text-align:left">Fines</h2><p class="sub" style="text-align:left">Collected vs still owed</p>
      <svg viewBox="0 0 200 110" id="gauge" role="img" aria-label="Fines collected versus outstanding"></svg>
      <div class="big" id="gv"></div><div class="sub" style="margin:2px 0 0">still owed today &middot; &#2547;<?php echo (int)FINE_PER_DAY; ?> per day<span id="gp"></span></div></article>

    <article class="c s4"><h2>What people read</h2><p class="sub">Borrows by category</p><div class="donut"><svg viewBox="0 0 120 120" width="130" id="donut"></svg><ul id="cats"></ul></div></article>

    <article class="c s4"><h2>Book of the day</h2><p class="sub">A random pick from the shelves</p>
      <div class="botd"><div class="cov" id="bc"></div><div><b id="bt"></b><p id="bm"></p><button type="button" class="btn btn-sm btn-outline" id="spin">Pick another</button></div></div></article>

    <article class="c s7"><div class="head"><div><h2>Overdue now</h2><p class="sub">Fines keep growing until they are paid</p></div><span class="pill" id="od"></span></div>
      <div id="odb"></div></article>

    <article class="c s5"><h2>Latest activity</h2><p class="sub">Across the library</p><ul class="feed" id="feed"></ul></article>

    <article class="c s12"><h2>Most borrowed</h2><p class="sub">The books members keep coming back to</p><div class="shelf" id="top"></div></article>
  </div>
</div>

<script>window.DASH = <?php echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="assets/js/dashboard.js"></script>

<?php include 'footer.php'; ?>
