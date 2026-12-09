<?php
/**
 * CSRF protection. Every state-changing form includes csrf_field() and every POST
 * handler calls csrf_verify(). AJAX requests send the token in the X-CSRF-Token header.
 */
declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $sent)) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 419);
        }
        flash('error', 'Your session expired or the form was submitted twice. Please try again.');
        redirect_back('index.php');
    }
}
