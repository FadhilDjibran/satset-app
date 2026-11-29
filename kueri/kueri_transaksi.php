<?php
/** SQL tabel transaksi. */
require_once __DIR__ . '/../rangka/koneksi.php';

function catatSaldoAwalDompet(int $idDompet, int $saldo): void
{
    koneksiDatabase()->prepare("INSERT INTO transaksi (id_dompet, jenis, nominal, saldo_sebelum, saldo_sesudah, keterangan)
        VALUES (:id, 'topup', :nominal, 0, :saldo, 'Saldo awal driver (simulasi)')")
        ->execute(['id' => $idDompet, 'nominal' => $saldo, 'saldo' => $saldo]);
}

function adaTransaksiKomisiPesanan(int $idPesanan): bool
{
    $perintah = koneksiDatabase()->prepare('SELECT 1 FROM transaksi WHERE id_pesanan = :id');
    $perintah->execute(['id' => $idPesanan]);
    return $perintah->fetchColumn() !== false;
}

function catatPotonganKomisi(int $idDompet, int $idPesanan, int $nominal, int $saldoSebelum, int $saldoSesudah): void
{
    koneksiDatabase()->prepare("INSERT INTO transaksi (id_dompet, jenis, nominal, saldo_sebelum, saldo_sesudah, id_pesanan)
        VALUES (:dompet, 'komisi', :nominal, :sebelum, :sesudah, :pesanan)")
        ->execute(['dompet' => $idDompet, 'pesanan' => $idPesanan, 'nominal' => $nominal,
            'sebelum' => $saldoSebelum, 'sesudah' => $saldoSesudah]);
}
