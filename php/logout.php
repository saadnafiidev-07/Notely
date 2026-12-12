<?php
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    logout_user();
    flash('success', 'You have been logged out.');
}
redirect('index.html');