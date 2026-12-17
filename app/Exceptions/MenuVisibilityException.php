<?php

namespace App\Exceptions;

use RuntimeException;

/** Perubahan visibilitas menu ditolak (slug tidak dikenal, menu dilindungi, alasan kosong, dst). */
class MenuVisibilityException extends RuntimeException
{
}
