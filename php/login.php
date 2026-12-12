<?php
require __DIR__ . '/inc/bootstrap.php';
require_guest();

const MAX_ATTEMPTS = 5;
const LOCK_MINUTES = 15;

function is_locked(string $email, string $ip): bool
{
    $pdo   = db();
    $since = date('Y-m-d H:i:s', time() - LOCK_MINUTES * 60);

    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND attempted_at > ?');
    $st->execute([$email, $ip, $since]);
    if ((int) $st->fetchColumn() >= MAX_ATTEMPTS) {
        return true;
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?');
    $st->execute([$ip, $since]);
    return (int) $st->fetchColumn() >= MAX_ATTEMPTS * 4;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    // REMOTE_ADDR on purpose, X-Forwarded-For can be faked
    $ip  = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo = db();

    if (is_locked($email, $ip)) {
        $error = 'Too many failed attempts. Please try again in ' . LOCK_MINUTES . ' minutes.';
    } else {
        $st = $pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        $row = $st->fetch();

        // verify even when the email is unknown so timing doesn't leak it
        $hash  = $row['password_hash'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);
        $valid = password_verify($password, $hash) && $row;

        if ($valid) {
            if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
            }
            $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
            login_user((int) $row['id']);
            redirect('php/dashboard.php');
        }

        $pdo->prepare('INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, ?)')
            ->execute([$email, $ip, date('Y-m-d H:i:s')]);
        $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')
            ->execute([date('Y-m-d H:i:s', time() - 86400)]);

        // same message for wrong email and wrong password
        $error = 'Invalid email or password.';
    }
}

auth_start('Log in', 'Welcome back', 'Log in to pick up where you left off.');
?>
        <?php if ($error) { echo alert_box('error', $error); } ?>
        <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <label class="field">
                <span>Email</span>
                <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
            </label>
            <label class="field">
                <span>Password</span>
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="btn btn-primary btn-block">Log in</button>
        </form>
        <p class="auth-alt">New to <?= e(APP_NAME) ?>? <a href="<?= e(url('php/register.php')) ?>">Create an account</a></p>
<?php auth_end();