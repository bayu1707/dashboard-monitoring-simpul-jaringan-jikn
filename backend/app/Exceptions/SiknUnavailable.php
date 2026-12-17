<?php

namespace App\Exceptions;

use RuntimeException;

final class SiknUnavailable extends RuntimeException
{
    public function __construct(string $message = 'Mode data SIKN belum tersedia. Isi SIKN_API_KEY di backend/.env untuk memakai API SIKN, atau aktifkan salinan database lokal. Mode pilot tetap dapat digunakan.')
    {
        parent::__construct($message);
    }
}
