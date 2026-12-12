<?php
require __DIR__ . '/inc/bootstrap.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

$views = ['dashboard', 'all', 'priority', 'favorites', 'recent', 'archived', 'trash'];
$view  = in_array($_GET['view'] ?? '', $views, true) ? $_GET['view'] : 'dashboard';
$q     = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$catId = (int) ($_GET['cat'] ?? 0);
$sort  = in_array($_GET['sort'] ?? '', ['updated', 'created', 'title'], true) ? $_GET['sort'] : 'updated';
if ($q !== '' && $view === 'dashboard') {
    $view = 'all';
}
if ($catId > 0 && $view === 'dashboard') {
    $view = 'all';
}

// purge trash older than 30 days
$pdo->prepare('DELETE FROM notes WHERE user_id = ? AND deleted_at IS NOT NULL AND deleted_at < ?')
    ->execute([$uid, date('Y-m-d H:i:s', strtotime('-30 days'))]);

$active = 'n.deleted_at IS NULL AND n.is_archived = 0';
$where  = ['n.user_id = ?'];
$params = [$uid];
switch ($view) {
    case 'archived':  $where[] = 'n.deleted_at IS NULL AND n.is_archived = 1'; break;
    case 'trash':     $where[] = 'n.deleted_at IS NOT NULL'; break;
    case 'favorites': $where[] = "$active AND n.is_favorite = 1"; break;
    case 'priority':  $where[] = "$active AND (n.is_pinned = 1 OR n.is_favorite = 1)"; break;
    default:          $where[] = $active;
}
if ($catId > 0) {
    $where[]  = 'n.category_id = ?';
    $params[] = $catId;
}
if ($q !== '') {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(n.title LIKE ? OR n.content LIKE ? OR n.tags LIKE ?)';
    array_push($params, $like, $like, $like);
}

$order = match (true) {
    $view === 'trash'  => 'n.deleted_at DESC',
    $view === 'recent' => 'n.updated_at DESC',
    $sort === 'created' => 'n.is_pinned DESC, n.created_at DESC',
    $sort === 'title'   => 'n.is_pinned DESC, n.title ASC',
    default             => 'n.is_pinned DESC, n.updated_at DESC',
};
$limit = match ($view) { 'dashboard' => 6, 'recent' => 12, default => 200 };

$sql = 'SELECT n.id, n.title, SUBSTRING(n.content, 1, 1500) AS content, n.tags, n.is_pinned, n.is_favorite,
               n.is_archived, n.deleted_at, n.updated_at, c.name AS cat_name, c.color AS cat_color
        FROM notes n LEFT JOIN categories c ON c.id = n.category_id
        WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT $limit";
$st = $pdo->prepare($sql);
$st->execute($params);
$notes = $st->fetchAll();

$st = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(is_pinned), 0) AS pinned,
                            COALESCE(SUM(is_pinned = 1 OR is_favorite = 1), 0) AS priority
                     FROM notes n WHERE n.user_id = ? AND $active");
$st->execute([$uid]);
$stats = $st->fetch();

$st = $pdo->prepare('SELECT id, name FROM categories WHERE user_id = ? ORDER BY id');
$st->execute([$uid]);
$categories = $st->fetchAll();

function qs(array $override): string
{
    $params = array_merge(array_intersect_key($_GET, array_flip(['view', 'cat', 'sort', 'q'])), $override);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== 0 && $v !== null);
    return url('php/dashboard.php') . ($params ? '?' . http_build_query($params) : '');
}

$hour     = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = $user['first_name'];

$titles = [
    'dashboard' => 'Recent notes', 'all' => 'All notes', 'priority' => 'Priority notes',
    'favorites' => 'Favorites', 'recent' => 'Recent notes', 'archived' => 'Archived', 'trash' => 'Trash',
];
$sortLabels = ['updated' => 'Last edited', 'created' => 'Newest first', 'title' => 'Title A–Z'];

app_start($titles[$view], $view, $catId, ['q' => $q]);
?>
<div class="content">
<?php if ($view === 'dashboard'): ?>
    <section class="page-heading">
        <div>
            <p class="eyebrow"><?= icon('zap', 14) ?> <?= e(date('l, M j')) ?></p>
            <h1><?= e($greeting) ?>, <?= e($firstName) ?><span>.</span></h1>
            <p class="lead">What would you like to remember today?</p>
        </div>
    </section>

    <section class="overview-grid">
        <div class="focus-card">
            <span class="stat-icon yellow"><?= icon('check-sq', 22) ?></span>
            <div class="focus-text">
                <small>Today's focus</small>
                <strong><?= (int) $stats['priority'] ?> priority note<?= (int) $stats['priority'] === 1 ? '' : 's' ?></strong>
                <p><?= (int) $stats['priority'] > 0 ? "You're making great progress." : 'Pin or star a note to see it here.' ?></p>
            </div>
            <a class="link-arrow" href="<?= e(url('php/dashboard.php?view=priority')) ?>">Review notes <?= icon('arrow-right', 15) ?></a>
        </div>
        <div class="stat-card">
            <span class="stat-icon blue"><?= icon('file', 22) ?></span>
            <div><strong><?= (int) $stats['total'] ?></strong><small>Total notes</small></div>
        </div>
        <div class="stat-card">
            <span class="stat-icon yellow"><?= icon('pin', 22) ?></span>
            <div><strong><?= (int) $stats['pinned'] ?></strong><small>Pinned</small></div>
        </div>
    </section>
<?php else: ?>
    <section class="page-heading">
        <div>
            <h1><?= $q !== '' ? 'Search results' : e($titles[$view]) ?></h1>
            <?php if ($q !== ''): ?>
                <p class="lead">Showing notes matching “<?= e($q) ?>”.</p>
            <?php elseif ($view === 'trash'): ?>
                <p class="lead">Notes in the trash are deleted automatically after 30 days.</p>
            <?php endif; ?>
        </div>
        <?php if ($view === 'trash' && $notes): ?>
            <button class="btn btn-danger-outline" data-action="empty_trash"
                    data-confirm="Every note in the trash will be permanently deleted. This cannot be undone."
                    data-confirm-label="Empty trash"><?= icon('trash', 16) ?> Empty trash</button>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (in_array($view, ['dashboard', 'all'], true)): ?>
    <div class="content-toolbar">
        <nav class="filter-tabs" aria-label="Filter by category">
            <a class="<?= $catId === 0 ? 'active' : '' ?>" href="<?= e(qs(['cat' => 0])) ?>">All</a>
            <?php foreach ($categories as $c): ?>
                <a class="<?= $catId === (int) $c['id'] ? 'active' : '' ?>"
                   href="<?= e(qs(['cat' => (int) $c['id'], 'view' => 'all'])) ?>"><?= e($c['name']) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="menu-wrap">
            <button class="btn btn-outline" data-menu-toggle><?= icon('sliders', 16) ?> <?= e($sortLabels[$sort]) ?> <?= icon('chevron-down', 14) ?></button>
            <div class="menu menu-right" hidden>
                <?php foreach ($sortLabels as $key => $label): ?>
                    <a href="<?= e(qs(['sort' => $key, 'view' => $view === 'dashboard' ? 'all' : $view])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

    <div class="section-title">
        <div><h2><?= $view === 'dashboard' ? 'Recent notes' : e($titles[$view]) ?></h2>
            <span><?= $view === 'dashboard' ? (int) $stats['total'] : count($notes) ?> note<?= count($notes) === 1 ? '' : 's' ?></span></div>
        <?php if ($view === 'dashboard' && $stats['total'] > count($notes)): ?>
            <a class="link-arrow" href="<?= e(url('php/dashboard.php?view=all')) ?>">View all <?= icon('arrow-right', 15) ?></a>
        <?php endif; ?>
    </div>

<?php if (!$notes): ?>
    <div class="empty-state">
        <span class="empty-illustration"><?= icon($view === 'trash' ? 'trash' : ($q !== '' ? 'search' : 'file'), 30) ?></span>
        <h3><?= $q !== '' ? 'No matching notes' : ($view === 'trash' ? 'Trash is empty' : 'Nothing here yet') ?></h3>
        <p><?= $q !== '' ? 'Try a different keyword or check the spelling.' : ($view === 'trash' ? 'Deleted notes will appear here.' : 'Create your first note to get started.') ?></p>
        <?php if (!in_array($view, ['trash', 'archived'], true) && $q === ''): ?>
            <a class="btn btn-primary" href="<?= e(url('php/note.php')) ?>"><?= icon('plus') ?> Create note</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="notes-grid">
        <?php foreach ($notes as $n) { render_note_card($n, $view); } ?>
        <?php if (in_array($view, ['dashboard', 'all'], true)): ?>
            <a class="add-note-card" href="<?= e(url('php/note.php' . ($catId ? '?cat=' . $catId : ''))) ?>">
                <span><?= icon('plus', 22) ?></span>
                <strong>Create a new note</strong>
                <p>Capture an idea before it slips away.</p>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
<?php app_end();