<?php
require_once __DIR__ . '/../includes/layout.php';

$p = penggunaDariSesi();
if ($p === null) {
    header('Location: ' . base_url('akses/masuk.php'));
    exit;
}

$folder = role_folder($p['peran']);
$tujuan = $folder === 'pengelola' ? 'pengelola/dasbor.php' : $folder . '/beranda.php';

header('Location: ' . base_url($tujuan));
exit;
