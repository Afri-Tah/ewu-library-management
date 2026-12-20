<?php
/** Shortcut for safe HTML output (prevents XSS from stored/user data). */
function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// "Today" must be the library's local day, not the server's default zone.
date_default_timezone_set('Asia/Dhaka');

/** Fine rate: 20 Taka for every day a book is kept past its due date. */
if (!defined('FINE_PER_DAY')) {
    define('FINE_PER_DAY', 20);
}

/**
 * Whole days between $due_date and $as_of (defaults to today), clamped to >= 0.
 * Single source of truth for "how late is it".
 */
function days_late(string $due_date, ?string $as_of = null): int {
    $as_of = $as_of ?? date('Y-m-d');
    $diff  = (int) floor((strtotime($as_of) - strtotime($due_date)) / 86400);
    return max(0, $diff);
}

/**
 * The status a borrow record should actually be showing right now.
 * Nothing writes 'Overdue' to the DB, so derive it for display.
 */
function effective_borrow_status(string $status, string $due_date): string {
    if ($status !== 'Returned' && days_late($due_date) > 0) {
        return 'Overdue';
    }
    return $status;
}

/**
 * Work out the fine for one borrow record.
 *
 * RULE
 *   - Fine starts the day after the due date and costs FINE_PER_DAY per day.
 *   - UNPAID: it keeps running, counted from the due date up to TODAY
 *     (so it grows every day until somebody pays it, whether or not the
 *     book has already been brought back).
 *   - PAID:   it is frozen, counted from the due date up to the day it was PAID.
 *
 * @param string      $due_date    borrows.due_date
 * @param string|null $fine_status fines.status ('Paid'/'Unpaid') or null if no fines row yet
 * @param string|null $paid_date   fines.paid_date
 * @param float|null  $stored      fines.amount (only used for old "Paid" rows that have no paid_date)
 * @return array{days:int, amount:float, status:string, until:?string, running:bool}
 */
function compute_fine(string $due_date, ?string $fine_status, ?string $paid_date, ?float $stored = null): array {
    if ($fine_status === 'Paid') {
        if ($paid_date) {
            $days = days_late($due_date, $paid_date);
            return ['days' => $days, 'amount' => $days * FINE_PER_DAY,
                    'status' => 'Paid', 'until' => $paid_date, 'running' => false];
        }
        // Legacy row paid before paid_date existed: trust the amount saved back then.
        $amount = (float)($stored ?? 0);
        return ['days' => (int) round($amount / FINE_PER_DAY), 'amount' => $amount,
                'status' => 'Paid', 'until' => null, 'running' => false];
    }

    $today = date('Y-m-d');
    $days  = days_late($due_date, $today);
    return ['days' => $days, 'amount' => $days * FINE_PER_DAY,
            'status' => 'Unpaid', 'until' => $today, 'running' => true];
}

/**
 * Every borrow that has (or has ever had) a fine, with the fine already computed.
 * Pass a user_id to limit it to one member; null = everyone (admin).
 * Rows come back as the borrow/fine columns plus a 'fine' key from compute_fine().
 */
function fetch_fine_rows(mysqli $conn, ?int $user_id = null): array {
    $today = date('Y-m-d');
    $sql = "SELECT borrows.borrow_id, members.full_name, books.title,
                   borrows.due_date, borrows.return_date, borrows.status AS borrow_status,
                   fines.fine_id, fines.amount AS stored_amount,
                   fines.status AS fine_status, fines.paid_date
            FROM borrows
            INNER JOIN members ON borrows.member_id = members.member_id
            INNER JOIN books   ON borrows.book_id   = books.book_id
            LEFT JOIN  fines   ON fines.borrow_id   = borrows.borrow_id
            WHERE (fines.fine_id IS NOT NULL
                   -- still out and past its due date ...
                   OR (borrows.status <> 'Returned' AND borrows.due_date < ?)
                   -- ... or was brought back late. Books returned on time never carry a fine.
                   OR (borrows.return_date IS NOT NULL AND borrows.return_date > borrows.due_date))";
    $types  = "s";
    $params = [$today];
    if ($user_id !== null) {
        $sql    .= " AND members.user_id = ?";
        $types  .= "i";
        $params[] = $user_id;
    }
    $sql .= " ORDER BY borrows.due_date DESC, borrows.borrow_id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $out = [];
    foreach ($rows as $r) {
        $r['fine'] = compute_fine(
            $r['due_date'], $r['fine_status'], $r['paid_date'],
            $r['stored_amount'] !== null ? (float)$r['stored_amount'] : null
        );
        if ($r['fine']['amount'] > 0) {   // skip borrows that never went late
            $out[] = $r;
        }
    }
    return $out;
}

/* ------------------------------------------------------------------
 * Book covers
 * ------------------------------------------------------------------ */

const COVER_DIR = __DIR__ . '/../uploads/covers';

/** Is this stored cover value something we can put in an <img src>? */
function cover_src(?string $cover): ?string {
    $cover = trim((string)$cover);
    if ($cover === '') return null;
    if (preg_match('#^https?://#i', $cover)) return $cover;
    if (preg_match('#^uploads/covers/[A-Za-z0-9._-]+$#', $cover)) return $cover;
    return null;
}

/**
 * Handle an uploaded cover file. Returns the relative path to store,
 * or null when nothing was uploaded / validation failed (error pushed to $errors).
 */
function save_cover_upload(?array $file, array &$errors): ?string {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "The cover image could not be uploaded.";
        return null;
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        $errors[] = "Cover image must be 3 MB or smaller.";
        return null;
    }
    $info = @getimagesize($file['tmp_name']);
    $ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'][$info[2] ?? 0] ?? null;
    if (!$ext) {
        $errors[] = "Cover must be a JPG, PNG, WEBP or GIF image.";
        return null;
    }
    if (!is_dir(COVER_DIR)) @mkdir(COVER_DIR, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.' . $ext;   // never trust the client filename
    if (!move_uploaded_file($file['tmp_name'], COVER_DIR . '/' . $name)) {
        $errors[] = "Could not save the cover image.";
        return null;
    }
    return 'uploads/covers/' . $name;
}

/** Remove a previously uploaded local cover (never touches remote URLs). */
function delete_local_cover(?string $cover): void {
    if ($cover && preg_match('#^uploads/covers/([A-Za-z0-9._-]+)$#', $cover, $m)) {
        @unlink(COVER_DIR . '/' . $m[1]);
    }
}

/**
 * Cover art block. Uses the real image when there is one; otherwise (or if the
 * image fails to load) shows a generated cover with the title + author so the
 * shelf never has blank holes.
 */
function render_cover(array $book): string {
    $title  = (string)$book['title'];
    $author = (string)($book['author_name'] ?? '');
    $hue    = crc32($title) % 360;
    $style  = '--c1:hsl(' . $hue . ',45%,32%);--c2:hsl(' . (($hue + 40) % 360) . ',55%,18%)';
    $html  = '<div class="cover" style="' . h($style) . '">';
    $html .= '<div class="cover-gen"><span class="cg-title">' . h($title) . '</span>'
           . '<span class="cg-author">' . h($author) . '</span></div>';
    // Priority: the admin's own cover (upload/URL) -> the book's real cover from
    // Open Library, looked up by ISBN -> the generated cover above.
    $src = cover_src($book['cover_image'] ?? null);
    if (!$src) {
        $isbn = preg_replace('/[^0-9Xx]/', '', (string)($book['isbn'] ?? ''));
        if ($isbn !== '') $src = 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false';
    }
    if ($src) {
        $html .= '<img src="' . h($src) . '" alt="Cover of ' . h($title) . '" loading="lazy" onerror="this.remove()">';
    }
    return $html . '</div>';
}

/** Image URL for a book: its own cover, else the Open Library cover by ISBN, else null. */
function cover_url_for(array $book): ?string {
    $src = cover_src($book['cover_image'] ?? null);
    if ($src) return $src;
    $isbn = preg_replace('/[^0-9Xx]/', '', (string)($book['isbn'] ?? ''));
    return $isbn !== '' ? 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg?default=false' : null;
}
