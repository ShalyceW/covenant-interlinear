<?php

namespace App\Console\Commands;

use App\Models\HebrewWord;
use App\Services\GlossProvenance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('scripture:gloss-import
    {file : Tab-separated lines of word_id and gloss}
    {--source=claude-contextual : Provenance recorded on each gloss}
    {--revise : Also replace earlier contextual glosses (never editorial or manual ones)}
    {--accept=* : book:chapter reviewed in full; its remaining machine glosses become reviewed glosses}
    {--dry-run : Report what would change without writing}')]
#[Description('Fill empty or machine-guessed word glosses with proposed contextual glosses, never replacing confirmed or editorial ones')]
class ImportGlosses extends Command
{
    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $glosses = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $number => $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }
            $parts = explode("\t", $line, 2);
            $gloss = trim($parts[1] ?? '');
            if (! ctype_digit(trim($parts[0])) || $gloss === '') {
                $this->warn('Skipping malformed line '.($number + 1).": {$line}");

                continue;
            }
            $glosses[(int) $parts[0]] = $gloss;
        }

        $applied = 0;
        $skipped = 0;
        $source = (string) $this->option('source');
        $words = HebrewWord::query()->with('passage')->whereIn('id', array_keys($glosses))->get()->keyBy('id');

        DB::transaction(function () use ($glosses, $words, $source, &$applied, &$skipped): void {
            foreach ($glosses as $id => $gloss) {
                $word = $words->get($id);
                $revisable = $this->option('revise')
                    && $word !== null
                    && data_get($word->enrichment, 'gloss.source') === GlossProvenance::CONTEXTUAL;
                if ($word === null || (! $revisable && ! GlossProvenance::isReplaceable($word))) {
                    $skipped++;

                    continue;
                }

                if (! $this->option('dry-run')) {
                    GlossProvenance::apply($word, $gloss, $source);
                }
                $applied++;
            }

        });

        foreach ((array) $this->option('accept') as $chapter) {
            $accepted = $this->accept((string) $chapter, $glosses);
            $this->line("Accepted {$accepted} reviewed glosses in {$chapter}.");
        }

        $this->info(($this->option('dry-run') ? 'Would apply' : 'Applied')." {$applied} glosses; skipped {$skipped} (unknown, confirmed, or editorial).");

        return self::SUCCESS;
    }

    /** @param array<int, string> $written */
    private function accept(string $chapter, array $written): int
    {
        [$slug, $number] = array_pad(explode(':', $chapter, 2), 2, null);
        $words = HebrewWord::query()
            ->with('passage')
            ->whereHas('passage.chapter', fn ($query) => $query
                ->where('number', (int) $number)
                ->whereHas('book', fn ($book) => $book->where('slug', $slug)))
            ->get();

        $pending = $words->filter(fn (HebrewWord $word): bool => ! isset($written[$word->id])
            && filled($word->english_gloss)
            && GlossProvenance::isReplaceable($word));

        // Loaded before writing: see PropagateGlosses on SQLite lock upgrades.
        if (! $this->option('dry-run')) {
            DB::transaction(function () use ($pending): void {
                foreach ($pending as $word) {
                    GlossProvenance::apply($word, (string) $word->english_gloss, GlossProvenance::CONTEXTUAL);
                }
            });
        }

        return $pending->count();
    }
}
