<?php

namespace App\Support;

/** Penolakan satu entri di Timesheet Review (validasi bisnis), dengan kolom dan kode HTTP yang cocok. */
class TimesheetReviewException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'date', public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
