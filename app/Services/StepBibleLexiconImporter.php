<?php

namespace App\Services;

use App\Models\Lemma;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StepBibleLexiconImporter
{
    public const SOURCE = 'https://github.com/STEPBible/STEPBible-Data/tree/master/Lexicons';

    public function __construct(private readonly HebrewTokenizer $tokenizer) {}

    /**
     * Import TBESH (Hebrew) or TBESG (Greek). $only limits the import to those
     * base Strong's numbers (G3137, H410), so a lexicon can be added piecemeal.
     *
     * With $repairNameSenses, entries that still show the definition of a
     * person or place sense (imported before primarySense() existed) are
     * switched to the word's ordinary sense, when it has one.
     *
     * @param  list<string>|null  $only
     * @return array{read: int, created: int, updated: int, preserved: int}
     */
    public function import(string $path, ?array $only = null, bool $repairNameSenses = false): array
    {
        $only = $only === null ? null : array_map(fn (string $strongs): string => $this->baseStrongs($strongs), $only);
        if (! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages(['file' => 'The TBESH lexicon file cannot be read.']);
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The TBESH lexicon file cannot be opened.']);
        }

        $headerFound = false;
        $grouped = [];
        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");
            if (! $headerFound) {
                $header = ltrim($line, "\xEF\xBB\xBF");
                $headerFound = str_starts_with($header, "eStrong#\tdStrong\tuStrong\tHebrew\t")
                    || str_starts_with($header, "eStrong\tdStrong\tuStrong\tGreek\t");

                continue;
            }

            $fields = explode("\t", $line);
            if (count($fields) < 8 || preg_match('/^[HG]\d{4}(?:[a-z])?$/i', $fields[0]) !== 1) {
                continue;
            }
            if ($only !== null && ! in_array($this->baseStrongs($fields[0]), $only, true)) {
                continue;
            }

            [$extended, $disambiguated, $unified, $hebrew, $transliteration, $morphology, $gloss, $meaning] = array_pad($fields, 8, '');
            $extended = $this->normalizeExtendedStrongs($extended);
            $grouped[$extended][] = [
                'source_lexical_id' => trim(strtok($disambiguated, ' ') ?: $disambiguated),
                'unified_strongs' => trim($unified),
                'hebrew' => trim($hebrew),
                'transliteration' => trim($transliteration),
                'morphology' => trim($morphology),
                'gloss' => trim($gloss),
                'definition' => $this->plainText($meaning),
            ];
        }
        fclose($handle);

        if (! $headerFound || $grouped === []) {
            throw ValidationException::withMessages(['file' => 'The file does not contain the published TBESH/TBESG field header and records.']);
        }

        $stats = ['read' => count($grouped), 'created' => 0, 'updated' => 0, 'preserved' => 0];
        DB::transaction(function () use ($grouped, $repairNameSenses, &$stats): void {
            foreach ($grouped as $strongs => $entries) {
                $primary = $this->primarySense($entries);
                $lemma = Lemma::query()->firstOrNew(['strongs_number' => $strongs]);
                $created = ! $lemma->exists;
                $dirty = false;

                $first = $entries[0]['definition'] !== '' ? $entries[0]['definition'] : $entries[0]['gloss'];
                // "Untouched" allows for later revisions of the STEPBible text: the opening must match.
                $opening = fn (?string $text): string => mb_substr((string) preg_replace('/\s+/u', ' ', trim((string) $text)), 0, 40);
                if ($repairNameSenses && ! $created && $primary !== $entries[0] && $opening($lemma->definition) === $opening($first)) {
                    // Cleared here so the loop below fills them from the ordinary sense.
                    $lemma->hebrew = $lemma->normalized = $lemma->transliteration = $lemma->definition = '';
                    $lemma->source_lexical_id = $lemma->lexicon_morphology = null;
                }

                $values = [
                    'hebrew' => $primary['hebrew'],
                    // Greek headwords have no Hebrew letters to normalize; they keep their own spelling.
                    'normalized' => str_starts_with($strongs, 'G') ? $primary['hebrew'] : $this->tokenizer->normalize($primary['hebrew']),
                    'transliteration' => str_replace('.', '', $primary['transliteration']),
                    'definition' => $primary['definition'] !== '' ? $primary['definition'] : $primary['gloss'],
                    'base_strongs_number' => $this->baseStrongs($strongs),
                    'source_lexical_id' => $primary['source_lexical_id'],
                    'lexicon_morphology' => $primary['morphology'],
                    'alternate_definitions' => array_map(fn (array $entry): array => array_filter([
                        'source_lexical_id' => $entry['source_lexical_id'],
                        'unified_strongs' => $entry['unified_strongs'],
                        'gloss' => $entry['gloss'],
                        'definition' => $entry['definition'],
                    ]), $entries),
                    'source_reference' => self::SOURCE,
                ];

                foreach ($values as $field => $value) {
                    if ($field === 'alternate_definitions') {
                        if ($lemma->{$field} === null) {
                            $lemma->{$field} = $value;
                            $dirty = true;
                        }

                        continue;
                    }

                    if (blank($lemma->{$field}) || in_array(strtoupper(trim((string) $lemma->{$field})), ['N/A', 'NA'], true)) {
                        $lemma->{$field} = $value;
                        $dirty = true;
                    }
                }

                if ($created || $dirty) {
                    $lemma->save();
                    $created ? $stats['created']++ : $stats['updated']++;
                } else {
                    $stats['preserved']++;
                }
            }
        });

        return $stats;
    }

    /**
     * STEPBible lists a word's senses in an order where a person or place
     * named with the word can come first (H1540: "Heglam" before "to reveal";
     * H5104: "River" before "river"). The entry shows the first ordinary
     * sense (a lowercase gloss) when the first sense reads like a name.
     *
     * @param  list<array<string, string>>  $entries
     * @return array<string, string>
     */
    private function primarySense(array $entries): array
    {
        $first = $entries[0];
        $definition = ltrim($first['definition'] !== '' ? $first['definition'] : $first['gloss'], ': ');
        $looksLikeName = preg_match('/^(A man|A woman|A king|A queen|A Judge|A prophet|A priest|People|This name means|Another name|§|[A-Z][\w-]* = ")/u', $definition) === 1
            || preg_match('/^\p{Lu}/u', $first['gloss']) === 1;
        if (! $looksLikeName) {
            return $first;
        }

        foreach ($entries as $entry) {
            if (preg_match('/^\p{Ll}/u', $entry['gloss']) === 1) {
                return $entry;
            }
        }

        return $first;
    }

    private function normalizeExtendedStrongs(string $value): string
    {
        if (preg_match('/^([HG])0*(\d+)([a-z])?$/i', trim($value), $matches) !== 1) {
            return $value;
        }

        return strtoupper($matches[1]).$matches[2].strtolower($matches[3] ?? '');
    }

    private function baseStrongs(string $value): string
    {
        if (preg_match('/^([HG])0*(\d+)/i', trim($value), $matches) !== 1) {
            return trim($value);
        }

        return strtoupper($matches[1]).$matches[2];
    }

    private function plainText(string $value): string
    {
        $value = preg_replace('/<br\s*\/?>/i', "\n", $value) ?? $value;

        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
