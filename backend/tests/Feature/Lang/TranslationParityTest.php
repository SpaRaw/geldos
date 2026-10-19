<?php

declare(strict_types=1);

namespace Tests\Feature\Lang;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class TranslationParityTest extends TestCase
{
    public function test_german_and_english_define_the_same_files_and_keys(): void
    {
        $english = $this->keysByFile('en');
        $german = $this->keysByFile('de');

        self::assertNotSame([], $english);
        self::assertSame($english, $german);
    }

    /**
     * @return array<string, list<string>>
     */
    private function keysByFile(string $locale): array
    {
        $keysByFile = [];

        $files = glob(lang_path("{$locale}/*.php"));
        self::assertIsArray($files);

        foreach ($files as $file) {
            $messages = require $file;
            self::assertIsArray($messages);
            $keys = array_map(strval(...), array_keys(Arr::dot($messages)));
            sort($keys);
            $keysByFile[basename($file)] = $keys;
        }

        ksort($keysByFile);

        return $keysByFile;
    }
}
