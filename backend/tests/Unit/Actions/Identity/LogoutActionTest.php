<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Identity;

use App\Actions\Identity\LogoutAction;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogoutAction::class)]
final class LogoutActionTest extends TestCase
{
    public function test_it_logs_out_then_invalidates_the_session_and_rotates_the_csrf_token(): void
    {
        $calls = [];

        $guard = $this->createMock(StatefulGuard::class);
        $guard->expects(self::once())->method('logout')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'logout';
        });

        $session = $this->createMock(Session::class);
        $session->expects(self::once())->method('invalidate')->willReturnCallback(static function () use (&$calls): bool {
            $calls[] = 'invalidate';

            return true;
        });
        $session->expects(self::once())->method('regenerateToken')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'regenerateToken';
        });

        new LogoutAction($guard, $session)->handle();

        self::assertSame(['logout', 'invalidate', 'regenerateToken'], $calls);
    }
}
