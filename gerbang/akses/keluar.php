<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
$_SESSION = [];
session_destroy();
header('Location: ' . base_url('akses/masuk.php'));
exit;