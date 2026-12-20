<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_login(); // Book list is not public — must be logged in (Admin or Member).
require_once __DIR__ . '/includes/db_connect.php';

$sql = "SELECT books.book_id, books.title, books.isbn, books.publication_year, books.edition,
               books.total_copies, books.available_copies, books.shelf_no, books.cover_image,
               authors.author_name, categories.category_name, publishers.publisher_name,
               (SELECT COUNT(*) FROM borrows WHERE borrows.book_id = books.book_id) AS times_borrowed
        FROM books
        INNER JOIN authors ON books.author_id = authors.author_id
        INNER JOIN categories ON books.category_id = categories.category_id
        INNER JOIN publishers ON books.publisher_id = publishers.publisher_id
        ORDER BY books.book_id";
$books = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);

// Shelf 1: most recently added. Shelf 2: most borrowed. Then the full catalogue.
$whats_new = array_slice(array_reverse($books), 0, 6);

$loved = array_filter($books, fn($b) => (int)$b['times_borrowed'] > 0);
usort($loved, fn($a, $b) => $b['times_borrowed'] <=> $a['times_borrowed'] ?: $a['book_id'] <=> $b['book_id']);
$loved = array_slice($loved, 0, 6);

/** One cover card: cover art + action button underneath. */
function book_card(array $b): void {
    $available = (int)$b['available_copies'] > 0;
    ?>
    <div class="book-card">
      <button type="button" class="cover-btn" data-book='<?php echo h(json_encode([
          'id' => (int)$b['book_id'], 'title' => $b['title'], 'author' => $b['author_name'],
          'isbn' => $b['isbn'], 'year' => $b['publication_year'], 'edition' => $b['edition'],
          'total' => (int)$b['total_copies'], 'available' => (int)$b['available_copies'],
          'shelf' => $b['shelf_no'], 'category' => $b['category_name'], 'publisher' => $b['publisher_name'],
      ], JSON_UNESCAPED_UNICODE)); ?>' aria-label="Details for <?php echo h($b['title']); ?>">
        <?php echo render_cover($b); ?>
      </button>
      <?php if (is_admin() && $available): ?>
        <a class="book-action primary" href="borrow_book.php?book_id=<?php echo (int)$b['book_id']; ?>">Borrow</a>
      <?php else: ?>
        <button type="button" class="book-action secondary open-details"><?php echo $available ? 'Learn More' : 'Unavailable'; ?></button>
      <?php endif; ?>
    </div>
    <?php
}

$page_title = "Books";
include 'header.php';
?>

<?php if (!empty($_GET['deleted'])): ?>
<div class="alert alert-success">Book deleted successfully.</div>
<?php endif; ?>
<?php if (!empty($_GET['error'])): ?>
<div class="alert alert-error"><?php echo h($_GET['error']); ?></div>
<?php endif; ?>

<div class="shelf-page">
  <div class="shelf-toolbar">
    <input type="search" id="bookSearch" placeholder="Search title, author, ISBN or category…" autocomplete="off">
    <?php if (is_admin()): ?><a class="btn btn-primary" href="add_book.php">+ Add New Book</a><?php endif; ?>
  </div>

  <div id="shelves">
    <?php if ($whats_new): ?>
    <section class="shelf">
      <h2>What's new</h2>
      <div class="shelf-row"><?php foreach ($whats_new as $b) book_card($b); ?></div>
    </section>
    <?php endif; ?>

    <?php if ($loved): ?>
    <section class="shelf">
      <h2>Books we love</h2>
      <div class="shelf-row"><?php foreach ($loved as $b) book_card($b); ?></div>
    </section>
    <?php endif; ?>
  </div>

  <section class="shelf" id="allBooks">
    <h2>All books <small class="muted" id="bookCount">(<?php echo count($books); ?>)</small></h2>
    <div class="shelf-grid">
      <?php foreach ($books as $b): ?>
      <div class="grid-item" data-search="<?php echo h(strtolower($b['title'] . ' ' . $b['author_name'] . ' ' . $b['isbn'] . ' ' . $b['category_name'])); ?>">
        <?php book_card($b); ?>
      </div>
      <?php endforeach; ?>
    </div>
    <p id="noResults" class="muted" hidden>No books match your search.</p>
  </section>
</div>

<dialog id="bookDialog" class="book-dialog">
  <button type="button" class="dlg-close" aria-label="Close">&times;</button>
  <div class="dlg-body">
    <div class="dlg-cover"></div>
    <div class="dlg-info">
      <h3 id="dTitle"></h3>
      <p class="dlg-author" id="dAuthor"></p>
      <span class="badge" id="dAvail"></span>
      <dl>
        <dt>Category</dt><dd id="dCategory"></dd>
        <dt>Publisher</dt><dd id="dPublisher"></dd>
        <dt>ISBN</dt><dd id="dIsbn"></dd>
        <dt>Year / Edition</dt><dd id="dYear"></dd>
        <dt>Shelf</dt><dd id="dShelf"></dd>
        <dt>Copies</dt><dd id="dCopies"></dd>
      </dl>
      <?php if (is_admin()): ?>
      <div class="dlg-actions">
        <a class="btn btn-sm btn-primary" id="dBorrow" href="#">Borrow</a>
        <a class="btn btn-sm btn-outline" id="dEdit" href="#">Edit</a>
        <form method="POST" action="delete_book.php" id="dDelete" onsubmit="return confirm('Delete this book?');" style="display:inline;">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="id" value="">
          <button type="submit" class="btn-sm">Delete</button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </div>
</dialog>

<script>
(function () {
  var dlg = document.getElementById('bookDialog');
  var $ = function (id) { return document.getElementById(id); };

  function openDetails(card) {
    var b = JSON.parse(card.querySelector('.cover-btn').dataset.book);
    $('dTitle').textContent = b.title;
    $('dAuthor').textContent = 'by ' + b.author;
    $('dCategory').textContent = b.category;
    $('dPublisher').textContent = b.publisher;
    $('dIsbn').textContent = b.isbn || '—';
    $('dYear').textContent = (b.year || '—') + (b.edition ? ' · ' + b.edition + ' ed.' : '');
    $('dShelf').textContent = b.shelf || '—';
    $('dCopies').textContent = b.available + ' available of ' + b.total;
    var av = $('dAvail');
    av.textContent = b.available > 0 ? 'Available' : 'All copies borrowed';
    av.className = 'badge ' + (b.available > 0 ? 'badge-ok' : 'badge-bad');
    var cover = card.querySelector('.cover').cloneNode(true);
    var holder = dlg.querySelector('.dlg-cover');
    holder.innerHTML = ''; holder.appendChild(cover);
    if ($('dEdit')) {
      $('dEdit').href = 'edit_book.php?id=' + b.id;
      $('dBorrow').href = 'borrow_book.php?book_id=' + b.id;
      $('dBorrow').style.display = b.available > 0 ? '' : 'none';
      $('dDelete').querySelector('input[name=id]').value = b.id;
    }
    dlg.showModal();
  }

  document.addEventListener('click', function (e) {
    var card = e.target.closest('.book-card');
    if (card && e.target.closest('.cover-btn, .open-details')) openDetails(card);
    if (e.target === dlg || e.target.closest('.dlg-close')) dlg.close();
  });

  var search = $('bookSearch'), items = document.querySelectorAll('.grid-item');
  search.addEventListener('input', function () {
    var q = search.value.trim().toLowerCase(), shown = 0;
    items.forEach(function (it) {
      var ok = !q || it.dataset.search.indexOf(q) !== -1;
      it.hidden = !ok; if (ok) shown++;
    });
    $('shelves').hidden = !!q;           // while searching, show only the results grid
    $('bookCount').textContent = '(' + shown + ')';
    $('noResults').hidden = shown !== 0;
  });
})();
</script>

<?php include 'footer.php'; ?>
