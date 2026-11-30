<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['penumpang']);
// Pemesanan dilakukan di beranda (peta) lewat xhr/buat-pesanan.php.
header('Location: ' . base_url('penumpang/beranda.php'));
exit;
