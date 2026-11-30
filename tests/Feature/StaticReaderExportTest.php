<?php

use App\Models\BiblicalReference;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\HebrewWord;
use App\Models\Lemma;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->exportPath = storage_path('framework/testing/static-reader-'.bin2hex(random_bytes(4)));
});

afterEach(function () {
    File::deleteDirectory($this->exportPath);
});

function staticExportFixture(): array
{
    $book = Book::create(['slug' => '1nefi', 'name' => '1 Nephi', 'hebrew_name' => 'נְפִי א', 'position' => 1]);
    $published = $book->chapters()->create([
        'number' => 1, 'source_url' => 'https://brithamashiach.org/books/1nefi/chapters/1', 'published_at' => now(),
    ]);
    $book->chapters()->create(['number' => 2, 'source_url' => 'https://brithamashiach.org/books/1nefi/chapters/2']);
    $passage = $published->passages()->create([
        'reference' => '1 Nephi 1:1', 'position' => 1, 'hebrew_text' => 'אָנֹכִי נְפִי נְפִי', 'english_text' => 'I, Nephi',
    ]);
    $lemma = Lemma::create([
        'hebrew' => 'נְפִי', 'normalized' => 'נפי', 'transliteration' => 'nefi', 'definition' => 'Nephi',
        'strongs_number' => 'H9999', 'source_reference' => 'https://example.test/lexicon',
    ]);
    BiblicalReference::create([
        'lemma_id' => $lemma->id, 'source' => 'Brit HaMashiach morphology', 'raw_reference' => 'Gen.1',
        'book' => 'Genesis', 'source_position' => 1, 'source_url' => 'https://example.test/morphology',
    ]);
    $confirmed = ['lemma' => ['status' => 'confirmed', 'source' => 'brithamashiach-morphology']];
    $words = $passage->hebrewWords()->createMany([
        ['position' => 1, 'hebrew' => 'אָנֹכִי', 'normalized' => 'אנכי', 'english_gloss' => 'I'],
        ['position' => 2, 'hebrew' => 'נְפִי', 'normalized' => 'נפי', 'lemma_id' => $lemma->id, 'english_gloss' => 'Nephi',
            'morphology' => ['description' => 'Proper name'], 'enrichment' => $confirmed],
        ['position' => 3, 'hebrew' => 'נְפִי', 'normalized' => 'נפי', 'lemma_id' => $lemma->id, 'english_gloss' => 'Nephi',
            'morphology' => ['description' => 'Proper name'], 'enrichment' => $confirmed],
    ]);

    return [$published, $words, $lemma];
}

function exported(string $root, string $path): array
{
    return json_decode(File::get("{$root}/{$path}"), true, flags: JSON_THROW_ON_ERROR);
}

test('the static export mirrors the live reader for published chapters only', function () {
    [$chapter] = staticExportFixture();

    $this->artisan('reader:export-static', ['--path' => $this->exportPath])->assertSuccessful();

    $manifest = exported($this->exportPath, 'manifest.json');
    expect($manifest['books'])->toHaveCount(1)
        ->and($manifest['books'][0]['chapters'])->toHaveCount(1)
        ->and($manifest['books'][0]['chapters'][0]['number'])->toBe(1)
        ->and($manifest['version'])->toBeString()
        ->and(File::exists("{$this->exportPath}/chapters/1nefi/2.json"))->toBeFalse();

    $staticChapter = exported($this->exportPath, 'chapters/1nefi/1.json');
    $this->get('/library/1nefi/1')->assertInertia(fn (Assert $page) => $page
        ->where('chapter', $staticChapter));
});

test('the static export contains the data the word study panel needs', function () {
    [, $words, $lemma] = staticExportFixture();
    [$unresolved, $nephi] = $words;

    $this->artisan('reader:export-static', ['--path' => $this->exportPath])->assertSuccessful();

    $shard = exported($this->exportPath, 'words/'.intdiv($nephi->id, 1000).'.json');
    $details = $shard['words'][$nephi->id];
    expect($details['match_type'])->toBe('confirmed_lemma')
        ->and($details['lemma_id'])->toBe($lemma->id)
        ->and($details['source_morphology'])->toBeTrue()
        ->and($shard['morphology'][$details['morphology']])->toBe(['description' => 'Proper name'])
        ->and($shard['words'][$unresolved->id]['match_type'])->toBe('unresolved_form');

    $groups = exported($this->exportPath, 'groups/'.intdiv($details['group'], 100).'.json');
    expect($groups[$details['group']])->toBe([[$words[1]->id, $nephi->passage_id], [$words[2]->id, $nephi->passage_id]]);

    $lemmaFile = exported($this->exportPath, "lemmas/{$lemma->id}.json");
    expect($lemmaFile['lemma']['definition'])->toBe('Nephi')
        ->and($lemmaFile['biblical_references']['rows'])->toBe([['Gen.1', 'Genesis', 1, 0, 0]])
        ->and($lemmaFile['biblical_references']['urls'])->toBe(['https://example.test/morphology']);

    $live = $this->getJson("/word-study/{$nephi->id}")->assertOk();
    expect($live->json('occurrence_count'))->toBe(count($groups[$details['group']]))
        ->and($live->json('lemma'))->toBe($lemmaFile['lemma']);

    $passages = exported($this->exportPath, 'passages/'.intdiv($nephi->passage_id, 50).'.json');
    expect($passages[$nephi->passage_id]['reference'])->toBe('1 Nephi 1:1');
});

test('the static concordance index groups words like the live concordance', function () {
    [, , $lemma] = staticExportFixture();

    $this->artisan('reader:export-static', ['--path' => $this->exportPath])->assertSuccessful();

    $index = exported($this->exportPath, 'concordance.json');
    $entries = collect($index['entries']);
    expect($entries)->toHaveCount(2)
        ->and($entries->firstWhere('lemma_id', $lemma->id)['occurrence_count'])->toBe(2)
        ->and($index['lemmas'][$lemma->id]['strongs_number'])->toBe('H9999');

    $this->get(route('concordance.index', ['q' => 'נפי']))->assertInertia(fn (Assert $page) => $page
        ->has('results', 1)
        ->where('results.0.occurrence_count', 2));
});

test('re-exporting replaces stale files', function () {
    [$chapter] = staticExportFixture();
    $this->artisan('reader:export-static', ['--path' => $this->exportPath])->assertSuccessful();

    Chapter::query()->where('number', 2)->update(['published_at' => now()]);
    $chapter->update(['published_at' => null]);
    $this->artisan('reader:export-static', ['--path' => $this->exportPath])->assertSuccessful();

    expect(File::exists("{$this->exportPath}/chapters/1nefi/1.json"))->toBeFalse()
        ->and(File::exists("{$this->exportPath}/chapters/1nefi/2.json"))->toBeTrue();
});

test('the static export refuses to replace an unrelated directory', function () {
    staticExportFixture();
    File::ensureDirectoryExists($this->exportPath);
    File::put("{$this->exportPath}/keep.txt", 'important');

    expect(fn () => $this->artisan('reader:export-static', ['--path' => $this->exportPath]))
        ->toThrow(RuntimeException::class);
    expect(File::get("{$this->exportPath}/keep.txt"))->toBe('important');
});

test('an English concordance search does not match every Hebrew word', function () {
    staticExportFixture();
    HebrewWord::query()->where('normalized', 'אנכי')->update(['english_gloss' => 'myself']);

    $this->get(route('concordance.index', ['q' => 'myself']))->assertInertia(fn (Assert $page) => $page
        ->has('results', 1)
        ->where('results.0.hebrew', 'אָנֹכִי'));
});
