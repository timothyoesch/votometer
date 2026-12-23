<?php

namespace App\Agreements;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * One agreement as stored in the repository: a small front matter
 * (`version`, `title`, `draft`) and a Markdown body. The Kommissions-
 * Vereinbarung also has statements and practical cases.
 */
final class AgreementDocument
{
    /** @var array<string, self> */
    private static array $loaded = [];

    /**
     * @param  list<string>  $statements
     * @param  list<array{question: string, options: list<string>, correct: int, explanation: string}>  $cases
     */
    private function __construct(
        public readonly Agreement $agreement,
        public readonly int $version,
        public readonly string $title,
        public readonly ?string $draft,
        public readonly string $html,
        public readonly array $statements,
        public readonly array $cases,
    ) {}

    public static function load(Agreement $agreement): self
    {
        return self::$loaded[$agreement->value] ??= self::read($agreement);
    }

    /** For tests that write their own texts. */
    public static function forget(): void
    {
        self::$loaded = [];
    }

    public static function directory(): string
    {
        return (string) config('votometer.agreements_path', resource_path('agreements'));
    }

    private static function read(Agreement $agreement): self
    {
        $path = self::directory()."/{$agreement->value}.md";
        $source = @file_get_contents($path);

        if ($source === false || preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $source, $parts) !== 1) {
            throw new RuntimeException("Agreement {$agreement->value} is missing or has no front matter.");
        }

        $meta = [];
        foreach (preg_split('/\R/', $parts[1]) ?: [] as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $m) === 1) {
                $meta[$m[1]] = trim($m[2]);
            }
        }

        $version = (int) ($meta['version'] ?? 0);
        if ($version < 1 || ! isset($meta['title'])) {
            throw new RuntimeException("Agreement {$agreement->value} needs a version and a title.");
        }

        $quiz = ['statements' => [], 'cases' => []];
        $quizPath = self::directory()."/{$agreement->value}.quiz.php";
        if (is_file($quizPath)) {
            $quiz = require $quizPath;
        }

        return new self(
            $agreement,
            $version,
            $meta['title'],
            ($meta['draft'] ?? '') !== '' ? $meta['draft'] : null,
            Str::markdown($parts[2], ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            array_values($quiz['statements']),
            array_values($quiz['cases']),
        );
    }

    /**
     * The cases without the answers, for the page.
     *
     * @return list<array{question: string, options: list<string>}>
     */
    public function questions(): array
    {
        return array_map(fn (array $case) => ['question' => $case['question'], 'options' => $case['options']], $this->cases);
    }
}
