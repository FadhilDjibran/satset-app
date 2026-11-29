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
