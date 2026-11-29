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

const SELECT_TRANSAKSI_DOMPET = 'SELECT t.id_transaksi, w.id_driver, t.id_dompet, t.jenis, t.nominal,
    t.saldo_sebelum, t.saldo_sesudah, t.id_pesanan, t.id_admin, a.nama AS nama_admin, t.keterangan, t.dibuat_pada
    FROM transaksi t JOIN dompet w USING (id_dompet) LEFT JOIN pengguna a ON t.id_admin = a.id_pengguna';

function cariTransaksiDompet(int $idTransaksi, ?int $idDriver): ?array
{
    $sql = SELECT_TRANSAKSI_DOMPET . ' WHERE t.id_transaksi = :id';
    $parameter = ['id' => $idTransaksi];
    if ($idDriver !== null) {
        $sql .= ' AND w.id_driver = :driver';
        $parameter['driver'] = $idDriver;
    }
    $perintah = koneksiDatabase()->prepare($sql);
    $perintah->execute($parameter);
    return $perintah->fetch() ?: null;
}

function daftarTransaksiDompet(?int $driver, ?string $jenis, array $periode, int $batas, int $offset): array
{
    $sql = SELECT_TRANSAKSI_DOMPET . ' WHERE 1=1';
    $parameter = $periode;
    if ($driver !== null) {
        $sql .= ' AND w.id_driver = :driver';
        $parameter['driver'] = $driver;
    }
    if ($jenis !== null) {
        $sql .= ' AND t.jenis = :jenis';
        $parameter['jenis'] = $jenis;
    }
    if (isset($periode['mulai'])) {
        $sql .= ' AND t.dibuat_pada >= :mulai';
    }
    if (isset($periode['akhir'])) {
        $sql .= ' AND t.dibuat_pada <= :akhir';
    }
    $perintah = koneksiDatabase()->prepare($sql . " ORDER BY t.dibuat_pada DESC, t.id_transaksi DESC LIMIT {$batas} OFFSET {$offset}");
    $perintah->execute($parameter);
    return $perintah->fetchAll();
}

function catatTopupAdmin(int $idAdmin, int $idDompet, int $nominal, int $sebelum, int $sesudah, ?string $keterangan): int
{
    $db = koneksiDatabase();
    $db->prepare("INSERT INTO transaksi (id_dompet, jenis, nominal, saldo_sebelum, saldo_sesudah,
        id_admin, keterangan) VALUES (:dompet, 'topup', :nominal, :sebelum, :sesudah, :admin, :keterangan)")
        ->execute(['dompet' => $idDompet, 'nominal' => $nominal, 'sebelum' => $sebelum, 'sesudah' => $sesudah,
            'admin' => $idAdmin, 'keterangan' => $keterangan]);
    return (int) $db->lastInsertId();
}
