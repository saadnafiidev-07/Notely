<?php
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'session') {
    json_out(['loggedIn' => current_user() !== null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
$user = current_user();
if ($user === null) {
    json_out(['ok' => false, 'error' => 'Please log in again.'], 401);
}
if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['ok' => false, 'error' => 'Session expired. Refresh the page.'], 419);
}

$in = json_decode((string) file_get_contents('php://input'), true);
$in = is_array($in) ? $in : [];
$action = (string) ($in['action'] ?? '');
$uid = (int) $user['id'];
$id  = (int) ($in['id'] ?? 0);
$pdo = db();

function clean_tags(string $raw): string
{
    $tags = [];
    foreach (explode(',', $raw) as $t) {
        $t = trim(preg_replace('/[^\p{L}\p{N} _-]/u', '', $t) ?? '');
        $t = mb_substr($t, 0, 24);
        if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $tags), true)) {
            $tags[] = $t;
        }
    }
    return implode(',', array_slice($tags, 0, 8));
}

try {
    switch ($action) {
        case 'toggle_pin':
        case 'toggle_favorite':
            $col = $action === 'toggle_pin' ? 'is_pinned' : 'is_favorite';
            $pdo->prepare("UPDATE notes SET $col = 1 - $col WHERE id = ? AND user_id = ? AND deleted_at IS NULL")
                ->execute([$id, $uid]);
            $st = $pdo->prepare("SELECT $col FROM notes WHERE id = ? AND user_id = ?");
            $st->execute([$id, $uid]);
            json_out(['ok' => true, 'active' => (bool) $st->fetchColumn()]);

        case 'archive':
            $pdo->prepare('UPDATE notes SET is_archived = 1, is_pinned = 0 WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            flash('success', 'Note archived.');
            json_out(['ok' => true]);

        case 'unarchive':
            $pdo->prepare('UPDATE notes SET is_archived = 0 WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            flash('success', 'Note moved back to your notes.');
            json_out(['ok' => true]);

        case 'trash':
            $pdo->prepare('UPDATE notes SET deleted_at = NOW(), is_pinned = 0 WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            flash('success', 'Note moved to trash.');
            json_out(['ok' => true]);

        case 'restore':
            $pdo->prepare('UPDATE notes SET deleted_at = NULL WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            flash('success', 'Note restored.');
            json_out(['ok' => true]);

        case 'delete': // permanent, only allowed for notes already in the trash
            $pdo->prepare('DELETE FROM notes WHERE id = ? AND user_id = ? AND deleted_at IS NOT NULL')->execute([$id, $uid]);
            flash('success', 'Note deleted permanently.');
            json_out(['ok' => true]);

        case 'empty_trash':
            $pdo->prepare('DELETE FROM notes WHERE user_id = ? AND deleted_at IS NOT NULL')->execute([$uid]);
            flash('success', 'Trash emptied.');
            json_out(['ok' => true]);

        case 'save':
            $title   = mb_substr(trim((string) ($in['title'] ?? '')), 0, 200);
            $content = (string) ($in['content'] ?? '');
            if (strlen($content) > 200000) {
                json_out(['ok' => false, 'error' => 'This note is too long.'], 413);
            }
            $content = sanitize_html($content);
            $tags    = clean_tags((string) ($in['tags'] ?? ''));

            // category must belong to this user
            $catId = (int) ($in['category_id'] ?? 0);
            if ($catId > 0) {
                $st = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND user_id = ?');
                $st->execute([$catId, $uid]);
                $catId = $st->fetch() ? $catId : 0;
            }
            $catParam = $catId > 0 ? $catId : null;

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE notes SET title = ?, content = ?, tags = ?, category_id = ?, updated_at = NOW()
                                     WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
                $st->execute([$title, $content, $tags, $catParam, $id, $uid]);
                $st = $pdo->prepare('SELECT id FROM notes WHERE id = ? AND user_id = ? AND deleted_at IS NULL');
                $st->execute([$id, $uid]);
                if (!$st->fetch()) {
                    json_out(['ok' => false, 'error' => 'Note not found.'], 404);
                }
            } else {
                $pdo->prepare('INSERT INTO notes (user_id, category_id, title, content, tags, created_at, updated_at)
                               VALUES (?, ?, ?, ?, ?, NOW(), NOW())')
                    ->execute([$uid, $catParam, $title, $content, $tags]);
                $id = (int) $pdo->lastInsertId();
            }
            json_out(['ok' => true, 'id' => $id, 'url' => url('php/note.php?id=' . $id)]);

        case 'add_category':
            $name  = clean_name((string) ($in['name'] ?? ''));
            $color = (string) ($in['color'] ?? '');
            if ($name === '' || mb_strlen($name) > 30) {
                json_out(['ok' => false, 'error' => 'Category name must be 1-30 characters.']);
            }
            if (!in_array($color, CATEGORY_COLORS, true)) {
                $color = CATEGORY_COLORS[1];
            }
            $st = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE user_id = ?');
            $st->execute([$uid]);
            if ((int) $st->fetchColumn() >= 20) {
                json_out(['ok' => false, 'error' => 'You can have up to 20 categories.']);
            }
            try {
                $pdo->prepare('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)')->execute([$uid, $name, $color]);
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    json_out(['ok' => false, 'error' => 'You already have a category with this name.']);
                }
                throw $ex;
            }
            flash('success', 'Category added.');
            json_out(['ok' => true]);

        case 'set_theme':
            $theme = ($in['theme'] ?? '') === 'dark' ? 'dark' : 'light';
            $pdo->prepare('UPDATE users SET theme = ? WHERE id = ?')->execute([$theme, $uid]);
            json_out(['ok' => true]);

        default:
            json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (Throwable $ex) {
    error_log('API error: ' . $ex->getMessage());
    json_out(['ok' => false, 'error' => 'Server error. Please try again.'], 500);
}