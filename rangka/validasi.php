<?php
/** Validasi bilangan bulat dari JSON dan form teks. */
function validasiBilanganBulat(mixed $nilai, string $kolom, int $min, int $maks): int
{
    if ((!is_int($nilai) && !is_string($nilai)) || ($angka = filter_var($nilai, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => $min, 'max_range' => $maks]])) === false) {
        throw new InvalidArgumentException("{$kolom} harus berupa bilangan bulat antara {$min} dan {$maks}.");
    }
    return $angka;
}

function validasiPaginasi(array $input): array
{
    return [
        validasiBilanganBulat(array_key_exists('batas', $input) ? $input['batas'] : 20, 'batas', 1, 100),
        validasiBilanganBulat(array_key_exists('offset', $input) ? $input['offset'] : 0, 'offset', 0, PHP_INT_MAX),
    ];
}

function validasiPeriodeTanggal(array $input): array
{
    $periode = [];
    foreach (['tanggal_mulai' => 'mulai', 'tanggal_selesai' => 'akhir'] as $kolom => $batas) {
        if (!array_key_exists($kolom, $input)) {
            continue;
        }
        $tanggal = $input[$kolom];
        if (!is_string($tanggal) || !preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $tanggal, $bagian)
            || !checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
            throw new InvalidArgumentException("{$kolom} harus berupa tanggal valid dengan format YYYY-MM-DD.");
        }
        $periode[$batas] = $tanggal . ($batas === 'mulai' ? ' 00:00:00' : ' 23:59:59');
    }
    if (isset($periode['mulai'], $periode['akhir']) && $periode['mulai'] > $periode['akhir']) {
        throw new InvalidArgumentException('Tanggal selesai harus sama dengan atau setelah tanggal mulai.');
    }
    return $periode;
}
