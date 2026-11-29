<?php
/**
 * Perintah SQL (PDO): Saldo dan riwayat transaksi.
 * Modul : Dompet
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

function tambahDompetDriver(int $idDriver, int $saldo): int
{
    $db = koneksiDatabase();
    $db->prepare('INSERT INTO dompet (id_driver, saldo) VALUES (:id, :saldo)')
        ->execute(['id' => $idDriver, 'saldo' => $saldo]);
    return (int) $db->lastInsertId();
}

function kunciDompetDriver(int $idDriver): ?array
{
    $perintah = koneksiDatabase()->prepare('SELECT id_dompet, saldo FROM dompet WHERE id_driver = :id FOR UPDATE');
    $perintah->execute(['id' => $idDriver]);
    return $perintah->fetch() ?: null;
}

function simpanSaldoDompet(int $idDompet, int $saldo): void
{
    koneksiDatabase()->prepare('UPDATE dompet SET saldo = :saldo WHERE id_dompet = :id')
        ->execute(['id' => $idDompet, 'saldo' => $saldo]);
}

