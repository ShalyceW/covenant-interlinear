<?php

namespace App\Console\Commands;

use App\Models\HebrewWord;
use App\Models\Lemma;
use App\Services\LemmaReview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('scripture:lemma-import
    {file : Tab-separated lines: word_id, then a Strong\'s number, "-" to unlink, or "name"/"term", headword, English}
    {--dry-run : Report what would change without writing}')]
#[Description('Link words to dictionary entries chosen by reviewing them in context')]
class ImportLemmaLinks extends Command
{
    public function handle(LemmaReview $review): int
    {
        $path = (string) $this->argument('file');
        if (! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        /** @var array<int, list<string>> $links */
        $links = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $number => $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }
            $parts = array_map('trim', explode("\t", $line));
            $valid = ctype_digit($parts[0])
                && (($parts[1] ?? '') === '-'
                    || preg_match('/^[HG]\d+[a-z]?$/', $parts[1] ?? '') === 1
                    || (in_array($parts[1] ?? '', ['name', 'term'], true) && filled($parts[2] ?? null) && filled($parts[3] ?? null)));
            if (! $valid) {
                $this->warn('Skipping malformed line '.($number + 1).": {$line}");

                continue;
            }
            $links[(int) $parts[0]] = array_slice($parts, 1);
        }

        $strongs = collect($links)->map(fn (array $link): string => $link[0])
            ->filter(fn (string $target): bool => preg_match('/^[HG]\d/', $target) === 1)->unique()->values();
        $lemmas = Lemma::query()->whereIn('strongs_number', $strongs)->get()->keyBy('strongs_number');
        $unknown = $strongs->diff($lemmas->keys());
        if ($unknown->isNotEmpty()) {
            $this->error('No dictionary entry for: '.$unknown->implode(', ').'. Nothing was written.');

            return self::FAILURE;
        }

        // Loaded before the transaction: see PropagateGlosses on SQLite lock upgrades.
        $words = HebrewWord::query()->with('lemma')->whereIn('id', array_keys($links))->get()->keyBy('id');
        $applied = 0;
        $unchanged = 0;
        $skipped = 0;

        DB::transaction(function () use ($links, $words, $lemmas, $review, &$applied, &$unchanged, &$skipped): void {
            foreach ($links as $id => $link) {
                $word = $words->get($id);
                if ($word === null || LemmaReview::isEditorial($word)) {
                    $skipped++;

                    continue;
                }

                $lemma = match (true) {
                    $link[0] === '-' => null,
                    $link[0] === 'name' => $this->option('dry-run') ? null : $review->nameLemma($link[1], $link[2]),
                    $link[0] === 'term' => $this->option('dry-run') ? null : $review->termLemma($link[1], $link[2]),
                    default => $lemmas->get($link[0]),
                };
                if (LemmaReview::isReviewed($word) && $word->lemma_id === $lemma?->id && ! in_array($link[0], ['name', 'term'], true)
                    && data_get($word->morphology, 'status') === 'confirmed') {
                    $unchanged++;

                    continue;
                }

                if (! $this->option('dry-run')) {
                    $review->link($word, $lemma);
                }
                $applied++;
            }
        });

        $this->info(($this->option('dry-run') ? 'Would link' : 'Linked')
            ." {$applied} words; {$unchanged} already linked that way; skipped {$skipped} (unknown or editorial).");

        return self::SUCCESS;
    }
}
