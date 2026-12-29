<?php
require_once __DIR__ . '/inc/auth.php';

if (!db_is_installed()) {
    redirect('install.php');
}

if (is_logged_in()) {
    redirect(is_admin() ? 'dashboard.php' : 'kiosk.php');
}

redirect('login.php');
