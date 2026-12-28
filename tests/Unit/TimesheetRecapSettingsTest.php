<?php

namespace Tests\Unit;

use App\Services\TimesheetRecapSettings;
use PHPUnit\Framework\TestCase;

class TimesheetRecapSettingsTest extends TestCase
{
    private function s(array $o = []): array
    {
        return $o + ['currency_symbol' => 'Rp', 'multiplier' => 1000, 'decimals' => 0];
    }

    public function test_matrix_numbers_are_multiplied_and_formatted_with_symbol(): void
    {
        $this->assertSame('Rp 15.000', TimesheetRecapSettings::money(15.0, $this->s()));
        $this->assertSame('Rp 1.150.000', TimesheetRecapSettings::money(1150.0, $this->s()));
    }

    public function test_decimals_symbol_and_multiplier_follow_the_settings(): void
    {
        $this->assertSame('USD 15,50', TimesheetRecapSettings::money(15.5, $this->s(['currency_symbol' => 'USD', 'multiplier' => 1, 'decimals' => 2])));
        $this->assertSame('15', TimesheetRecapSettings::money(15.0, $this->s(['currency_symbol' => '', 'multiplier' => 1])));
    }

    public function test_missing_amount_is_blank_not_zero(): void
    {
        $this->assertSame('', TimesheetRecapSettings::money(null, $this->s()));
        $this->assertSame('Rp 0', TimesheetRecapSettings::money(0.0, $this->s()));
    }
}
