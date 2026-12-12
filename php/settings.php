<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

$tabs = [
    'profile'    => ['Profile',    'user'],
    'security'   => ['Security',   'lock'],
    'appearance' => ['Appearance', 'sun'],
    'categories' => ['Categories', 'tag'],
];
$tab = in_array($_GET['tab'] ?? '', array_keys($tabs), true) ? $_GET['tab'] : 'profile';

function back(string $tab): never
{
    redirect('php/settings.php?tab=' . $tab);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        case 'update_profile':
            $first = clean_name((string) ($_POST['first_name'] ?? ''));
            $last  = clean_name((string) ($_POST['last_name'] ?? ''));
            if ($err = name_error($first, 'First name') ?? name_error($last, 'Last name')) {
                flash('error', $err);
            } else {
                $pdo->prepare('UPDATE users SET first_name = ?, last_name = ? WHERE id = ?')->execute([$first, $last, $uid]);
                flash('success', 'Your name has been updated.');
            }
            back('profile');

        case 'change_password':
            $current = (string) ($_POST['current'] ?? '');
            $new     = (string) ($_POST['new'] ?? '');
            $confirm = (string) ($_POST['confirm'] ?? '');

            $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $st->execute([$uid]);
            $hash = (string) $st->fetchColumn();

            if (!password_verify($current, $hash)) {
                flash('error', 'Your current password is incorrect.');
            } elseif ($err = password_error($new)) {
                flash('error', $err);
            } elseif ($new !== $confirm) {
                flash('error', 'The new passwords do not match.');
            } elseif (password_verify($new, $hash)) {
                flash('error', 'Choose a password different from the current one.');
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                session_regenerate_id(true);
                flash('success', 'Password changed successfully.');
            }
            back('security');

        case 'update_preferences':
            $theme   = ($_POST['theme'] ?? '') === 'dark' ? 'dark' : 'light';
            $compact = isset($_POST['compact_cards']) ? 1 : 0;
            $auto    = isset($_POST['autosave']) ? 1 : 0;
            $pdo->prepare('UPDATE users SET theme = ?, compact_cards = ?, autosave = ? WHERE id = ?')
                ->execute([$theme, $compact, $auto, $uid]);
            flash('success', 'Preferences saved.');
            back('appearance');

        case 'delete_category':
            $pdo->prepare('DELETE FROM categories WHERE id = ? AND user_id = ?')
                ->execute([(int) ($_POST['id'] ?? 0), $uid]);
            flash('success', 'Category deleted. Its notes were kept without a category.');
            back('categories');

        case 'delete_account':
            if (($_POST['confirm_text'] ?? '') !== 'DELETE') {
                flash('error', 'Type DELETE to confirm. Your account was not deleted.');
                back('profile');
            }
            // ask for the password again before deleting
            $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $st->execute([$uid]);
            if (!password_verify((string) ($_POST['password'] ?? ''), (string) $st->fetchColumn())) {
                flash('error', 'Incorrect password. Your account was not deleted.');
                back('profile');
            }
            // notes and categories go with it (ON DELETE CASCADE)
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
            logout_user();
            flash('success', 'Your account and all its data have been deleted.');
            redirect('index.html');
    }
    back($tab);
}

$st = $pdo->prepare('SELECT c.id, c.name, c.color, COUNT(n.id) AS notes
                     FROM categories c LEFT JOIN notes n ON n.category_id = c.id
                     WHERE c.user_id = ? GROUP BY c.id, c.name, c.color ORDER BY c.id');
$st->execute([$uid]);
$categories = $st->fetchAll();

app_start('Settings', 'settings');
?>
<div class="content">
    <section class="page-heading">
        <div class="heading-with-icon">
            <span class="stat-icon blue heading-icon"><?= icon('settings', 26) ?></span>
            <div>
                <p class="eyebrow">Preferences</p>
                <h1>Settings</h1>
                <p class="lead">Customize your <?= e(APP_NAME) ?> experience.</p>
            </div>
        </div>
    </section>

    <div class="settings-layout">
        <nav class="settings-tabs">
            <?php foreach ($tabs as $key => [$label, $ico]): ?>
                <a class="<?= $tab === $key ? 'active' : '' ?>" href="<?= e(url('php/settings.php?tab=' . $key)) ?>"><?= icon($ico) ?> <?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="settings-panel">
<?php if ($tab === 'profile'): ?>
            <div class="panel-head"><span class="stat-icon blue"><?= icon('user', 20) ?></span>
                <div><h2>Profile</h2><p>How you appear in <?= e(APP_NAME) ?>.</p></div></div>
            <form method="post" class="form panel-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="update_profile">
                <div class="field-row">
                    <label class="field"><span>First name</span>
                        <input type="text" name="first_name" value="<?= e($user['first_name']) ?>" maxlength="40" required autocomplete="given-name"></label>
                    <label class="field"><span>Last name</span>
                        <input type="text" name="last_name" value="<?= e($user['last_name']) ?>" maxlength="40" required autocomplete="family-name"></label>
                </div>
                <label class="field"><span>Email</span>
                    <input type="email" value="<?= e($user['email']) ?>" disabled>
                    <small class="hint">Your email is used to log in and can't be changed here.</small></label>
                <div><button class="btn btn-primary" type="submit">Save changes</button></div>
            </form>

            <div class="danger-zone">
                <span class="stat-icon danger"><?= icon('warning', 22) ?></span>
                <div>
                    <h3>Delete account</h3>
                    <p>Permanently remove your account and every note and category. This can't be undone.</p>
                </div>
                <button type="button" class="btn btn-danger" data-open-dialog="delete-dialog"><?= icon('trash', 16) ?> Delete account</button>
            </div>

<?php elseif ($tab === 'security'): ?>
            <div class="panel-head"><span class="stat-icon blue"><?= icon('lock', 20) ?></span>
                <div><h2>Security</h2><p>Keep your account safe with a strong password.</p></div></div>
            <form method="post" class="form panel-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="change_password">
                <label class="field"><span>Current password</span>
                    <input type="password" name="current" required autocomplete="current-password"></label>
                <label class="field"><span>New password</span>
                    <input type="password" name="new" required autocomplete="new-password">
                    <small class="hint">At least 8 characters, with a letter and a number.</small></label>
                <label class="field"><span>Confirm new password</span>
                    <input type="password" name="confirm" required autocomplete="new-password"></label>
                <div><button class="btn btn-primary" type="submit">Update password</button></div>
            </form>


<?php elseif ($tab === 'appearance'): ?>
            <div class="panel-head"><span class="stat-icon blue"><?= icon('sun', 20) ?></span>
                <div><h2>Appearance</h2><p>Make <?= e(APP_NAME) ?> feel right for you.</p></div></div>
            <form method="post" class="panel-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="update_preferences">
                <div class="setting-row">
                    <div><strong>Color theme</strong><small>Choose how <?= e(APP_NAME) ?> looks on your devices.</small></div>
                    <div class="segmented">
                        <label><input type="radio" name="theme" value="light"<?= $user['theme'] === 'light' ? ' checked' : '' ?>><span><?= icon('sun', 16) ?> Light</span></label>
                        <label><input type="radio" name="theme" value="dark"<?= $user['theme'] === 'dark' ? ' checked' : '' ?>><span><?= icon('moon', 16) ?> Dark</span></label>
                    </div>
                </div>
                <div class="setting-row">
                    <div><strong>Compact note cards</strong><small>Show more notes at once in your grid.</small></div>
                    <label class="switch"><input type="checkbox" name="compact_cards"<?= $user['compact_cards'] ? ' checked' : '' ?>><i></i></label>
                </div>
                <div class="setting-row">
                    <div><strong>Auto-save notes</strong><small>Save your changes while you type.</small></div>
                    <label class="switch"><input type="checkbox" name="autosave"<?= $user['autosave'] ? ' checked' : '' ?>><i></i></label>
                </div>
                <div class="panel-foot"><button class="btn btn-primary" type="submit">Save preferences</button></div>
            </form>

<?php else: ?>
            <div class="panel-head"><span class="stat-icon blue"><?= icon('tag', 20) ?></span>
                <div><h2>Categories</h2><p>Add new categories from the sidebar. Remove the ones you no longer need.</p></div></div>
            <ul class="cat-list">
                <?php foreach ($categories as $c): ?>
                    <li>
                        <span class="dot" style="--cat:<?= e($c['color']) ?>"></span>
                        <strong><?= e($c['name']) ?></strong>
                        <small><?= (int) $c['notes'] ?> note<?= (int) $c['notes'] === 1 ? '' : 's' ?></small>
                        <form method="post">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete_category">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="icon-btn ghost danger" type="submit" aria-label="Delete <?= e($c['name']) ?>"
                                    data-confirm-submit="Delete the “<?= e($c['name']) ?>” category? Its notes will be kept."><?= icon('trash', 16) ?></button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
<?php endif; ?>
        </div>
    </div>
</div>

<dialog id="delete-dialog" class="dialog">
    <form method="post" id="delete-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete_account">
        <span class="dialog-icon"><?= icon('warning', 22) ?></span>
        <h3>Delete your account?</h3>
        <p>Your account, notes and categories will be erased from our database for good. There is no way to recover them.</p>
        <label class="field"><span>Type <b>DELETE</b> to confirm</span>
            <input type="text" name="confirm_text" id="delete-confirm" autocomplete="off" placeholder="DELETE"></label>
        <label class="field"><span>Your password</span>
            <input type="password" name="password" required autocomplete="current-password"></label>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>Cancel</button>
            <button type="submit" class="btn btn-danger" id="delete-submit" disabled>Delete my account</button>
        </div>
    </form>
</dialog>
<?php app_end();