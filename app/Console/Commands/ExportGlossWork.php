<?php

namespace App\Console\Commands;

use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Services\GlossProvenance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scripture:gloss-export
    {book : Imported book slug, such as 2nefi}
    {chapter : Chapter number, or a range such as 27-30}
    {--suggest : Append ~gloss with the form\'s most common reviewed gloss from any book}')]
#[Description('Print chapters compactly for contextual glossing: kept glosses as hebrew=gloss, replaceable ones as <id>hebrew=gloss, missing ones as [id]hebrew')]
class ExportGlossWork extends Command
{
    public function handle(): int
    {
        [$from, $to] = array_pad(array_map('intval', explode('-', (string) $this->argument('chapter'), 2)), 2, null);
        $to ??= $from;

        $chapters = Chapter::query()
            ->whereHas('book', fn ($query) => $query->where('slug', (string) $this->argument('book')))
            ->whereBetween('number', [$from, $to])
            ->orderBy('number')
            ->with('passages.hebrewWords')
            ->get();

        if ($chapters->isEmpty()) {
            $this->error('The requested chapter has not been imported.');

            return self::FAILURE;
        }

        $suggestions = $this->option('suggest') ? $this->reviewedGlosses() : [];

        $missing = 0;
        foreach ($chapters as $chapter) {
            $this->line("## chapter {$chapter->number}");
            foreach ($chapter->passages as $passage) {
                $words = $passage->hebrewWords->map(function ($word) use (&$missing, $suggestions): string {
                    $hint = $suggestions[GlossProvenance::formKey($word->hebrew)] ?? null;

                    if (blank($word->english_gloss)) {
                        $missing++;

                        return "[{$word->id}]{$word->hebrew}".($hint !== null ? "~{$hint}" : '');
                    }

                    // <id> marks a machine or propagated gloss open to correction.
                    if (! GlossProvenance::isReplaceable($word)) {
                        return "{$word->hebrew}={$word->english_gloss}";
                    }

                    $differs = $hint !== null && $hint !== $word->english_gloss;

                    return "<{$word->id}>{$word->hebrew}={$word->english_gloss}".($differs ? "~{$hint}" : '');
                })->implode(' ');

                $this->line("# {$passage->reference} | {$passage->english_text}");
                $this->line($words);
            }
        }
        $this->line("-- {$missing} words need glosses");

        return self::SUCCESS;
    }

    /**
     * The most common reviewed gloss for each written form, counted by passage.
     *
     * @return array<string, string>
     */
    private function reviewedGlosses(): array
    {
        $counts = [];
        HebrewWord::query()
            ->select(['id', 'passage_id', 'hebrew', 'english_gloss', 'enrichment'])
            ->whereNotNull('english_gloss')
            ->orderBy('id')
            ->chunkById(5000, function ($words) use (&$counts): void {
                foreach ($words as $word) {
                    if (filled($word->english_gloss) && ! GlossProvenance::isReplaceable($word)) {
                        $counts[GlossProvenance::formKey($word->hebrew)][$word->english_gloss][$word->passage_id] = true;
                    }
                }
            });

        $top = [];
        foreach ($counts as $form => $glosses) {
            $glosses = array_map('count', $glosses);
            arsort($glosses);
            $top[$form] = (string) array_key_first($glosses);
        }

        return $top;
    }
}
