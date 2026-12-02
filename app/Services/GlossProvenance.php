<?php

namespace App\Services;

use App\Models\HebrewWord;

/**
 * Which word glosses a contextual glossing pass may write.
 *
 * Manual, editorial, and contextual (in-context reviewed) glosses are never
 * replaced. Rule-generated glosses from enrichment and glosses propagated
 * from other occurrences of the same form are replaceable, so a later
 * in-context pass can correct them.
 */
class GlossProvenance
{
    public const CONTEXTUAL = 'claude-contextual';

    public const PROPAGATED = 'claude-propagated';

    /** Sources that enrichment re-runs and glossing passes must keep. */
    public const PROTECTED_SOURCES = ['manual', 'editorial', self::CONTEXTUAL];

    public static function isReplaceable(HebrewWord $word): bool
    {
        if (blank($word->english_gloss)) {
            return true;
        }

        // Rule-generated glosses (including enrichment's config rules, which
        // mark their output "confirmed") are replaceable; only human-reviewed
        // sources are kept. A gloss with no recorded source was hand-entered.
        $source = data_get($word->enrichment, 'gloss.source');

        return $source !== null && ! in_array($source, self::PROTECTED_SOURCES, true);
    }

    /** Write a proposed gloss, keeping what it replaced so it can be reverted. */
    public static function apply(HebrewWord $word, string $gloss, string $source): void
    {
        $enrichment = $word->enrichment ?? [];
        $previous = $enrichment['gloss']['previous'] ?? null;
        if (filled($word->english_gloss) && $word->english_gloss !== $gloss) {
            $previous = array_filter([
                'english_gloss' => $word->english_gloss,
                'status' => data_get($enrichment, 'gloss.status'),
                'source' => data_get($enrichment, 'gloss.source'),
            ], fn ($value) => $value !== null);
        }
        $enrichment['gloss'] = array_filter([
            'status' => 'proposed',
            'source' => $source,
            'context_reference' => $word->passage->reference,
            'at' => now()->toIso8601String(),
            'previous' => $previous,
        ], fn ($value) => $value !== null);
        $word->update(['english_gloss' => $gloss, 'enrichment' => $enrichment]);
    }

    /** Undo a propagated gloss: restore what it replaced, or leave it empty. */
    public static function revert(HebrewWord $word): void
    {
        $enrichment = $word->enrichment ?? [];
        $previous = data_get($enrichment, 'gloss.previous');
        if (is_array($previous) && filled($previous['english_gloss'] ?? null)) {
            $gloss = (string) $previous['english_gloss'];
            unset($previous['english_gloss']);
            $enrichment['gloss'] = $previous;
        } else {
            $gloss = null;
            $enrichment['gloss'] = ['status' => 'unresolved', 'source' => 'propagation-reverted'];
        }
        $word->update(['english_gloss' => $gloss, 'enrichment' => $enrichment]);
    }

    /** Comparison key for a written form: drops sof pasuq and edge punctuation. */
    public static function formKey(string $hebrew): string
    {
        return preg_replace('/^[\s.,;:!?\x{05C0}\x{05C3}]+|[\s.,;:!?\x{05C0}\x{05C3}]+$/u', '', $hebrew) ?? $hebrew;
    }
}
