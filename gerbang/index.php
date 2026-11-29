<?php
require_once __DIR__ . '/../includes/layout.php';

if (empty($_SESSION['user'])) {
    header('Location: ' . base_url('akses/masuk.php'));
    exit;
}

$folder = role_folder($_SESSION['user']['role']);
$tujuan = $folder === 'pengelola' ? 'pengelola/dasbor.php' : $folder . '/beranda.php';

header('Location: ' . base_url($tujuan));
exit;