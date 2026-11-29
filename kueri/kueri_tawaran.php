<?php
/**
 * Perintah SQL (PDO): Tawaran dan ronde.
 * Modul : Tawar-menawar
 * Peran : -
 * FR    : -
 */

require_once __DIR__ . '/../rangka/koneksi.php';

function tutupTawaranMenunggu(int $idPesanan, bool $kedaluwarsa): void
{
    koneksiDatabase()->prepare("UPDATE tawaran SET status = :status
        WHERE id_pesanan = :id AND status = 'menunggu'")
        ->execute(['id' => $idPesanan, 'status' => $kedaluwarsa ? 'kedaluwarsa' : 'ditolak']);
}

