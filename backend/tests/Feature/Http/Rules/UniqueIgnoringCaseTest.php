<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Rules;

use App\Http\Rules\UniqueIgnoringCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(UniqueIgnoringCase::class)]
final class UniqueIgnoringCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_value_differing_only_in_case_is_taken(): void
    {
        User::factory()->createOne(['username' => 'Max']);

        self::assertTrue($this->validate('max')->fails());
        self::assertTrue($this->validate('MAX')->fails());
    }

    public function test_unused_value_passes(): void
    {
        User::factory()->createOne(['username' => 'Max']);

        self::assertTrue($this->validate('maxi')->passes());
    }

    public function test_non_string_values_are_left_to_the_type_rules(): void
    {
        self::assertTrue($this->validate(['max'])->passes());
    }

    /**
     * @param array<string>|string $value
     */
    private function validate(array|string $value): \Illuminate\Validation\Validator
    {
        return Validator::make(
            ['username' => $value],
            ['username' => [new UniqueIgnoringCase(User::class, 'username')]],
        );
    }
}
