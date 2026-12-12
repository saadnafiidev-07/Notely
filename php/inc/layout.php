<?php
declare(strict_types=1);

function page_head(string $title, array $opt = []): void
{
    $user  = current_user();
    $theme = $user['theme'] ?? null;      // logged-in users: theme saved in DB
    $body  = trim(($opt['body'] ?? '') . (!empty($user['compact_cards']) ? ' compact' : ''));
    ?>
<!doctype html>
<html lang="en"<?= $theme ? ' data-theme="' . e($theme) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
    <meta name="description" content="<?= e(APP_NAME) ?> is a calm, private place to capture notes, ideas and tasks.">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('img/favicon.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/responsive.css')) ?>">
    <script src="<?= e(asset('js/theme.js')) ?>"></script>
</head>
<body class="<?= e($body) ?>" data-auth="<?= $user ? '1' : '0' ?>" data-api="<?= e(url('php/api.php')) ?>">
<?php
}

function page_end(array $scripts = []): void
{
    ?>
<div class="toasts" aria-live="polite">
    <?php foreach (pull_flash() as $f): ?>
        <?= toast_html($f['type'], $f['msg']) ?>
    <?php endforeach; ?>
</div>

<dialog id="confirm-dialog" class="dialog">
    <form method="dialog">
        <span class="dialog-icon"><span class="ico-warning"><?= icon('warning', 22) ?></span><span class="ico-logout"><?= icon('log-out', 22) ?></span></span>
        <h3 id="confirm-title">Are you sure?</h3>
        <p id="confirm-msg"></p>
        <div class="dialog-actions">
            <button value="cancel" class="btn btn-ghost">Cancel</button>
            <button value="ok" class="btn btn-danger" id="confirm-ok">Confirm</button>
        </div>
    </form>
</dialog>

<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset('js/' . $s)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

const TOAST_TITLES = ['success' => 'Done', 'error' => 'Something went wrong', 'info' => 'Heads up'];

function toast_html(string $type, string $message): string
{
    $type = isset(TOAST_TITLES[$type]) ? $type : 'info';
    $ico  = ['success' => 'check-circle', 'error' => 'alert', 'info' => 'info'][$type];
    return '<div class="toast toast-' . $type . '" role="status">'
        . '<span class="toast-icon">' . icon($ico, 20) . '</span>'
        . '<div class="toast-body"><strong>' . e(TOAST_TITLES[$type]) . '</strong><p>' . e($message) . '</p></div>'
        . '<button type="button" class="toast-close" aria-label="Dismiss">' . icon('x', 16) . '</button>'
        . '<i class="toast-progress"></i></div>';
}

// inline alert used inside forms
function alert_box(string $type, string $message, string $extra = ''): string
{
    $ico = $type === 'error' ? 'alert' : ($type === 'success' ? 'check-circle' : 'info');
    return '<div class="alert alert-' . e($type) . '" role="alert"' . $extra . '>' . icon($ico, 18)
        . '<span>' . e($message) . '</span></div>';
}

function brand(string $href = 'index.php'): string
{
    return '<a class="brand" href="' . e(url($href)) . '"><span class="brand-mark">' . icon('file', 20)
        . '<i></i></span>' . e(APP_NAME) . '</a>';
}

function theme_toggle(): string
{
    return '<button type="button" class="icon-btn" data-theme-toggle aria-label="Toggle light/dark theme" title="Toggle theme">'
        . '<span class="t-moon">' . icon('moon') . '</span><span class="t-sun">' . icon('sun') . '</span></button>';
}

function app_start(string $title, string $active = '', int $catId = 0, array $opt = []): void
{
    $user = require_login();
    $uid  = (int) $user['id'];
    $pdo  = db();

    $st = $pdo->prepare('SELECT id, name, color FROM categories WHERE user_id = ? ORDER BY id');
    $st->execute([$uid]);
    $categories = $st->fetchAll();

    $st = $pdo->prepare('SELECT category_id, COUNT(*) AS c FROM notes
                         WHERE user_id = ? AND is_archived = 0 AND deleted_at IS NULL GROUP BY category_id');
    $st->execute([$uid]);
    $counts = [];
    $total  = 0;
    foreach ($st->fetchAll() as $row) {
        $counts[(int) $row['category_id']] = (int) $row['c'];
        $total += (int) $row['c'];
    }

    $nav = [
        'dashboard' => ['Dashboard',    'php/dashboard.php',                 'home'],
        'all'       => ['All Notes',    'php/dashboard.php?view=all',        'file'],
        'favorites' => ['Favorites',    'php/dashboard.php?view=favorites',  'star'],
        'recent'    => ['Recent Notes', 'php/dashboard.php?view=recent',     'clock'],
        'archived'  => ['Archived',     'php/dashboard.php?view=archived',   'archive'],
        'trash'     => ['Trash',        'php/dashboard.php?view=trash',      'trash'],
    ];

    page_head($title, ['body' => 'app']);
    ?>
<div class="sidebar-backdrop" data-sidebar-toggle></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-top">
        <?= brand('php/dashboard.php') ?>
        <button class="icon-btn mobile-only" data-sidebar-toggle aria-label="Close menu"><?= icon('x') ?></button>
    </div>

    <a class="quick-create" href="<?= e(url('php/note.php')) ?>"><?= icon('plus') ?> New note</a>

    <div class="nav-label">Workspace</div>
    <nav class="nav">
        <?php foreach ($nav as $key => [$label, $href, $ico]): ?>
            <a class="nav-item<?= $active === $key && !$catId ? ' active' : '' ?>" href="<?= e(url($href)) ?>">
                <?= icon($ico) ?><span><?= e($label) ?></span>
                <?php if ($key === 'all'): ?><em><?= $total ?></em><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="category-nav">
        <div class="nav-label nav-label-row">
            <span>Categories</span>
            <button type="button" class="plain-btn" data-open-category aria-label="Add category"><?= icon('plus', 16) ?></button>
        </div>
        <?php foreach ($categories as $c): ?>
            <a class="category-item<?= $catId === (int) $c['id'] ? ' selected' : '' ?>"
               href="<?= e(url('php/dashboard.php?view=all&cat=' . (int) $c['id'])) ?>">
                <span class="dot" style="--cat:<?= e($c['color']) ?>"></span>
                <span class="grow"><?= e($c['name']) ?></span>
                <em><?= $counts[(int) $c['id']] ?? 0 ?></em>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="sidebar-bottom">
        <a class="nav-item<?= $active === 'settings' ? ' active' : '' ?>" href="<?= e(url('php/settings.php')) ?>">
            <?= icon('settings') ?><span>Settings</span>
        </a>
        <div class="profile">
            <div class="avatar"><?= e(initials($user['name'])) ?></div>
            <div class="profile-text">
                <strong><?= e($user['name']) ?></strong>
                <span><?= e($user['email']) ?></span>
            </div>
            <form method="post" action="<?= e(url('php/logout.php')) ?>" class="logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="plain-btn" title="Log out" aria-label="Log out"
                        data-confirm-submit="You will need to log in again to get back to your notes."
                        data-confirm-title="Log out?" data-confirm-label="Log out" data-confirm-tone="primary"><?= icon('log-out', 18) ?></button>
            </form>
        </div>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="icon-btn mobile-only" data-sidebar-toggle aria-label="Open menu"><?= icon('menu') ?></button>
        <form class="top-search" method="get" action="<?= e(url('php/dashboard.php')) ?>" role="search">
            <?= icon('search', 17) ?>
            <input id="global-search" type="search" name="q" maxlength="100" placeholder="Search notes, tags, and more…"
                   value="<?= e($opt['q'] ?? '') ?>" autocomplete="off">
            <input type="hidden" name="view" value="all">
            <kbd id="search-kbd">Ctrl K</kbd>
        </form>
        <div class="top-actions">
            <?= theme_toggle() ?>
            <a class="btn btn-primary desktop-only" href="<?= e(url('php/note.php')) ?>"><?= icon('plus') ?> Create note</a>
        </div>
    </header>
<?php
}

function app_end(array $scripts = []): void
{
    ?>
</div>

<dialog id="category-dialog" class="dialog">
    <form id="category-form" method="dialog">
        <h3>New category</h3>
        <label class="field">
            <span>Name</span>
            <input type="text" name="name" maxlength="30" required placeholder="e.g. Travel">
        </label>
        <div class="field">
            <span>Color</span>
            <div class="swatches">
                <?php foreach (CATEGORY_COLORS as $i => $color): ?>
                    <label class="swatch" style="--cat:<?= e($color) ?>">
                        <input type="radio" name="color" value="<?= e($color) ?>"<?= $i === 0 ? ' checked' : '' ?>>
                        <i></i>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="alert alert-error" id="category-error" role="alert" hidden><?= icon('alert', 18) ?><span></span></div>
        <div class="dialog-actions">
            <button type="button" class="btn btn-ghost" data-close-dialog>Cancel</button>
            <button type="submit" class="btn btn-primary">Add category</button>
        </div>
    </form>
</dialog>
<?php
    page_end($scripts);
}

function public_nav(): void
{
    $user = current_user();
    ?>
<header class="pub-nav">
    <div class="pub-nav-inner">
        <?= brand('index.html') ?>
        <nav class="pub-links">
            <a href="<?= e(url('index.html#features')) ?>">Features</a>
            <a href="<?= e(url('index.html#how')) ?>">How it works</a>
            <a href="<?= e(url('index.html#security')) ?>">Security</a>
        </nav>
        <div class="pub-actions">
            <?= theme_toggle() ?>
            <?php if ($user): ?>
                <a class="btn btn-primary" href="<?= e(url('php/dashboard.php')) ?>">Open dashboard</a>
            <?php else: ?>
                <a class="btn btn-ghost" href="<?= e(url('php/login.php')) ?>">Log in</a>
                <a class="btn btn-primary" href="<?= e(url('php/register.php')) ?>">Sign up</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<?php
}

function auth_start(string $title, string $heading, string $sub): void
{
    page_head($title, ['body' => 'auth-page']);
    public_nav();
    ?>
<main class="auth-wrap">
    <div class="auth-card">
        <h1><?= e($heading) ?></h1>
        <p class="auth-sub"><?= e($sub) ?></p>
<?php
}

function auth_end(): void
{
    ?>
    </div>
</main>
<?php
    page_end();
}

function render_note_card(array $n, string $view): void
{
    $id       = (int) $n['id'];
    $inTrash  = $n['deleted_at'] !== null;
    $archived = (int) $n['is_archived'] === 1;
    $color    = $n['cat_color'] ?? '#527fad';
    $title    = trim((string) $n['title']) !== '' ? $n['title'] : 'Untitled note';
    $tags     = array_filter(explode(',', (string) $n['tags']));
    ?>
<article class="note-card" style="--cat:<?= e($color) ?>">
    <?php if (!$inTrash): ?>
        <a class="card-link" href="<?= e(url('php/note.php?id=' . $id)) ?>" aria-label="Open <?= e($title) ?>"></a>
    <?php endif; ?>
    <div class="note-top">
        <span class="category-tag"><i></i><?= e($n['cat_name'] ?? 'No category') ?></span>
        <div class="note-actions">
            <?php if (!$inTrash): ?>
                <button class="icon-btn ghost pin<?= $n['is_pinned'] ? ' active' : '' ?>" data-action="toggle_pin" data-id="<?= $id ?>"
                        title="Pin note" aria-label="Pin note"><?= icon('pin', 16) ?></button>
                <button class="icon-btn ghost star<?= $n['is_favorite'] ? ' active' : '' ?>" data-action="toggle_favorite" data-id="<?= $id ?>"
                        data-inplace title="Add to favorites" aria-label="Favorite"><?= icon('star', 16) ?></button>
            <?php endif; ?>
            <div class="menu-wrap">
                <button class="icon-btn ghost" data-menu-toggle aria-label="More actions"><?= icon('more', 16) ?></button>
                <div class="menu" hidden>
                    <?php if ($inTrash): ?>
                        <button data-action="restore" data-id="<?= $id ?>"><?= icon('restore', 16) ?> Restore</button>
                        <button class="danger" data-action="delete" data-id="<?= $id ?>"
                                data-confirm="This note will be permanently deleted. This cannot be undone."
                                data-confirm-label="Delete forever"><?= icon('trash', 16) ?> Delete forever</button>
                    <?php else: ?>
                        <a href="<?= e(url('php/note.php?id=' . $id)) ?>"><?= icon('edit', 16) ?> Edit</a>
                        <button data-action="<?= $archived ? 'unarchive' : 'archive' ?>" data-id="<?= $id ?>">
                            <?= icon('archive', 16) ?> <?= $archived ? 'Unarchive' : 'Archive' ?></button>
                        <button class="danger" data-action="trash" data-id="<?= $id ?>"><?= icon('trash', 16) ?> Move to trash</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="note-copy">
        <h3><?= e($title) ?></h3>
        <p><?= e(note_preview((string) $n['content'])) ?></p>
    </div>
    <footer class="note-footer">
        <span><?= icon('clock', 14) ?> <?= e(time_label((string) $n['updated_at'])) ?></span>
        <?php if ($tags): ?>
            <span class="tag-list"><?php foreach (array_slice($tags, 0, 2) as $t): ?>#<?= e($t) ?> <?php endforeach; ?></span>
        <?php endif; ?>
    </footer>
</article>
<?php
}