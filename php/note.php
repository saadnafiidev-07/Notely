<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

$id   = (int) ($_GET['id'] ?? 0);
$note = null;

if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM notes WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
    $st->execute([$id, $uid]);
    $note = $st->fetch();
    if (!$note) {
        flash('error', 'That note could not be found.');
        redirect('php/dashboard.php');
    }
}

$st = $pdo->prepare('SELECT id, name FROM categories WHERE user_id = ? ORDER BY id');
$st->execute([$uid]);
$categories = $st->fetchAll();

$selectedCat = $note ? (int) $note['category_id'] : (int) ($_GET['cat'] ?? ($categories[0]['id'] ?? 0));

$content = $note ? sanitize_html((string) $note['content']) : '';
$isEmpty = trim(strip_tags($content)) === '';

app_start($note ? 'Edit note' : 'New note', '', 0);
?>
<div class="editor-page" id="editor-root" data-id="<?= $note ? (int) $note['id'] : 0 ?>"
     data-autosave="<?= (int) $user['autosave'] ?>">
    <div class="editor-heading">
        <a class="back-link" href="<?= e(url('php/dashboard.php')) ?>"><?= icon('arrow-left', 16) ?> Back to notes</a>
        <div class="editor-actions">
            <span class="save-status saved" id="save-status"><?= icon('check', 14) ?> <b>All changes saved</b></span>
            <span id="note-extras" <?= $note ? '' : 'hidden' ?>>
                <button class="icon-btn<?= $note && $note['is_favorite'] ? ' active' : '' ?>" data-action="toggle_favorite"
                        data-id="<?= $note ? (int) $note['id'] : 0 ?>" data-inplace title="Favorite" aria-label="Favorite"><?= icon('star') ?></button>
                <button class="icon-btn<?= $note && $note['is_pinned'] ? ' active' : '' ?>" data-action="toggle_pin"
                        data-id="<?= $note ? (int) $note['id'] : 0 ?>" data-inplace title="Pin" aria-label="Pin"><?= icon('pin') ?></button>
                <button class="icon-btn danger" data-action="trash" data-id="<?= $note ? (int) $note['id'] : 0 ?>"
                        data-redirect="<?= e(url('php/dashboard.php')) ?>" title="Move to trash" aria-label="Move to trash"><?= icon('trash') ?></button>
            </span>
            <button class="btn btn-primary" id="save-btn" type="button">Save note</button>
        </div>
    </div>

    <div class="editor-shell">
        <div class="editor-meta">
            <label class="select-pill">
                <select id="note-category" aria-label="Category">
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= $selectedCat === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                    <option value="0"<?= $selectedCat === 0 ? ' selected' : '' ?>>No category</option>
                </select>
            </label>
            <label class="tags-input">
                <?= icon('tag', 16) ?>
                <input id="note-tags" type="text" maxlength="200" placeholder="Add tags (comma separated)"
                       value="<?= e($note['tags'] ?? '') ?>">
            </label>
            <span class="meta-time"><?= $note ? e(time_label((string) $note['updated_at'])) : 'New note' ?></span>
        </div>

        <div class="editor-body">
            <input id="note-title" class="title-input" type="text" maxlength="200" placeholder="Untitled note"
                   value="<?= e($note['title'] ?? '') ?>" autocomplete="off">

            <div class="toolbar" role="toolbar" aria-label="Formatting">
                <button type="button" data-cmd="bold" title="Bold (Ctrl+B)"><?= icon('bold', 17) ?></button>
                <button type="button" data-cmd="italic" title="Italic (Ctrl+I)"><?= icon('italic', 17) ?></button>
                <button type="button" data-cmd="underline" title="Underline (Ctrl+U)"><?= icon('underline', 17) ?></button>
                <span class="sep"></span>
                <button type="button" data-cmd="insertUnorderedList" title="Bullet list"><?= icon('list', 17) ?></button>
                <button type="button" data-cmd="insertOrderedList" title="Numbered list"><?= icon('list-ol', 17) ?></button>
                <span class="sep"></span>
                <button type="button" data-cmd="justifyLeft" title="Align left"><?= icon('align-left', 17) ?></button>
                <button type="button" data-cmd="justifyCenter" title="Align center"><?= icon('align-center', 17) ?></button>
                <span class="sep"></span>
                <button type="button" id="link-btn" title="Insert link"><?= icon('link', 17) ?></button>
            </div>

            <div id="note-body" class="note-editable<?= $isEmpty ? ' is-empty' : '' ?>" contenteditable="true"
                 role="textbox" aria-multiline="true" aria-label="Note content"
                 data-placeholder="Start writing your thoughts…"><?= $content /* sanitized HTML */ ?></div>
        </div>
    </div>
</div>

<dialog id="link-dialog" class="dialog">
    <form id="link-form" method="dialog">
        <h3>Insert link</h3>
        <label class="field"><span>URL</span>
            <input type="text" id="link-url" placeholder="https://example.com" required>
        </label>
        <div class="alert alert-error" id="link-error" role="alert" hidden><?= icon('alert', 18) ?><span>Enter a valid http(s) or mailto address.</span></div>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>Cancel</button>
            <button type="submit" class="btn btn-primary">Insert</button>
        </div>
    </form>
</dialog>
<?php app_end(['editor.js']);