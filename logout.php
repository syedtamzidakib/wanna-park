<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    csrf_verify();
    AuthService::logout();
    session_start();
    flash('success', 'You have been logged out.');
}
redirect('index.php');
