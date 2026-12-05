<?php
require_once __DIR__ . '/inc.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_ok($_POST['csrf'] ?? null)) {
    header('Location: login.php');
    exit;
}

unset($_SESSION['admin_id']);
session_regenerate_id(true);
header('Location: login.php');
exit;
