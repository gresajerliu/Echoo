<?php
/**
 * =====================================================================
 * ECHOO · components/footer.php — bottom of every page
 * ---------------------------------------------------------------------
 * WHAT:  Prints the toast area, the marketplace state that PHP built
 *        (as JSON inside <script type="application/json">), loads
 *        main.js, and closes </body></html>.
 * WHY:   Handing the state over in the page means main.js can draw the
 *        first screen immediately, without waiting for a second request.
 *        The JSON is encoded with JSON_HEX_* flags so characters like
 *        < > & ' " inside a book title cannot close the <script> tag
 *        (that would be an XSS hole).
 * COURSE: Java 2 (footer component), Java 8 (escaping output for the
 *        place it goes — here: inside a script tag).
 * CONNECTS TO: required by index.php ($initialState) and admin.php
 *        ($loadApp = false: no JavaScript app on that page).
 *        assets/js/store.js → readInitialState() reads #echoo-state.
 *        #echoo-i18n carries the Albanian dictionary (backend/data/
 *        translations-sq.json) for assets/js/i18n.js — the same file PHP
 *        translates with, so both sides always say the same thing.
 *        If $initialState is null (DB not ready), no JSON is printed and
 *        main.js asks api/health.php what is missing.
 * =====================================================================
 */
declare(strict_types=1);
if (!defined('ECHOO_PAGE')) { http_response_code(404); exit; }

$assetVersion = $assetVersion ?? '20261231';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
?>
  <div id="toast-region" class="toast-region" aria-live="polite" aria-atomic="true"></div>
<?php if (isset($initialState) && is_array($initialState)): ?>
  <script id="echoo-state" type="application/json"><?= json_encode($initialState, $jsonFlags) ?></script>
<?php endif; ?>
<?php if (($loadApp ?? true) && echoo_lang() === 'sq'): ?>
  <script id="echoo-i18n" type="application/json"><?= json_encode((object)echoo_translations('sq'), $jsonFlags) ?></script>
<?php endif; ?>
<?php if ($loadApp ?? true): /* admin.php is plain PHP and sets $loadApp = false */ ?>
  <script type="module" src="assets/js/main.js?v=<?= $assetVersion ?>"></script>
<?php endif; ?>
</body>
</html>
