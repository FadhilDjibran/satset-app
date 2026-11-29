<?php
require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_login(['passenger', 'penumpang']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['order'] = [
        'pickup' => trim($_POST['pickup'] ?? ''),
        'dest'   => trim($_POST['dest'] ?? ''),
        'price'  => max(5000, (int)($_POST['price'] ?? 40000)),
        'type'   => $_POST['type'] ?? 'Motor',
    ];
    unset($_SESSION['accepted']);
    header('Location: ' . base_url('penumpang/tawaran.php'));
    exit;
}

// Jika dibuka langsung lewat GET, arahkan ke beranda (peta pemesanan)
header('Location: ' . base_url('penumpang/beranda.php'));
exit;