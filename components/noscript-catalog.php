<?php
/**
 * =====================================================================
 * ECHOO · components/noscript-catalog.php — the shelf, printed by PHP
 * ---------------------------------------------------------------------
 * WHAT:  Inside <noscript>, prints every book that is for sale (title,
 *        author, subject, condition, price, seller's university) with a
 *        PHP foreach loop.
 * WHY:   If JavaScript is off or blocked, the visitor (and a search
 *        engine) still sees the real catalog from MySQL instead of an
 *        empty page. Every value goes through echoo_h() first, so a book
 *        titled <script> is shown as text, never run.
 * COURSE: Java 1 (echo, number_format, conditions), Java 2 (component
 *        required by the page), Java 3 (foreach over an array of arrays,
 *        array_column to build a lookup map), Java 8 (htmlspecialchars
 *        against XSS), Java 7 (printed in the visitor's language).
 * CONNECTS TO: required by index.php, which provides $catalog and
 *        $initialState (built by backend/lib/repository.php).
 * =====================================================================
 */
declare(strict_types=1);
if (!defined('ECHOO_PAGE')) { http_response_code(404); exit; }

$catalog = $catalog ?? [];
// id → name lookups, e.g. ['computer-science' => 'Computer Science']
$subjectNames = array_column($initialState['categories'] ?? [], 'name', 'id');
?>
  <noscript>
    <main class="browse-page" style="padding:32px">
      <h1>Echoo — <?= echoo_h(echoo_t('Every book has another story')) ?></h1>
<?php if ($catalog === []): ?>
      <p><?= echoo_h(echoo_t('The bookshelf is not available right now. Please try again soon.')) ?></p>
<?php else: ?>
      <p><?= echoo_h(echoo_t('{n} books waiting for a new reader. Turn on JavaScript to search, save favorites and buy books.', ['n' => count($catalog)])) ?></p>
      <ul>
<?php foreach ($catalog as $book): ?>
        <li>
          <strong><?= echoo_h($book['title']) ?></strong> — <?= echoo_h($book['author']) ?>
          · <?= echoo_h(echoo_t($subjectNames[$book['category']] ?? 'Other subjects')) ?>
          · <?= echoo_h(echoo_t($book['condition'] === 'Like New' ? 'Like new' : $book['condition'])) ?>
          · <?= echoo_h(echoo_format_money((float)$book['price'])) ?>
<?php if ($book['university'] !== ''): ?>
          · <?= echoo_h($book['university']) ?>
<?php endif; ?>
        </li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </main>
  </noscript>
