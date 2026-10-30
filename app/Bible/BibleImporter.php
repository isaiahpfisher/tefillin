<?php

namespace App\Bible;

use App\Enums\TextSource;
use App\Models\Translation;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads a public-domain translation into the `verses` table from a JSON
 * (or gzipped JSON) file in the format described in database/data/README.md.
 */
class BibleImporter
{
    private const CHUNK = 1000;

    /**
     * Replace the translation's verses with the file's contents.
     *
     * @return int The number of verses imported.
     */
    public function import(string $code, string $name, string $path): int
    {
        if (strtoupper($code) === 'ESV') {
            throw new RuntimeException('ESV text must never be stored (spec §4.3).');
        }

        $books = $this->read($path);

        return DB::transaction(function () use ($code, $name, $books) {
            $translation = Translation::updateOrCreate(
                ['code' => strtoupper($code)],
                ['name' => $name, 'source' => TextSource::Local],
            );

            $translation->verses()->delete();

            $rows = [];
            $count = 0;

            foreach ($books as $index => $book) {
                foreach ($book['chapters'] as $chapterIndex => $verses) {
                    foreach ($verses as $verseIndex => $text) {
                        $rows[] = [
                            'translation_id' => $translation->id,
                            'book' => $index + 1,
                            'chapter' => $chapterIndex + 1,
                            'verse' => $verseIndex + 1,
                            'text' => trim($text),
                        ];

                        if (count($rows) === self::CHUNK) {
                            DB::table('verses')->insert($rows);
                            $count += count($rows);
                            $rows = [];
                        }
                    }
                }
            }

            DB::table('verses')->insert($rows);

            return $count + count($rows);
        });
    }

    /**
     * Decode the file and check it against the canon's versification.
     *
     * @return list<array{name: string, chapters: list<list<string>>}>
     */
    private function read(string $path): array
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        if (str_ends_with($path, '.gz')) {
            $contents = gzdecode($contents) ?: throw new RuntimeException("Cannot decompress {$path}.");
        }

        // Strip a UTF-8 byte-order mark, which some datasets include.
        $books = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $contents), true);

        if (! is_array($books) || count($books) !== count(Book::cases())) {
            throw new RuntimeException('Expected a JSON array of all 66 books.');
        }

        $problems = [];

        foreach (Book::cases() as $book) {
            $chapters = $books[$book->value - 1]['chapters'] ?? null;

            if (! is_array($chapters) || count($chapters) !== $book->chapterCount()) {
                $problems[] = "{$book->label()}: expected {$book->chapterCount()} chapters.";

                continue;
            }

            foreach ($chapters as $i => $verses) {
                $expected = $book->verseCount($i + 1);

                if (! is_array($verses) || count($verses) !== $expected) {
                    $problems[] = "{$book->label()} ".($i + 1).": expected {$expected} verses.";
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException("The file doesn't match the expected versification:\n".implode("\n", array_slice($problems, 0, 10)));
        }

        /** @var list<array{name: string, chapters: list<list<string>>}> $books */
        return $books;
    }
}
