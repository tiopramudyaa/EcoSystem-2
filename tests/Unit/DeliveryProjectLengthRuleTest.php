<?php

namespace Tests\Unit;

use App\Models\DeliveryProject;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Project Name paling banyak 42 karakter dan Description 1000, dengan data lama yang lebih panjang tetap boleh bila tidak diubah. */
class DeliveryProjectLengthRuleTest extends TestCase
{
    private function ok(string $field, string $value, ?string $current = null): bool
    {
        return !Validator::make(['v' => $value], ['v' => ['required', 'string', ...DeliveryProject::lengthRule($field, $value, $current)]])->fails();
    }

    public function test_new_name_is_limited_to_42_characters(): void
    {
        $this->assertSame(42, DeliveryProject::MAX_LENGTHS['name']);
        $this->assertTrue($this->ok('name', str_repeat('a', 42)));
        $this->assertFalse($this->ok('name', str_repeat('a', 43)));
    }

    public function test_old_longer_name_may_stay_but_a_changed_one_must_fit(): void
    {
        $old = str_repeat('Project ', 8);
        $this->assertTrue($this->ok('name', $old, $old));
        $this->assertFalse($this->ok('name', $old . 'X', $old));
        $this->assertTrue($this->ok('name', 'Short name', $old));
    }

    public function test_description_is_limited_to_1000_characters(): void
    {
        $this->assertTrue($this->ok('description', str_repeat('a', 1000)));
        $this->assertFalse($this->ok('description', str_repeat('a', 1001)));
    }
}
