<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\AvatarImageResizer;
use App\Actions\Identity\AvatarStorage;
use App\Actions\Identity\ReplaceAvatarAction;
use App\Http\Controllers\Api\V1\Identity\UploadAvatarController;
use App\Http\Requests\Api\V1\Identity\UploadAvatarRequest;
use App\Http\Resources\Api\V1\Identity\AvatarResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GdImages;
use Tests\TestCase;

#[CoversClass(UploadAvatarController::class)]
#[CoversClass(ReplaceAvatarAction::class)]
#[CoversClass(UploadAvatarRequest::class)]
#[CoversClass(AvatarResource::class)]
#[CoversClass(AvatarStorage::class)]
#[CoversClass(AvatarImageResizer::class)]
final class UploadAvatarTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg')])
            ->assertUnauthorized();

        self::assertSame([], Storage::disk('local')->allFiles());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedImageNames(): iterable
    {
        yield 'jpg' => ['me.jpg'];

        yield 'jpeg' => ['me.jpeg'];

        yield 'png' => ['me.png'];

        yield 'webp' => ['me.webp'];
    }

    #[DataProvider('acceptedImageNames')]
    public function test_a_jpg_png_or_webp_is_stored_as_a_256_pixel_webp(string $name): void
    {
        $user = User::factory()->createOne();

        $response = $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image($name, 600, 300)])
            ->assertOk()
            ->assertExactJson(['avatar_url' => $this->expectedUrl($user)]);

        $path = $user->refresh()->avatar_path;
        self::assertIsString($path);
        self::assertMatchesRegularExpression(
            '#^avatars/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp$#',
            $path,
        );
        self::assertSame([$path], Storage::disk('local')->allFiles());

        $stored = Storage::disk('local')->get($path);
        self::assertIsString($stored);
        $info = getimagesizefromstring($stored);
        self::assertIsArray($info);
        self::assertSame([256, 256, 'image/webp'], [$info[0], $info[1], $info['mime']]);

        $url = $response->json('avatar_url');
        self::assertIsString($url);
        self::assertStringNotContainsString(basename($path, '.webp'), $url);
    }

    public function test_the_stored_file_name_does_not_depend_on_the_uploaded_name(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('../../public/evil.php.jpg')])
            ->assertOk();

        $path = $user->refresh()->avatar_path;
        self::assertIsString($path);
        self::assertStringNotContainsString('evil', $path);
        self::assertStringNotContainsString('..', $path);
    }

    public function test_a_replacement_deletes_the_previous_file(): void
    {
        $user = User::factory()->createOne();
        $this->upload($user, 'a.jpg');
        $first = $user->refresh()->avatar_path;
        self::assertIsString($first);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('b.png')])
            ->assertOk();

        $second = $user->refresh()->avatar_path;
        self::assertIsString($second);
        self::assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        self::assertSame([$second], Storage::disk('local')->allFiles());
        self::assertSame($this->expectedUrl($user), $response->json('avatar_url'));
    }

    public function test_a_replacement_changes_the_url_so_browsers_reload_the_image(): void
    {
        $user = User::factory()->createOne();
        $first = $this->upload($user, 'a.jpg')->json('avatar_url');

        $second = $this->upload($user, 'b.jpg')->json('avatar_url');

        self::assertNotSame($first, $second);
    }

    public function test_other_users_files_are_left_alone(): void
    {
        $other = User::factory()->createOne();
        $this->upload($other, 'o.jpg');
        $otherPath = $other->refresh()->avatar_path;
        self::assertIsString($otherPath);

        $this->upload(User::factory()->createOne(), 'u.jpg');

        Storage::disk('local')->assertExists($otherPath);
        self::assertCount(2, Storage::disk('local')->allFiles());
    }

    /**
     * @return iterable<string, array{callable(): UploadedFile}>
     */
    public static function rejectedFakeFiles(): iterable
    {
        yield 'gif' => [static fn(): UploadedFile => UploadedFile::fake()->image('anim.gif')];

        yield 'svg' => [static fn(): UploadedFile => UploadedFile::fake()->createWithContent('logo.svg', self::svg())];

        yield 'pdf' => [static fn(): UploadedFile => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')];

        yield 'empty file' => [static fn(): UploadedFile => UploadedFile::fake()->createWithContent('empty.jpg', '')];

        yield '6 MB jpg' => [static fn(): UploadedFile => UploadedFile::fake()->image('big.jpg', 100, 100)->size(6_144)];

        yield 'wider than 8000 px' => [static fn(): UploadedFile => UploadedFile::fake()->image('wide.png', 8_001, 10)];

        yield 'taller than 8000 px' => [static fn(): UploadedFile => UploadedFile::fake()->image('tall.png', 10, 8_001)];
    }

    /**
     * @param callable(): UploadedFile $file
     */
    #[DataProvider('rejectedFakeFiles')]
    public function test_unsupported_or_oversized_files_are_rejected_and_nothing_is_stored(callable $file): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => $file()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        self::assertNull($user->refresh()->avatar_path);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    /**
     * Files whose name claims an image but whose content says otherwise. They are written to disk, so the
     * server sniffs the real content instead of trusting the client-supplied name.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function spoofedFiles(): iterable
    {
        yield 'gif renamed to jpg' => ['photo.jpg', self::gifBytes()];

        yield 'svg renamed to jpg' => ['photo.jpg', self::svg()];

        yield 'html renamed to jpg' => ['photo.jpg', '<!DOCTYPE html><html><script>alert(1)</script></html>'];

        yield 'php renamed to jpg' => ['photo.jpg', '<?php system($_GET["c"]);'];

        yield 'php renamed to png' => ['photo.png', "<?php echo 'x';"];

        yield 'php with double extension' => ['photo.php.jpg', '<?php system($_GET["c"]);'];

        yield 'text renamed to webp' => ['photo.webp', 'just some text'];
    }

    #[DataProvider('spoofedFiles')]
    public function test_spoofed_files_are_rejected_by_content_sniffing(string $clientName, string $content): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => $this->realUpload($clientName, $content)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        self::assertNull($user->refresh()->avatar_path);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_real_jpeg_above_5_mb_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $jpeg = self::jpegWithSegment(self::jpegBytes(), self::commentPadding(5 * 1_024 * 1_024 + 1_024));

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => $this->realUpload('big.jpg', $jpeg)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        self::assertNull($user->refresh()->avatar_path);
    }

    public function test_code_hidden_in_a_valid_image_does_not_survive_the_re_encode(): void
    {
        $user = User::factory()->createOne();
        $polyglot = self::jpegWithSegment(self::jpegBytes(), self::comment('<?php system($_GET["c"]); ?>'));

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => $this->realUpload('polyglot.jpg', $polyglot)])
            ->assertOk();

        $path = $user->refresh()->avatar_path;
        self::assertIsString($path);
        $stored = Storage::disk('local')->get($path);
        self::assertIsString($stored);
        self::assertStringNotContainsString('<?php', $stored);
        self::assertStringNotContainsString('system(', $stored);
    }

    public function test_a_rejected_upload_keeps_the_current_avatar(): void
    {
        $user = User::factory()->createOne();
        $this->upload($user, 'a.jpg');
        $current = $user->refresh()->avatar_path;
        self::assertIsString($current);

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('anim.gif')])
            ->assertUnprocessable();

        self::assertSame($current, $user->refresh()->avatar_path);
        self::assertSame([$current], Storage::disk('local')->allFiles());
    }

    public function test_the_boundary_sizes_are_accepted(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('max.jpg', 8_000, 10)->size(5_120)])
            ->assertOk();
    }

    public function test_the_avatar_field_is_required(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/profile/avatar', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }

    public function test_the_avatar_must_be_a_file_not_text_or_a_list(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => 'avatars/me.jpg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
        $this->actingAs($user)->postJson('/api/v1/profile/avatar', ['avatar' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }

    public function test_a_corrupt_image_that_passes_the_header_checks_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $png = GdImages::encode(GdImages::blank(64, 64), imagepng(...));

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => $this->realUpload('cut.png', mb_substr($png, 0, 60, '8bit'))])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        self::assertNull($user->refresh()->avatar_path);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploads_are_rate_limited_per_user(): void
    {
        $user = User::factory()->createOne();

        for ($attempt = 0; $attempt < 10; ++$attempt) {
            $this->actingAs($user)
                ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg', 10, 10)])
                ->assertOk();
        }

        $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg', 10, 10)])
            ->assertTooManyRequests();
    }

    private function upload(User $user, string $name): TestResponse
    {
        return $this->actingAs($user)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image($name)])
            ->assertOk();
    }

    private function expectedUrl(User $user): string
    {
        $path = $user->refresh()->avatar_path;
        self::assertIsString($path);

        return '/api/v1/users/' . $user->id . '/avatar?v=' . mb_substr(hash('sha256', $path), 0, 12);
    }

    /**
     * A real file on disk: unlike the fake upload, its MIME type is detected from the content.
     */
    private function realUpload(string $clientName, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar-test-');
        self::assertIsString($path);
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, UPLOAD_ERR_OK, true);
    }

    private static function svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
    }

    private static function gifBytes(): string
    {
        return GdImages::encode(GdImages::blank(32, 32), imagegif(...));
    }

    private static function jpegBytes(): string
    {
        return GdImages::encode(GdImages::blank(32, 32), imagejpeg(...));
    }

    /**
     * Inserts a JPEG segment right after the SOI marker.
     */
    private static function jpegWithSegment(string $jpeg, string $segment): string
    {
        return mb_substr($jpeg, 0, 2, '8bit') . $segment . mb_substr($jpeg, 2, null, '8bit');
    }

    private static function comment(string $text): string
    {
        return "\xFF\xFE" . pack('n', mb_strlen($text, '8bit') + 2) . $text;
    }

    private static function commentPadding(int $bytes): string
    {
        return str_repeat(self::comment(str_repeat('A', 60_000)), intdiv($bytes, 60_000) + 1);
    }
}
