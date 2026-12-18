<?php

namespace App\Repositories;

/** Repositori yang bisa menyiapkan data detail sekaligus (mis. beberapa GET API paralel) sebelum dibaca. */
interface PreparesDetail
{
    /** Ringkas: cukup data untuk popup peta; lengkap: data halaman detail. */
    public function prepareDetail(string $mode, string $id, bool $summary): void;
}
