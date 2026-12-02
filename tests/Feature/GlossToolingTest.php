<?php

use App\Models\Book;
use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Services\GlossProvenance;

/**
 * One chapter with one word per passage, so each word counts as a separate
 * passage for propagation.
 *
 * @param  list<array{0: string, 1: ?string, 2: ?string}>  $words  [hebrew, gloss, gloss source]
 * @return list<HebrewWord>
 */
function glossChapter(array $words, string $slug = 'alma', int $number = 1): array
{
    $book = Book::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'position' => 1]);
    $chapter = Chapter::create(['book_id' => $book->id, 'number' => $number, 'source_url' => "https://example.test/{$slug}/{$number}"]);

    return array_map(function (array $word, int $index) use ($chapter, $slug, $number): HebrewWord {
        [$hebrew, $gloss, $source] = $word;
        $passage = $chapter->passages()->create([
            'reference' => "{$slug} {$number}:".($index + 1),
            'position' => $index + 1,
            'hebrew_text' => $hebrew,
            'english_text' => 'English',
        ]);

        return $passage->hebrewWords()->create([
            'position' => 1,
            'hebrew' => $hebrew,
            'normalized' => $hebrew,
            'english_gloss' => $gloss,
            'enrichment' => $source === null ? null : ['gloss' => ['status' => $source === 'editorial' ? 'confirmed' : 'proposed', 'source' => $source]],
        ]);
    }, $words, array_keys($words));
}

/** @param array<int, string> $lines */
function glossFile(array $lines): string
{
    $path = tempnam(sys_get_temp_dir(), 'glosses');
    file_put_contents($path, implode("\n", array_map(fn (int $id, string $gloss): string => "{$id}\t{$gloss}", array_keys($lines), $lines)));

    return $path;
}

test('import fills empty and machine glosses but keeps reviewed ones', function () {
    [$empty, $rule, $contextual, $editorial, $manual] = glossChapter([
        ['א', null, null],
        ['ב', 'mother', 'dictionary-morphology-context-rule-v2'],
        ['ג', 'and-he-said', GlossProvenance::CONTEXTUAL],
        ['ד', 'in-his-dream', 'editorial'],
        ['ה', 'hand-entered', null],
    ]);

    $this->artisan('scripture:gloss-import', ['file' => glossFile([
        $empty->id => 'and-I',
        $rule->id => 'if-not',
        $contextual->id => 'changed',
        $editorial->id => 'changed',
        $manual->id => 'changed',
    ])])->expectsOutputToContain('Applied 2 glosses; skipped 3')->assertSuccessful();

    expect($empty->fresh()->english_gloss)->toBe('and-I')
        ->and($rule->fresh()->english_gloss)->toBe('if-not')
        ->and(data_get($rule->fresh()->enrichment, 'gloss.source'))->toBe(GlossProvenance::CONTEXTUAL)
        ->and(data_get($rule->fresh()->enrichment, 'gloss.previous.english_gloss'))->toBe('mother')
        ->and($contextual->fresh()->english_gloss)->toBe('and-he-said')
        ->and($editorial->fresh()->english_gloss)->toBe('in-his-dream')
        ->and($manual->fresh()->english_gloss)->toBe('hand-entered');
});

test('revise corrects earlier contextual glosses but never editorial ones', function () {
    [$contextual, $editorial] = glossChapter([
        ['ג', 'they-will-return', GlossProvenance::CONTEXTUAL],
        ['ד', 'in-his-dream', 'editorial'],
    ]);

    $this->artisan('scripture:gloss-import', [
        'file' => glossFile([$contextual->id => 'they-repent', $editorial->id => 'changed']),
        '--revise' => true,
    ])->assertSuccessful();

    expect($contextual->fresh()->english_gloss)->toBe('they-repent')
        ->and($editorial->fresh()->english_gloss)->toBe('in-his-dream');
});

test('dry run reports without writing', function () {
    [$empty] = glossChapter([['א', null, null]]);

    $this->artisan('scripture:gloss-import', ['file' => glossFile([$empty->id => 'and-I']), '--dry-run' => true])
        ->expectsOutputToContain('Would apply 1 glosses')
        ->assertSuccessful();

    expect($empty->fresh()->english_gloss)->toBeNull();
});

test('accept marks the rest of a chapter as reviewed and leaves other chapters alone', function () {
    [$rule, $editorial] = glossChapter([
        ['ב', 'and-he-went', 'dictionary-morphology-context-rule-v2'],
        ['ד', 'in-his-dream', 'editorial'],
    ], 'alma', 1);
    [$elsewhere] = glossChapter([['ב', 'and-he-went', 'dictionary-morphology-context-rule-v2']], 'alma', 2);

    $this->artisan('scripture:gloss-import', ['file' => glossFile([]), '--accept' => ['alma:1']])
        ->expectsOutputToContain('Accepted 1 reviewed glosses in alma:1')
        ->assertSuccessful();

    expect(data_get($rule->fresh()->enrichment, 'gloss.source'))->toBe(GlossProvenance::CONTEXTUAL)
        ->and($rule->fresh()->english_gloss)->toBe('and-he-went')
        ->and(data_get($editorial->fresh()->enrichment, 'gloss.source'))->toBe('editorial')
        ->and(data_get($elsewhere->fresh()->enrichment, 'gloss.source'))->toBe('dictionary-morphology-context-rule-v2');
});

test('propagation needs enough agreeing passages and withdraws reuse when reviews split', function () {
    $words = glossChapter([
        ['רָעָה', 'evil', GlossProvenance::CONTEXTUAL],
        ['רָעָה', 'evil', GlossProvenance::CONTEXTUAL],
        ['רָעָה', 'evil', GlossProvenance::CONTEXTUAL],
        ['רָעָה', null, null],
        ['רָעָה', 'bad', 'dictionary-morphology-context-rule-v2'],
        ['שָׁם', 'there', GlossProvenance::CONTEXTUAL],
        ['שָׁם', null, null],
    ]);

    $this->artisan('scripture:gloss-propagate')->assertSuccessful();

    // Three agreeing passages: reused. Only one passage for שָׁם: left empty.
    expect($words[3]->fresh()->english_gloss)->toBe('evil')
        ->and(data_get($words[3]->fresh()->enrichment, 'gloss.source'))->toBe(GlossProvenance::PROPAGATED)
        ->and($words[4]->fresh()->english_gloss)->toBe('evil')
        ->and(data_get($words[4]->fresh()->enrichment, 'gloss.previous.english_gloss'))->toBe('bad')
        ->and($words[6]->fresh()->english_gloss)->toBeNull();

    // Two new reviewed passages disagree, so no gloss dominates: earlier reuse is withdrawn.
    glossChapter([
        ['רָעָה', 'hardship', GlossProvenance::CONTEXTUAL],
        ['רָעָה', 'hardship', GlossProvenance::CONTEXTUAL],
    ], 'alma', 2);

    $this->artisan('scripture:gloss-propagate')->assertSuccessful();

    expect($words[3]->fresh()->english_gloss)->toBeNull()
        ->and($words[4]->fresh()->english_gloss)->toBe('bad')
        ->and(data_get($words[4]->fresh()->enrichment, 'gloss.source'))->toBe('dictionary-morphology-context-rule-v2');
});

test('export marks kept, replaceable, and missing glosses', function () {
    [$kept, $rule, $empty] = glossChapter([
        ['אֶל', 'to', GlossProvenance::CONTEXTUAL],
        ['אִם', 'mother', 'dictionary-morphology-context-rule-v2'],
        ['לֹא', null, null],
    ]);

    $this->artisan('scripture:gloss-export', ['book' => 'alma', 'chapter' => '1'])
        ->expectsOutputToContain('אֶל=to')
        ->expectsOutputToContain("<{$rule->id}>אִם=mother")
        ->expectsOutputToContain("[{$empty->id}]לֹא")
        ->assertSuccessful();
});
