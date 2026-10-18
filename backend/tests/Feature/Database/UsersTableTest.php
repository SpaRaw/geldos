<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(User::class)]
final class UsersTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_are_identified_by_username_instead_of_name(): void
    {
        self::assertTrue(Schema::hasColumn('users', 'username'));
        self::assertFalse(Schema::hasColumn('users', 'name'));
    }

    public function test_username_is_unique(): void
    {
        User::factory()->createOne(['username' => 'max']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->createOne(['username' => 'max']);
    }
}
