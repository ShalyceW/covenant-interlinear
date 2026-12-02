<?php

use App\Models\BiblicalReference;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Models\Lemma;
use App\Models\User;
use App\Services\ReaderPresenter;
use Inertia\Testing\AssertableInertia as Assert;

function scriptureChapter(bool $published = true): Chapter
{
    $book = Book::create(['slug' => '1nefi', 'name' => '1 Nephi', 'hebrew_name' => 'נְפִי א', 'position' => 1]);
    $chapter = $book->chapters()->create([
        'number' => 1,
        'source_url' => 'https://brithamashiach.org/books/1nefi/chapters/1',
        'imported_at' => now(),
        'published_at' => $published ? now() : null,
    ]);
    $passage = $chapter->passages()->create([
        'reference' => '1 Nephi 1:1',
        'position' => 1,
        'hebrew_text' => 'אָנֹכִי נְפִי',
        'english_text' => 'I, Nephi',
    ]);
    $lemma = Lemma::create(['hebrew' => 'נְפִי', 'normalized' => 'נפי', 'transliteration' => 'nefi', 'definition' => 'Nephi']);
    $passage->hebrewWords()->createMany([
        ['position' => 1, 'hebrew' => 'אָנֹכִי', 'normalized' => 'אנכי'],
        ['position' => 2, 'hebrew' => 'נְפִי', 'normalized' => 'נפי', 'lemma_id' => $lemma->id, 'english_gloss' => 'Nephi'],
    ]);

    return $chapter;
}

test('the public reader returns the selected published chapter in source order', function () {
    scriptureChapter();

    $this->get('/library/1nefi/1')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Scripture/Show')
        ->where('chapter.passages.0.english_text', 'I, Nephi')
        ->where('chapter.passages.0.words.0.hebrew', 'אָנֹכִי')
        ->where('chapter.passages.0.words.1.english_gloss', 'Nephi'));
});

test('editorial proposal metadata stays out of reader word rows', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $word->update(['enrichment' => [
        'lemma' => ['status' => 'proposed', 'candidates' => [[
            'strongs_number' => 'H5030', 'headword' => 'נָבִיא', 'definition' => 'prophet',
        ]]],
        'gloss' => ['status' => 'proposed'],
    ]]);

    $this->get('/library/1nefi/1')->assertInertia(fn (Assert $page) => $page
        ->missing('chapter.passages.0.words.1.review'));

    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
    $this->actingAs($admin)->get('/library/1nefi/1')->assertInertia(fn (Assert $page) => $page
        ->missing('chapter.passages.0.words.1.review'));
});

test('only administrators can approve proposed glosses from the reader', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'אנכי')->firstOrFail();
    $ordinary = User::factory()->create(['email_verified_at' => now()]);
    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);

    $this->actingAs($ordinary)->patch(route('words.review', $word), [
        'field' => 'gloss', 'value' => 'I',
    ])->assertForbidden();

    $this->actingAs($admin)->patch(route('words.review', $word), [
        'field' => 'gloss', 'value' => 'I',
    ])->assertRedirect();

    expect($word->fresh()->english_gloss)->toBe('I')
        ->and($word->fresh()->enrichment['gloss']['status'])->toBe('confirmed')
        ->and($word->fresh()->enrichment['gloss']['source'])->toBe('editorial');
});

test('confirming a flagged gloss clears its review flag', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'אנכי')->firstOrFail();
    $word->update(['enrichment' => ['gloss' => ['status' => 'proposed', 'source' => 'claude-contextual', 'check' => 'Spelling differs from the gloss.']]]);
    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);

    $this->actingAs($admin)->patch(route('words.review', $word), [
        'field' => 'gloss', 'value' => 'I',
    ])->assertRedirect();

    expect($word->fresh()->enrichment['gloss'])->not->toHaveKey('check')
        ->and($word->fresh()->enrichment['gloss']['source'])->toBe('editorial');
});

test('word study exposes gloss dropdown options only to administrators', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $word->update([
        'english_gloss' => null,
        'enrichment' => [
            'lemma' => ['status' => 'proposed', 'candidates' => [[
                'strongs_number' => 'H5030', 'headword' => 'נָבִיא', 'definition' => 'prophet, spokesman',
            ]]],
            'gloss' => ['status' => 'unresolved'],
        ],
    ]);

    $this->getJson(route('word-study.show', $word))
        ->assertOk()
        ->assertJsonPath('review', null);

    $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
    $this->actingAs($admin)->getJson(route('word-study.show', $word))
        ->assertOk()
        ->assertJsonPath('review.gloss_status', 'unresolved')
        ->assertJsonPath('review.gloss_options.0', 'prophet');
});

test('unpublished chapters are excluded from the reader and concordance', function () {
    scriptureChapter(false);

    $this->get('/library/1nefi/1')->assertNotFound();
    $this->get(route('concordance.index', ['q' => 'נפי']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Concordance/Index')->has('results', 0));
});

test('concordance search and word study count published occurrences', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();

    $this->get(route('concordance.index', ['q' => 'נפי']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('results', 1)
        ->where('results.0.occurrence_count', 1));

    $this->getJson("/word-study/{$word->id}")->assertOk()
        ->assertJsonPath('occurrence_count', 1)
        ->assertJsonPath('lemma.definition', 'Nephi');
});

test('word study counts every occurrence before paginating the displayed contexts', function () {
    $chapter = scriptureChapter();
    $passage = $chapter->passages()->firstOrFail();
    $lemma = Lemma::query()->firstOrFail();
    $selected = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $selected->update(['enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => 'editorial']]]);
    foreach (range(3, 302) as $position) {
        $passage->hebrewWords()->create([
            'position' => $position,
            'hebrew' => 'נְפִי',
            'normalized' => 'נפי',
            'lemma_id' => $lemma->id,
            'enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => 'editorial']],
        ]);
    }

    $this->getJson("/word-study/{$selected->id}")
        ->assertOk()
        ->assertJsonPath('occurrence_count', 301)
        ->assertJsonPath('pagination.last_page', 7)
        ->assertJsonCount(50, 'occurrences');
});

test('tentative lemma links remain exact-form concordance groups', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $word->update(['enrichment' => ['lemma' => ['status' => 'proposed', 'source' => 'generated']]]);

    $this->get(route('concordance.index', ['q' => 'נפי']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('results.0.match_type', 'exact_written_form'));
});

test('print view uses the same passage and gloss data', function () {
    scriptureChapter();

    $this->get('/library/1nefi/1/print')->assertOk()
        ->assertSee('I, Nephi')
        ->assertSee('Nephi');
});

test('reader words carry their classic Strong\'s number', function () {
    $presenter = app(ReaderPresenter::class);
    $number = fn (?string $strongs) => $presenter->strongsNumber(new Lemma(['strongs_number' => $strongs]));

    expect($number('H5892b'))->toBe('H5892')
        ->and($number('H0591'))->toBe('H591')
        ->and($number('H3925G'))->toBe('H3925')
        ->and($number('G2424'))->toBe('G2424')
        ->and($number('H9005'))->toBeNull()
        ->and($number(null))->toBeNull()
        ->and($presenter->strongsNumber(null))->toBeNull();

    $chapter = scriptureChapter();
    $chapter->passages->first()->hebrewWords()->where('position', 2)->first()->lemma->update(['strongs_number' => 'H1004b']);

    $this->get('/library/1nefi/1')->assertInertia(fn (Assert $page) => $page
        ->where('chapter.passages.0.words.0.strongs', null)
        ->where('chapter.passages.0.words.1.strongs', 'H1004'));
});

test('line-break slashes print as breaks and stay out of the concordance and word study', function () {
    $chapter = scriptureChapter();
    $passage = $chapter->passages->first();
    $passage->hebrewWords()->createMany([
        ['position' => 3, 'hebrew' => '/', 'normalized' => '/', 'english_gloss' => '/'],
        ['position' => 4, 'hebrew' => 'בָּא', 'normalized' => 'בא', 'english_gloss' => 'came'],
        ['position' => 5, 'hebrew' => '/', 'normalized' => '/', 'english_gloss' => '/'],
    ]);

    $print = $this->get('/library/1nefi/1/print')->assertOk();
    expect(substr_count($print->getContent(), '<span class="line-break"></span>'))->toBe(1)
        ->and($print->getContent())->not->toContain('<span class="heb">/</span>');

    $this->get(route('concordance.index', ['q' => '/']))->assertInertia(fn (Assert $page) => $page->has('results', 0));

    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $this->getJson("/word-study/{$word->id}")->assertOk()
        ->assertJsonCount(3, 'occurrences.0.words');
});

test('print view can show Strong\'s numbers', function () {
    $chapter = scriptureChapter();
    $chapter->passages->first()->hebrewWords()->where('position', 2)->first()->lemma->update(['strongs_number' => 'H1004b']);

    $this->get('/library/1nefi/1/print')->assertOk()
        ->assertSee('<span class="strongs">H1004</span>', false)
        ->assertDontSee('<body class="show-strongs">', false)
        ->assertSee('Show Strong’s numbers');
    $this->get('/library/1nefi/1/print?strongs=1')
        ->assertSee('<body class="show-strongs">', false);
});

test('word study keeps Covenant and Biblical occurrence counts separate', function () {
    scriptureChapter();
    $word = HebrewWord::query()->where('normalized', 'נפי')->firstOrFail();
    $word->update(['enrichment' => ['lemma' => ['status' => 'confirmed', 'source' => 'editorial']]]);
    BiblicalReference::create([
        'lemma_id' => $word->lemma_id,
        'source' => 'Brit HaMashiach morphology',
        'raw_reference' => '1Sam.9',
        'normalized_reference' => '1Sam.9',
        'book' => '1 Samuel',
        'source_position' => 1,
        'source_url' => 'https://brithamashiach.org/api/volume/morphology/test',
    ]);
    BiblicalReference::create([
        'lemma_id' => $word->lemma_id,
        'source' => 'Brit HaMashiach morphology',
        'raw_reference' => '1Sam.9',
        'normalized_reference' => '1Sam.9',
        'book' => '1 Samuel',
        'source_position' => 2,
    ]);

    $this->getJson("/word-study/{$word->id}")->assertOk()
        ->assertJsonPath('occurrence_count', 1)
        ->assertJsonPath('biblical_reference_count', 2)
        ->assertJsonPath('biblical_unique_location_count', 1)
        ->assertJsonPath('biblical_references.0.raw_reference', '1Sam.9')
        ->assertJsonPath('biblical_references.0.chapter', null)
        ->assertJsonPath('occurrences.0.book_slug', '1nefi');
});

test('the home page lists published books and chapters', function () {
    scriptureChapter();
    Book::create(['slug' => 'draft', 'name' => 'Draft', 'position' => 2])->chapters()->create([
        'number' => 1, 'source_url' => 'https://brithamashiach.org/books/draft/chapters/1', 'imported_at' => now(),
    ]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Home')
        ->has('books', 1)
        ->where('books.0.slug', '1nefi')
        ->where('books.0.hebrew_name', 'נְפִי א')
        ->where('books.0.chapters', [1]));
});

test('reader link opens the first published chapter', function () {
    scriptureChapter();

    $this->get('/read')->assertRedirect('/library/1nefi/1');
});
