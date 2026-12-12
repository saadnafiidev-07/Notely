<?php
require __DIR__ . '/inc/bootstrap.php';
require_guest();

$errors = [];
$old = ['first' => '', 'last' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $first    = clean_name((string) ($_POST['first_name'] ?? ''));
    $last     = clean_name((string) ($_POST['last_name'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');
    $old = ['first' => $first, 'last' => $last, 'email' => $email];

    if ($err = name_error($first, 'First name')) {
        $errors['first'] = $err;
    }
    if ($err = name_error($last, 'Last name')) {
        $errors['last'] = $err;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($err = password_error($password)) {
        $errors['password'] = $err;
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }

    if (!$errors) {
        $pdo = db();
        $st = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetch()) {
            $errors['email'] = 'An account with this email already exists.';
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO users (first_name, last_name, email, password_hash) VALUES (?, ?, ?, ?)')
                    ->execute([$first, $last, $email, password_hash($password, PASSWORD_DEFAULT)]);
                $uid = (int) $pdo->lastInsertId();

                $ins = $pdo->prepare('INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)');
                foreach (DEFAULT_CATEGORIES as [$catName, $catColor]) {
                    $ins->execute([$uid, $catName, $catColor]);
                }
                $pdo->commit();

                login_user($uid);
                flash('success', 'Welcome to ' . APP_NAME . ', ' . $first . '!');
                redirect('php/dashboard.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Register failed: ' . $ex->getMessage());
                $errors['form'] = $ex->getCode() === '23000'
                    ? 'An account with this email already exists.'
                    : 'Something went wrong. Please try again.';
            }
        }
    }
}

auth_start('Sign up', 'Create your account', 'Start capturing your ideas in a calm, private space.');
?>
        <?php if (!empty($errors['form'])) { echo alert_box('error', $errors['form']); } ?>
        <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <div class="field-row">
                <label class="field">
                    <span>First name</span>
                    <input type="text" name="first_name" value="<?= e($old['first']) ?>" maxlength="40" required autocomplete="given-name">
                    <?php if (isset($errors['first'])): ?><small class="err"><?= e($errors['first']) ?></small><?php endif; ?>
                </label>
                <label class="field">
                    <span>Last name</span>
                    <input type="text" name="last_name" value="<?= e($old['last']) ?>" maxlength="40" required autocomplete="family-name">
                    <?php if (isset($errors['last'])): ?><small class="err"><?= e($errors['last']) ?></small><?php endif; ?>
                </label>
            </div>
            <label class="field">
                <span>Email</span>
                <input type="email" name="email" value="<?= e($old['email']) ?>" maxlength="190" required autocomplete="email">
                <?php if (isset($errors['email'])): ?><small class="err"><?= e($errors['email']) ?></small><?php endif; ?>
            </label>
            <label class="field">
                <span>Password</span>
                <input type="password" name="password" required autocomplete="new-password">
                <small class="hint">At least 8 characters, with a letter and a number.</small>
                <?php if (isset($errors['password'])): ?><small class="err"><?= e($errors['password']) ?></small><?php endif; ?>
            </label>
            <label class="field">
                <span>Confirm password</span>
                <input type="password" name="confirm" required autocomplete="new-password">
                <?php if (isset($errors['confirm'])): ?><small class="err"><?= e($errors['confirm']) ?></small><?php endif; ?>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Create account</button>
        </form>
        <p class="auth-alt">Already have an account? <a href="<?= e(url('php/login.php')) ?>">Log in</a></p>
<?php auth_end();