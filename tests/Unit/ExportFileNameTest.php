<?php

namespace Tests\Unit;

use App\Support\ExportFileName;
use PHPUnit\Framework\TestCase;

class ExportFileNameTest extends TestCase
{
    public function test_default_joins_name_code_and_period(): void
    {
        $this->assertSame('Budi_Santoso_7600000098_2026-12', ExportFileName::make('Budi  Santoso', '7600000098', '2026-12'));
    }

    public function test_user_name_is_cleaned_and_extension_removed(): void
    {
        $this->assertSame('a-b-c', ExportFileName::resolve('a/b\\c.PDF', 'x'));
        $this->assertSame('Laporan Des 2026', ExportFileName::resolve('  Laporan Des 2026.xlsx ', 'x'));
    }

    public function test_empty_or_invalid_name_falls_back_to_default(): void
    {
        foreach ([null, '', '   ', '...', ['a']] as $bad) {
            $this->assertSame('x', ExportFileName::resolve($bad, 'x'));
        }
    }
}
