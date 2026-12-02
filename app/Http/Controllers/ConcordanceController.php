<?php

namespace App\Http\Controllers;

use App\Models\HebrewWord;
use App\Services\HebrewTokenizer;
use App\Services\ReaderPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConcordanceController extends Controller
{
    public function __invoke(Request $request, HebrewTokenizer $tokenizer, ReaderPresenter $reader): Response
    {
        $search = trim((string) $request->string('q'));
        $normalized = $tokenizer->normalize($search);
        $words = collect();

        if ($search !== '') {
            $words = HebrewWord::query()
                ->notLineBreak()
                ->with('lemma')
                ->whereHas('passage.chapter', fn ($query) => $query->whereNotNull('published_at'))
                ->where(function ($query) use ($search, $normalized): void {
                    // A non-Hebrew search normalizes to an empty string, which
                    // would otherwise match every word through LIKE '%%'.
                    $query->where('hebrew', 'like', "%{$search}%")
                        ->when($normalized !== '', fn ($query) => $query->orWhere('normalized', 'like', "%{$normalized}%"))
                        ->orWhere('transliteration', 'like', "%{$search}%")
                        ->orWhere('english_gloss', 'like', "%{$search}%")
                        ->orWhereHas('lemma', fn ($lemma) => $lemma
                            ->where('hebrew', 'like', "%{$search}%")
                            ->when($normalized !== '', fn ($lemma) => $lemma->orWhere('normalized', 'like', "%{$normalized}%"))
                            ->orWhere('transliteration', 'like', "%{$search}%")
                            ->orWhere('definition', 'like', "%{$search}%")
                            ->orWhere('strongs_number', 'like', "%{$search}%"));
                })
                ->limit(1000)
                ->get();
        }

        $results = $words->groupBy(fn ($word) => $reader->groupKey($word))
            ->map(function ($group) use ($reader): array {
                $word = $group->first();
                $hasLemma = $word->hasConfirmedLemma() && $word->lemma !== null;
                $countQuery = HebrewWord::query()
                    ->whereHas('passage.chapter', fn ($query) => $query->whereNotNull('published_at'));
                $hasLemma
                    ? $countQuery->where('lemma_id', $word->lemma_id)->where('enrichment->lemma->status', 'confirmed')
                    : $countQuery->where('normalized', $word->normalized);

                return [
                    'word_id' => $word->id,
                    'hebrew' => $hasLemma ? $word->lemma->hebrew : $word->hebrew,
                    'normalized' => $hasLemma ? $word->lemma->normalized : $word->normalized,
                    'transliteration' => $hasLemma ? ($word->lemma->transliteration ?: $word->transliteration) : $word->transliteration,
                    'definition' => $hasLemma ? $word->lemma->definition : $word->english_gloss,
                    'strongs_number' => $hasLemma ? $word->lemma->strongs_number : null,
                    'occurrence_count' => $countQuery->count(),
                    'match_type' => $reader->matchType($word),
                ];
            })->values()->take(100);

        return Inertia::render('Concordance/Index', [
            'query' => $search,
            'results' => $results,
        ]);
    }
}
