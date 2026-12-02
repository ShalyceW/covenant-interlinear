<?php

namespace App\Services;

use Normalizer;

class HebrewTransliterator
{
    /** @var array<string, string> */
    private const CONSONANTS = [
        'א' => '', 'ב' => 'v', 'ג' => 'g', 'ד' => 'd', 'ה' => 'h', 'ו' => 'v',
        'ז' => 'z', 'ח' => 'ch', 'ט' => 't', 'י' => 'y', 'כ' => 'kh', 'ך' => 'kh',
        'ל' => 'l', 'מ' => 'm', 'ם' => 'm', 'נ' => 'n', 'ן' => 'n', 'ס' => 's',
        'ע' => '', 'פ' => 'f', 'ף' => 'f', 'צ' => 'ts', 'ץ' => 'ts', 'ק' => 'q',
        'ר' => 'r', 'ש' => 'sh', 'ת' => 't',
    ];

    /** @var array<string, string> */
    private const VOWELS = [
        "\u{05B1}" => 'e', "\u{05B2}" => 'a', "\u{05B3}" => 'o',
        "\u{05B4}" => 'i', "\u{05B5}" => 'e', "\u{05B6}" => 'e', "\u{05B7}" => 'a',
        "\u{05B8}" => 'a', "\u{05B9}" => 'o', "\u{05BA}" => 'o', "\u{05BB}" => 'u',
        "\u{05C7}" => 'o',
    ];

    public function __construct(private readonly HebrewTokenizer $tokenizer) {}

    /**
     * Transliterate a surface form. When the word's English gloss is known it
     * is used to tell a name from a homograph (לָבָן Laban / white, לְחִי Lehi /
     * cheek): a configured name is only used if its English name is in the gloss.
     */
    public function transliterate(string $hebrew, ?string $gloss = null): string
    {
        return $this->render($hebrew, $gloss)['text'];
    }

    /** Whether a configured name transliteration was used for this word. */
    public function usesOverride(string $hebrew, ?string $gloss = null): bool
    {
        return $this->render($hebrew, $gloss)['override'];
    }

    /** @return array{text: string, override: bool} */
    private function render(string $hebrew, ?string $gloss): array
    {
        $lookup = $this->tokenizer->lookupForm($hebrew);
        $override = false;
        $parts = [];

        // Each maqaf-joined part is rendered on its own, so a name in a
        // compound keeps the hyphens of the words before it (el-benei-Laman).
        foreach (preg_split('/\x{05BE}/u', $lookup) ?: [$lookup] as $part) {
            $name = $this->properName($part, $gloss);
            $override = $override || $name !== null;
            $parts[] = $name ?? $this->transliteratePart($part);
        }

        return ['text' => implode('-', array_values(array_filter($parts))), 'override' => $override];
    }

    private function transliteratePart(string $hebrew): string
    {
        $text = class_exists(Normalizer::class)
            ? (Normalizer::normalize($hebrew, Normalizer::FORM_D) ?: $hebrew)
            : $hebrew;

        preg_match_all('/([\x{05D0}-\x{05EA}])([\p{Mn}]*)/u', $text, $matches, PREG_SET_ORDER);
        $clusters = array_map(fn (array $match): array => ['letter' => $match[1], 'marks' => $match[2]], $matches);
        $output = '';
        $count = count($clusters);

        foreach ($clusters as $index => $cluster) {
            $letter = $cluster['letter'];
            $marks = $cluster['marks'];
            $hasDagesh = str_contains($marks, "\u{05BC}");
            $vowel = $this->vowel($marks, $index, $clusters);
            $consonant = self::CONSONANTS[$letter] ?? '';

            if ($letter === 'ב' && $hasDagesh) {
                $consonant = 'b';
            } elseif (($letter === 'כ' || $letter === 'ך') && $hasDagesh) {
                $consonant = 'k';
            } elseif (($letter === 'פ' || $letter === 'ף') && $hasDagesh) {
                $consonant = 'p';
            } elseif ($letter === 'ש') {
                $consonant = str_contains($marks, "\u{05C2}") && ! str_contains($marks, "\u{05C1}") ? 's' : 'sh';
            }

            if ($letter === 'ו' && $hasDagesh && $vowel === '') {
                $consonant = '';
                $vowel = 'u';
            } elseif ($letter === 'ו' && $vowel === 'o') {
                $consonant = '';
            }

            if ($letter === 'י' && $vowel === '' && $index > 0 && ! $hasDagesh) {
                $previousMarks = $clusters[$index - 1]['marks'];
                if (str_contains($previousMarks, "\u{05B4}")) {
                    $consonant = '';
                } elseif ($index === $count - 1 && preg_match('/[\x{05B5}\x{05B7}\x{05B8}]/u', $previousMarks) === 1) {
                    // Final -ei / -ai: יְמֵי yemei, אֵלַי elai, אֲדֹנָי adonai.
                    $consonant = 'i';
                } elseif ($this->endsInVowel($output)) {
                    $consonant = '';
                }
            }

            if ($index === $count - 1 && $vowel === '' && in_array($letter, ['א', 'ה'], true)) {
                $consonant = $letter === 'ה' && ! $this->endsInVowel($output) ? 'h' : '';
            }

            // Furtive patah is sounded before its final guttural: רוּחַ ruach, גָּבֹהַּ gavoah.
            if ($index === $count - 1 && $vowel === 'a' && $index > 0
                && ($letter === 'ח' || ($letter === 'ה' && $hasDagesh))
                && ($this->explicitVowel($clusters[$index - 1]['marks']) !== '' || $this->endsInVowel($output))) {
                $output .= 'a'.($letter === 'ח' ? 'ch' : 'h');

                continue;
            }

            $output .= $consonant.$vowel;
        }

        return trim($this->addReadablePrefixBreaks($text, $output), '- ');
    }

    /** @param list<array{letter: string, marks: string}> $clusters */
    private function vowel(string $marks, int $index, array $clusters): string
    {
        if (str_contains($marks, "\u{05B0}")) {
            if ($index === 0 || ($index > 0 && $this->explicitVowel($clusters[$index - 1]['marks']) === '')) {
                return 'e';
            }

            // Under a doubled letter the sheva is vocal (הַלְּחִי ha-lechi), except word-finally (אַתְּ).
            if (str_contains($marks, "\u{05BC}") && $index < count($clusters) - 1) {
                return 'e';
            }

            return '';
        }

        return $this->explicitVowel($marks);
    }

    private function explicitVowel(string $marks): string
    {
        foreach (self::VOWELS as $mark => $sound) {
            if (str_contains($marks, $mark)) {
                return $sound;
            }
        }

        return '';
    }

    private function addReadablePrefixBreaks(string $hebrew, string $output): string
    {
        if (preg_match('/^ו[\x{05B0}\x{05B7}\x{05BC}]/u', $hebrew) === 1) {
            $prefix = str_contains(mb_substr($hebrew, 0, 2), "\u{05BC}") ? 'u' : (str_contains($hebrew, "\u{05B7}") ? 'va' : 've');
            if (str_starts_with($output, $prefix) && mb_strlen($output) > mb_strlen($prefix)) {
                $output = $prefix.'-'.mb_substr($output, mb_strlen($prefix));
            }
        }

        if (preg_match('/^ה[\x{05B7}\x{05B8}]/u', $hebrew) === 1 && str_starts_with($output, 'ha') && preg_match('/[aeiou]/', mb_substr($output, 2)) === 1) {
            $output = 'ha-'.mb_substr($output, 2);
        }

        if (preg_match('/^(?:וּ)?בִי/u', $hebrew) === 1) {
            $output = preg_replace('/^(u-)?vi(?=m)/', '$1vi-', $output) ?? $output;
        }

        return $output;
    }

    /**
     * A configured name for one maqaf part: the part is the name itself, or
     * the name after inseparable prefixes (ו ה ב כ ל מ ש). Spellings that only
     * happen to end in a name's letters (חֶלָּמָן, חֲמִשָּׁה, נוּסָם) are not names.
     */
    private function properName(string $part, ?string $gloss): ?string
    {
        $normalized = $this->tokenizer->normalize($part);

        foreach ($this->names() as $key => $name) {
            if (! str_ends_with($normalized, $key)) {
                continue;
            }

            $prefixLength = mb_strlen($normalized) - mb_strlen($key);
            $prefix = mb_substr($normalized, 0, $prefixLength);
            if ($prefix !== '' && preg_match('/^[והבכלמש]{1,3}$/u', $prefix) !== 1) {
                continue;
            }

            if (filled($gloss) && $name['gloss'] !== null && mb_stripos((string) $gloss, $name['gloss']) === false) {
                continue;
            }

            if ($prefixLength === 0) {
                return $name['transliteration'];
            }

            preg_match_all('/[\x{05D0}-\x{05EA}][\p{Mn}]*/u', $part, $clusters);
            $rendered = $this->transliteratePart(implode('', array_slice($clusters[0], 0, $prefixLength)));

            return $rendered === '' ? $name['transliteration'] : $rendered.'-'.$name['transliteration'];
        }

        return null;
    }

    /** @return array<string, array{transliteration: string, gloss: ?string}> */
    private function names(): array
    {
        $lemmas = (array) config('hebrew.local_lemmas', []);
        $names = [];

        foreach ($lemmas as $key => $lemma) {
            if (is_string($lemma['transliteration'] ?? null) && $lemma['transliteration'] !== '') {
                $names[(string) $key] = ['transliteration' => $lemma['transliteration'], 'gloss' => $lemma['gloss'] ?? null];
            }
        }

        // Overrides are a transliteration, or ['transliteration' => ..., 'gloss' => ...]
        // when the English name is needed to tell the name from a homograph.
        foreach ((array) config('hebrew.transliteration_overrides', []) as $key => $override) {
            $transliteration = is_array($override) ? ($override['transliteration'] ?? null) : $override;
            if (! isset($names[(string) $key]) && is_string($transliteration) && $transliteration !== '') {
                $names[(string) $key] = ['transliteration' => $transliteration, 'gloss' => is_array($override) ? ($override['gloss'] ?? null) : null];
            }
        }

        // Longest key first, so a longer name wins over a shorter one it ends with.
        uksort($names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $names;
    }

    private function endsInVowel(string $text): bool
    {
        return preg_match('/[aeiou]$/', $text) === 1;
    }
}
