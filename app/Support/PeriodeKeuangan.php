<?php

namespace App\Support;

/**
 * Batas periode data Keuangan yang dimuat Laporan Keuangan.
 * Dipakai bersama oleh Laporan Keuangan (K3) dan validasi tanggal K2/K4,
 * agar transaksi yang bisa disimpan selalu dapat terlihat di laporan.
 */
class PeriodeKeuangan
{
    /** Tanggal paling awal (Y-m-d): satu tahun sebelum hari ini. */
    public static function tanggalPalingAwal(): string
    {
        return today()->subYear()->toDateString();
    }

    public static function tanggalPalingAwalTampil(): string
    {
        return today()->subYear()->format('d/m/Y');
    }
}
