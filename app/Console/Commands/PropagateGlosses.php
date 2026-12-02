<?php

namespace App\Console\Commands;

use App\Models\HebrewWord;
use App\Services\GlossProvenance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('scripture:gloss-propagate
    {--min=3 : Distinct passages with the same reviewed gloss required before a form is reused}
    {--dry-run : Report what would change without writing}')]
#[Description('Reuse a written form\'s dominant reviewed gloss, filling empty and machine-guessed occurrences')]
class PropagateGlosses extends Command
{
    /** Share of reviewed passages the leading gloss needs before the form is reused. */
    private const DOMINANCE = 0.85;

    public function handle(): int
    {
        $min = max(1, (int) $this->option('min'));

        // Reviewed evidence: contextual, editorial, or hand-entered glosses,
        // counted by distinct passage so one verse cannot outvote the rest.
        $evidence = [];
        $candidates = [];
        HebrewWord::query()
            ->select(['id', 'passage_id', 'hebrew', 'english_gloss', 'enrichment'])
            ->orderBy('id')
            ->chunkById(5000, function ($words) use (&$evidence, &$candidates): void {
                foreach ($words as $word) {
                    $form = GlossProvenance::formKey($word->hebrew);
                    if (GlossProvenance::isReplaceable($word)) {
                        $candidates[$form][] = $word->id;

                        continue;
                    }
                    if (filled($word->english_gloss)) {
                        $evidence[$form][$word->english_gloss][$word->passage_id] = true;
                    }
                }
            });

        $plan = [];
        $stale = [];
        foreach ($candidates as $form => $ids) {
            $glosses = array_map('count', $evidence[$form] ?? []);
            if ($glosses === []) {
                continue;
            }
            arsort($glosses);
            $top = (string) array_key_first($glosses);
            $support = $glosses[$top];
            // A few contextual variants (e.g. "is-God" among many "God") should not block
            // reuse of the dominant gloss; a genuinely split form should.
            if ($support >= $min && $support / array_sum($glosses) >= self::DOMINANCE) {
                $plan[$top][] = $ids;
            } elseif (count($glosses) > 1) {
                // Reviewed occurrences disagree with no dominant gloss: withdraw earlier reuse.
                $stale = [...$stale, ...$ids];
            }
        }

        // Read everything first, then write in short update-only transactions:
        // SQLite cannot upgrade a read transaction to a write while another
        // process (such as enrichment) is writing, and fails instead of waiting.
        $writes = [];
        $forms = 0;
        foreach ($plan as $gloss => $idGroups) {
            foreach ($idGroups as $ids) {
                $forms++;
                foreach (HebrewWord::query()->with('passage')->whereIn('id', $ids)->get() as $word) {
                    if ($word->english_gloss !== (string) $gloss || data_get($word->enrichment, 'gloss.source') !== GlossProvenance::PROPAGATED) {
                        $writes[] = fn () => GlossProvenance::apply($word, (string) $gloss, GlossProvenance::PROPAGATED);
                    }
                }
            }
        }
        $applied = count($writes);

        foreach (array_chunk($stale, 1000) as $ids) {
            foreach (HebrewWord::query()->whereIn('id', $ids)->get() as $word) {
                if (data_get($word->enrichment, 'gloss.source') === GlossProvenance::PROPAGATED) {
                    $writes[] = fn () => GlossProvenance::revert($word);
                }
            }
        }
        $reverted = count($writes) - $applied;

        if (! $this->option('dry-run')) {
            foreach (array_chunk($writes, 500) as $batch) {
                DB::transaction(function () use ($batch): void {
                    foreach ($batch as $write) {
                        $write();
                    }
                });
            }
        }

        $this->info(($this->option('dry-run') ? 'Would propagate' : 'Propagated')." {$applied} glosses across {$forms} written forms; withdrew {$reverted} that reviewed glosses no longer support.");

        return self::SUCCESS;
    }
}
