<?php

namespace App\Exceptions;

/** Request atau keputusan Back Date ditolak oleh aturan; pesannya aman ditampilkan ke pengguna. */
class BackdateNotAllowedException extends \InvalidArgumentException
{
    public function __construct(
        string $message,
        public readonly string $reason = 'invalid',
        public readonly ?int $periodId = null,
    ) {
        parent::__construct($message);
    }
}
