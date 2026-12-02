# Work-in-progress notes

These notes let a later session pick up the current work. Read the whole file before you start.
Last updated: 2026-12-02. Branch: `main`.

The earlier notes cover enrichment, the contextual glossing pass (including the gloss style
guide) and the static reader setup. All of that work is finished. Those notes are in git:
`git show ab6fe41:NOTES.md`.

---

## Current project: link every word to a dictionary entry

### Why

In the word study panel, the Lexicon tab and the Strong's number appear only when a word is
linked to a dictionary entry (`hebrew_words.lemma_id` → `lemmas`). Measured on 2026-12-02:

| Problem                                                                                                                                                                                                                  | Words |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----- |
| Unlinked: the form never occurs in the Hebrew Bible, so brithamashiach.org's morphology lookup (exact written form only) found nothing (`lemma.source = source-not-in-hebrew-bible`)                                     | 7,088 |
| Unlinked: the lookup returned no parse (`brithamashiach-morphology`, empty `candidates`). Mostly names, and prefixed forms such as בַּמָּשִׁיחַ, הַדִּין                                                                           | 7,769 |
| Unlinked: preposition + pronoun (לָהֶם, לָכֶם, בָּם). The source parse has lexical id `l`/`b` and Strong's `N/A`, so the importer dropped it                                                                                   | 1,323 |
| Linked to one of 117 placeholder entries from early 1 Nephi work (`lemmas.source_reference LIKE 'contextual-analysis://%'`). The only definition is the English, with no Strong's (for example אֵל "God" in 1 Nephi 1:14) | 128   |
| Linked to a Book of Mormon name entry with no Strong's (Nephi, Laman, Lehi, Lemuel, Sam). **This is correct**, because the names are not in the Hebrew Bible                                                             | ~950  |

Total unlinked at the start: 16,180 of 120,787 words (about 9,400 distinct forms), including about 2,800 names.
While fixing these, many **confirmed links to the wrong entry** turned up; see Phase 6.

Separately, 23,769 words are linked with status `proposed`. The word study panel shows their
entries, but the concordance groups them by written form ("exact written form") rather than
by entry, because it groups by entry only for `confirmed` links. Phase 6d reviewed all of them, so every
link is now `confirmed` and the concordance groups every word by entry.

### Plan (do the phases in order; tick them off here as you go)

- [x] **Phase 1: preposition + pronoun forms.** Done 2026-12-02 (see the log).
- [x] **Phase 2: replace the 117 placeholder entries.** Done 2026-12-02 (see the log).
- [x] **Phase 3: names.** Done 2026-12-02.
    - [x] **3a: names found only in the Book of Mormon, plus unlinked Bible names in Bible passages.** Done
          2026-12-02 with `scripts/lemma-names.py` (re-run it after any new glossing; it skips what is done).
    - [x] **3b: shared names.** Done 2026-12-02. Every occurrence was decided in context (see Decisions).
    - [x] **3c: names written with a maqaf.** Done 2026-12-02.
    - [x] **3d: New Testament names.** Done 2026-12-02 (the user's decision): New Testament people and places link to
          Greek Strong's numbers from STEPBible's TBESG lexicon: Jesus G2424 (191 words, previously H3091 Joshua),
          Mary G3137, John G2491 (the apostle, all three), Nazareth G3478, Bethabara G962. To add more Greek entries:
          download TBESG from github.com/STEPBible/STEPBible-Data/tree/master/Lexicons, then
          `php artisan lexicon:import-tbesh TBESG.txt --only=G1234` (only the listed entries are imported).
- [x] **Phase 4: prefixed and suffixed forms.** Done 2026-12-02. The work is done by hand-reviewing
      the proposals of `scripts/lemma-candidates.py`, tier by tier:
    - [x] **Score 3–4** (3,059 forms, 4,925 words): reviewed line by line and imported 2026-12-02.
          67 forms were corrected. Most corrections are a noun versus a verb (or an adjective) from the right
          root: רִשְׁעָם "their-wickedness" → רֶשַׁע, not the adjective רָשָׁע; וְהָעֲבָדִים → עֶבֶד, not עָבַד.
    - [x] **Score 2** (2,176 forms, 2,905 words): reviewed and imported 2026-12-02. About one form in five was
          wrong. Most wrong matches come from stripping a letter that belongs to the root:
          צֵאתִי "my-going-out" → צֹאָה "excrement", לָצוּם "to-fast" → צָוָה, בִּשְׁאֹל "in-hell" → לֹא.
    - [x] **Score 1+ with `--gloss`** (2,084 forms, 2,796 words): reviewed and imported 2026-12-02. The `--gloss`
          mode proposes entries whose definition contains a key word of the reviewed gloss and whose consonants
          occur in order in the form. It reaches prefixed verbs (נִכְתְּבוּ, הִתְפַּלַּלְתִּי) that letter-stripping cannot,
          but about 40% of its score-1 proposals were wrong, so every line was read.
    - [x] **The rest.** Done 2026-12-02. Forms the scripts could not match were given their root by hand
          (`scripts/lemma-review/roots.py` turns "form<TAB>root" lines into Strong's numbers). Book of Mormon words
          that are not names (coins and measures, neas, sheum, maize, ziff, cureloms, cumoms, the compass, the anchor,
          the letter yod) got "Book of Mormon term" entries (`term` lines, `covenant-term://`).
          The last 9 unclear words were linked after the user looked them up (2026-12-02), each checked against
          Biblical Hebrew usage: בְּעֵנָיו → עַיִן H5869a (כַּיָּשָׁר בְּעֵנָיו = "as is right in his eyes", Deut 12:8;
          gloss was "in-its-time", now "in-his-eyes"); בְּצֻרוֹתָיו and מִבְּצֻרֹתָיו → בָּצַר H1219 (Jer 33:3 בְּצֻרוֹת
          "hidden things"); הַמַּבְלִיגָה → בָּלַג H1082 (Amos 5:9 הַמַּבְלִיג שֹׁד "brings sudden destruction");
          מַרְגְּלֹתָם → H4772 (gloss "their-fetters" kept: the author's use of "place of the feet"); וּבִיקֲּחַתְכֶם →
          יְקָהָה H3349 (Prov 30:17 לִיקֲּהַת; gloss "diligence" → "and-with-your-obedience"); שָׁפְצוּ → חָפֵץ H2654a
          (no Biblical root שׁפץ; read as "desire"; gloss "they-plotted" → "they-desired"); הִבַּעְתֶּם → נָבַע H5042
          (Hiphil "pour out, utter"; gloss "you-threatened" → "you-uttered"); כְּנֹחַ → כֹּחַ H3581b "as the power of"
          (the gloss the user confirmed; the letters spell נֹחַ, so the gloss is flagged for checking). Unlinked: 0.
    - Titles left out of Phase 3 belong here: Father, Lord, Creator, Redeemer, Savior, Maker, Spirit,
      Lamb, Gentiles, Jews, Counselor, Wonderful, Holy-One, Desolation.

        **How to review one tier:**

        ```bash
        python3 -I scripts/lemma-candidates.py database/database.sqlite $SCRATCH/cand.tsv
        awk -F'\t' '$1==2' $SCRATCH/cand.tsv > $SCRATCH/tier.tsv     # the tier to review
        # Read it in batches of about 260 lines (form, gloss, proposed headword, definition):
        awk -F'\t' 'NR>=1 && NR<=260{g=$5; sub(/ x[0-9]+.*/,"",g); printf "%d %s %s=%s %.12s\n", NR, $3, g, $7, $8}' $SCRATCH/tier.tsv
        # Add each wrong one to scripts/lemma-review/overrides.tsv ("form<TAB>H1234", or "-" to skip it),
        # and add recurring mistakes to scripts/lemma-review/rules.py. Then:
        python3 -I scripts/lemma-review/merge.py database/database.sqlite $SCRATCH/tier.tsv \
          scripts/lemma-review/overrides.tsv scripts/lemma-review/rules.py $SCRATCH/import.tsv
        php artisan scripture:lemma-import $SCRATCH/import.tsv
        ```

        **Unicode:** typed Hebrew often orders its vowel marks differently from the stored text, so two
        identical-looking forms can differ. `merge.py` compares forms in NFC and reports overrides that matched
        nothing ("overrides not in this file"). Keep that at 0 for the file you merge.
        Strong's numbers with letter suffixes (H6862a "narrow", H6862b "distress", H4116a "hasten") must be
        written exactly; `merge.py` lists unknown numbers before anything is imported.
- [x] **Phase 5: reader fixes and publishing**, done 2026-12-02. The word study panel lays out "Lemma" and the
      headword left to right (they ran together as "אֵלLemma"), strips the `/` from prefix headwords (`/ל` → ל), and
      keeps the line breaks of numbered definitions. The Sources tab's "Occurrence annotation" now shows the gloss's
      current source (`ReaderPresenter::sources`); it showed a stale enrichment value such as
      "insufficient-contextual-evidence". To publish again: `php artisan reader:export-static`,
      `npm run build:static`, `composer ci:check`, commit `static-reader/public/data`, push to `main` (GitHub Actions
      deploys).
- [x] **Phase 6: audit wrong confirmed links** (found during phases 1–3; not part of the original question). Done 2026-12-02.
    - [x] **Words linked to a person or place while their gloss is an ordinary word** (2,523 words), done
          2026-12-02: בְּנֵי־לָמָן "the-sons-of-Laman" (was "Bani"), מֶלֶךְ "king" (was "Melech"), דִּבְרֵי (was "Dibri"),
          אָחִי (was "Ahi"), חַיִל (was "Helech"), חֹדֶשׁ (was "Hodesh"), אָדָם "man" (H121 → H120), and others. Real Bible
          names inside such glosses ("to-Moses", "the-Egyptians", Isaiah's place names) were kept. Reviewed with
          `scripts/lemma-candidates.py --gloss --ids FILE`.
    - [x] **Entries showing a person's or place's sense** (63 entries), done 2026-12-02 with
          `php artisan lexicon:import-tbesh TBESH.txt --repair-name-senses`: H1540 now shows גָּלָה "reveal"
          (was "Heglam"), and נָהָר, זַיִת, גִּבְעָה, סוּס, חַיִל, קֶדֶם and others show their ordinary sense.
          `StepBibleLexiconImporter::primarySense` now makes this the default for new imports.
    - [x] **Unreviewed links whose entry shares no word with the reviewed gloss** (14,508 words, about 7,100
          form/gloss/entry combinations), done 2026-12-02 with `scripts/lemma-audit.py` (see its docstring): `list`
          writes the remaining combinations, most words first; decisions go in
          `scripts/lemma-review/audit-decisions.tsv`; `apply` writes lemma-import and gloss-import files for the rows
          read, keeping the current entry for every row without a decision, so kept links become reviewed. Every
          combination was read. `list` now returns 0. In the same pass, 717 more maqaf words still linked to a particle
          (or to אֱלֹהִים in phrases such as דְּבַר־הָאֱלֹהִים) were relinked to their main word
          (`scripts/lemma-review/phase6-maqaf-links.tsv`).
    - [x] **Phase 6d: the 13,340 links still `proposed`** (5,576 distinct form/gloss/entry combinations), done
          2026-12-02 with `python3 -I scripts/lemma-audit.py list DB OUT.tsv --proposed` and the same `apply`
          workflow and decisions file as 6c. Every combination was read. Typical fixes: verb/noun mix-ups (רֶשַׁע,
          פַּחַד, צָמָא, שֹׁרֶשׁ, קֶרַע now on the noun; פָּעֲלָה, שָׁאֲלָה, פָקְדָה on the verb), wrong homographs (מָוֶת
          was on מָמוֹת, מִקָּהָל on מַקְהֵל, עִם "with" on עַם "people", תּוֹרֶה "teaches" on תּוֹרָה instead of יָרָה), and
          maqaf phrases relinked to the head noun (עַם־רָב, עַם־בְּרִית → עַם). `list --proposed` now returns 0, and
          no word in the database has a lemma status other than `confirmed`.

### Decisions

- Book of Mormon people and places get their own name entries even when they share a Bible name
  (the user, 2026-12-02). Bible people and places mentioned in the text keep their Strong's numbers.
  Decide each occurrence of a shared name from context; for example, Samuel in 3 Nephi 20:24 is the Bible's
  Samuel (H8050), as the user confirmed.
- Who a shared name refers to, decided in context (2026-12-02; the lists are in the progress log):
    - **Jacob**: the patriarch, except Nephi's brother (1 Nephi 18; 2 Nephi 2:1-2, 5:6, 5:26, 6:1-2, 6:8, 10:1,
      11:1-3, 31:1; the whole book of Jacob; Words of Mormon 1:3; Alma 3:6-7; Mormon 1:8 "sons of Jacob"), the
      Zoramite Jacob (Alma 52), king Jacob and the city of Jacob (3 Nephi 7, 9:8-9).
    - **Joseph**: the patriarch, except Lehi's son (1 Nephi 18; 2 Nephi 3:1, 3:3, 3:22, 3:25, 5:6, 5:26;
      Jacob 1:13, 1:18; Alma 3:6-7; Mormon 1:8).
    - **Noah**: king Noah and the city of Noah, and Noah in Ether 7; the Bible's Noah in Alma 10:22,
      3 Nephi 22:9 and Ether 6:7.
    - **Samuel**: Samuel the Lamanite, except 3 Nephi 20:24 (the Bible's Samuel).
    - **Nimrod**: the Bible's Nimrod in Ether 2:1-4 (the valley named for him); Cohor's son in Ether 7:22.
    - **Jerusalem**: the Bible city (also "New Jerusalem"), except the Lamanite city in Alma 21:1-4 and 24:1
      and the city destroyed in 3 Nephi 9:7.
    - **Ammon**: the Book of Mormon Ammon, except 2 Nephi 21:14 (the Ammonites, H5983).
    - Always Book of Mormon: Aaron, Ishmael, Laban, Gideon, Benjamin, Lehi, Lemuel, Jared, Ether, Helam,
      Helem, Heth, Kish, Levi, Seth, Nimrah, Gilgal, Shem, Amos, Joshua, Boaz, Gilead, Ramah, Gad, Sidon,
      Judea, Ammah.
    - Always Bible: Israel, Moses, Adam, Eve, Abraham, Isaac, Isaiah, Jeremiah, Egypt, Judah, Zion,
      Babylon, Ephraim, Zedekiah, David, Solomon, Cain, Abel, Malachi, Melchizedek, Salem, Canaan
      ("the language of Canaan"), and the places in the Isaiah chapters.
- Phrases joined with a maqaf link to their main word. Particles (אֶת, עִם, אֶל, עַל, מִן) are not
  main words, so אֶת־עַלְמָא links to Alma. In a construct chain, the main word is the head noun
  (מֶלֶךְ־יְהוּדָה → H4428 king).
- Prefix-only parses: ב H9003, כ H9004, ל H9005 (STEPBible extended Strong's), and מ H4480a (מִן).

### Review rules (phases 2–6)

- Links made in review get `enrichment.lemma = {status: confirmed, source: claude-lexical-review}`, with the
  replaced link kept under `enrichment.lemma.previous`. Enrichment re-runs never overwrite them
  (`WordEnrichmentService::hasManualLemma`).
- `scripture:lemma-import FILE [--dry-run]`, tab-separated lines: `word_id<TAB>H2403` (link to that
  Strong's), `word_id<TAB>-` (leave unlinked), or `word_id<TAB>name<TAB>עַלְמָא<TAB>Alma` (the Book of
  Mormon name entry, created on first use). An unknown Strong's number stops the import before anything
  is written. `manual`/`editorial` links are never changed.
- Choose the entry for the word's meaning in this passage, not only its letters. The
  English gloss and the brithamashiach.org English line decide between homographs.
- Prefixes and suffixes do not get their own entry. Link the word to its main word
  (מֵחַטֹּאתֵיכֶם → חַטָּאת H2403). Words that are only a preposition plus a pronoun link to
  the preposition (Phase 1).
- When nothing fits, leave the word unlinked rather than forcing a match.
- Check every choice against ancient Biblical Hebrew (the user, 2026-12-02): the sense the word has in the
  Hebrew Bible, and Bible verses with the same form, not modern Hebrew meanings.
- Correct glosses that are inaccurate (the user, 2026-12-02; this replaces the earlier "never change glosses"
  rule). The Hebrew words themselves are never changed. Write corrections with
  `php artisan scripture:gloss-import FILE --revise` (lines `word_id<TAB>gloss`): the gloss gets source
  `claude-contextual`, which enrichment re-runs keep, and the old gloss is kept under `enrichment.gloss.previous`.
  Keep the gloss style (hyphenated, prefixes spelled out: "and-with-your-obedience").
- Standalone אֵת (the direct-object marker) is glossed "—", as it has no English equivalent (the user
  rejected "object-marker", 2026-12-02); `config/hebrew.php` uses "—" for H853 too.
- Brithamashiach uses מִשְׁטָר (Biblical "rule, authority", H4896) for "liberty"; its 35 glosses are split
  between "liberty" and "order". The user chose the gloss that fits the context (2026-12-02): "liberty" where
  the verse means liberty; Alma 51:5 keeps "the-government-of".
- A gloss that needs a human check gets a note under `enrichment.gloss.check`; the admin word list has a
  "Gloss flagged for checking" filter, and confirming the gloss in the reader clears the note.

### Progress log

- 2026-12-02: Diagnosis done (numbers above). Plan agreed with the user.
- 2026-12-02: Backup before any review links: `storage/app/private/backups/database-2026-12-02-before-lemma-review.sqlite`.
- 2026-12-02: Built `scripture:lemma-import` (`app/Console/Commands/ImportLemmaLinks.php`) and
  `App\Services\LemmaReview`, with tests in `tests/Feature/LemmaReviewTest.php`. Enrichment now keeps
  reviewed links and no longer creates placeholder entries (`applyContextualProvisionalLemma`).
  `applyLexiconPayload` maps prefix-only parses through `LemmaReview::prefixStrongs`. `localLemma` no longer
  links a word whose gloss names someone else (חֶלָּמָן Helaman was linked to Laman).
- 2026-12-02: Phase 1 done. 2,217 words whose source parses include a preposition-only reading were linked to
  H9003/H9004/H9005/H4480a, except real verbs (לְכָה `come!`, בָּנוּ `they-built`; one בָּנוּ `had-built` went from
  H935 to H1129). Then 101 more preposition + pronoun forms with no such parse were relinked by gloss. Many of them
  had been confirmed links to the wrong entry: לִי → H7121 "call", לְךָ → H3212 "go", בּוֹ → H8055 "rejoice",
  לָהֶם → H3859, לוֹ → H7592 "ask"/H3863 "if".
- 2026-12-02: Phase 2 done. The 123 remaining placeholder words were linked to real entries (אֵל → H410, אֶת־נַפְשׁוֹ →
  H5315, מֶלֶךְ־יְהוּדָה → H4428, רַבַּת־פֶּרִי → a Bountiful name entry, …) and the 117 placeholders were deleted.
  A dry-run `scripture:enrich 1nefi 1` keeps every reviewed link.
- 2026-12-02: Phase 3a done. 2,583 words were linked to 175 Book of Mormon name entries, or to Bible Strong's for
  Jerusalem, Eve, Jordan, David, Solomon, Jeremiah, Samaria, Shinar, Hamath and Carchemish. That included
  confirmed links to the wrong entry: אֶת־/אֶל־/עַל־ + name → H853/H413/H5922, Helaman → Laman, Zoram → "rock",
  Gid → "coriander", Omer → the "omer" measure, Com → "arise", Mulek → "reign", Nehor → "nostril". The older
  name entries (Nephi, Laman, Lehi, Lemuel, Sam, Sariah) now use the same definition format. An unused
  Jerusalem entry with no Strong's number was deleted.
- 2026-12-02: Phase 3b done. 786 shared-name words were linked by the decisions above. That included
  fixes: אֵל/אֱלֹהִים "God" words linked to H6214 Asahel, H6005 Immanuel or H411 → H410/H430; Isaac → H6711
  "laugh"; Cain → H7013; Ahaz → H270; Zion → H6724; Adam → H120.
  `config/hebrew.php`: Laban and Ishmael are now Book of Mormon names. Config names without a Strong's
  number use `LemmaReview::nameLemma`. `localLemma` now skips a word whose gloss is not that name, and that
  exposed 55 wrong links, now fixed: וַיּוֹסֶף "and-continued" → Joseph (now H3254), לָבָן "white" → Laban
  (H3836), חֲמִשָּׁה "five" → Moses (H2568), כַּנְפֵי → Nephi (H3671), נוּסָם → Sam (H5127).
- 2026-12-02: Phase 3c done. 279 words: Zarahemla (was H2551 "anger"/H2233 "seed"), Bountiful, Zeezrom
  (was H2088 "this"), Kishcumen, Zerahemnah, Lehi-Nephi, Seezoram, Cezoram, Ani-Anti, Rameumptom,
  Jacob-Ugath, Kumenonhi, Angolah and Zenephi; Manti in עַד־מְנָתִי. Name transliterations keep one hyphen per
  maqaf (Zera-Chemla). Head nouns were kept for Red Sea, Mount Zion and Mount Shelem; Bethabara → H1004b.
- 2026-12-02: Phase 4, score 3–4 tier done: 4,925 words linked after line-by-line review (67 forms corrected,
  kept in `scripts/lemma-review/overrides.tsv`). Unlinked words: 7,701.
- 2026-12-02: Phase 4, score-2 tier done, and the score 3–4 tier re-imported: before NFC matching, 372 of the
  review corrections had silently not applied. Now 651 forms are corrected (`scripts/lemma-review/overrides.tsv`,
  632 lines). The Hebrew text, glosses and transliterations are unchanged; only links changed (checked against
  the backup). Unlinked words: 4,799; links made in review: 13,968.
- 2026-12-02: Phase 4, `--gloss` tier done: 2,796 words, 655 forms corrected. `overrides.tsv` now holds about
  1,300 reviewed corrections; a merge over all three reviewed tiers uses every one of them. Unlinked words: 2,003
  (was 16,180); links made in review: 16,764.
- 2026-12-02: Phase 4 finished, and Phase 3d (New Testament names → Greek Strong's) done. Unlinked words: 9
  (was 16,180). `scripts/lemma-names.py` now skips words already decided in review (it would otherwise have
  relinked the Book of Mormon city Jerusalem to H3389).
- 2026-12-02: Phase 6, first two parts done (2,523 relinked words; 63 entries switched to their ordinary sense).
  The Hebrew lexicon (TBESH) and Greek lexicon (TBESG) were downloaded from STEPBible for this; they are not kept
  in the repo, so download them again when needed.
- 2026-12-02: The last 9 unlinked words linked (see Phase 4) and 4 of their glosses corrected; כְּנֹחַ (Alma 15:15)
  flagged for a gloss check. Unlinked words: 0. The user asked that reviews check Biblical Hebrew usage and correct
  inaccurate glosses (see Review rules).
- 2026-12-02: Phase 6c started. Batch 1 (172 most frequent combinations, 4,327 words) and the maqaf/particle
  batch (2,417 combinations, 3,324 words) imported. Fixed: אֶת־מִצְוֺת → מִצְוָה (was מַצּוּת "strife"), שָׁנָה
  "year" (was "repeat"), עַד "until" (was "perpetuity"), מִן־ phrases linked to מָן "manna", וַיִּרְאוּ "saw"
  linked to "fear", עֵדוֹת "congregations" linked to "testimony", רִשְׁעָה/רֶשַׁע linked to the adjective, and
  many more. Glosses: הַשְּׁבוּעָה "the-promise" → "the-oath" (31), standalone אֵת → "—" (211), and others.
- 2026-12-02: Phase 6c finished (12 batches plus two maqaf passes). Links made in review: 36,902; unlinked: 0.
  Glosses corrected in review: 348 (for example תַּבְנִית "order" → "pattern", הַשֹּׁפְטִים "the-lawyers" →
  "the-judges", אָחוּז "percent" → "portion" after Num 31:30, "and-object-marker" → "and"). New Book of Mormon
  entries: shilum, shum, aleph, tav (letters, like yod). Checked against the backup: Hebrew, transliterations and
  passage text unchanged. Backup after the audit: `storage/app/private/backups/database-2026-12-02-after-audit.sqlite`.
- 2026-12-02: מִשְׁטָר: the 10 glosses reading "order" became "liberty" (every one of those verses says liberty or
  freedom in English; the user asked for the gloss that fits the context). Alma 51:5 keeps "the-government-of"
  (followed by "the-liberty"). Phase 5 done and published.
- 2026-12-02: Published (commits f6385fa, 41ad414, pushed to main; the static reader deployed).
- 2026-12-02: Phase 6d finished (11 batches plus a head-noun maqaf pass). The two links still marked
  `unresolved` (אָבִי, 1 Nephi 2:1-2, already on H1) were confirmed. All 120,787 words are linked and confirmed;
  50,244 by this review. Glosses changed since the after-audit backup: 52 (for example עַל־עַבְדְּךָ "servant" →
  "upon-your-servant", צַעַד "their-march" → "march"). Hebrew, transliterations and passage text unchanged.
  Backup: `storage/app/private/backups/database-2026-12-02-after-phase6d.sqlite`. Published in commit 86aca60.
- 2026-12-02: Phase 6d published (commit 86aca60).
- 2026-12-02: The one flagged gloss, כְּנֹחַ in Alma 15:15 (word 54530), was checked. "as-the-power-of" (H3581b) stays:
  חָשַׁב X כְּ־Y "reckon X as Y" with כְּכֹחַ matches the English ("attributed Alma and Amulek's power to the
  devil"), while נֹחַ "rest" or Noah does not fit. The `gloss.check` flag was removed and the reasoning kept in
  `gloss.note`. No glosses are flagged now.
- 2026-12-02: The 1,961 "/" tokens (brithamashiach's end-of-line marks in poetry) were unlinked from H9014
  (maqqef), at the user's request; their lemma status is `unresolved` with source `claude-lexical-review`, so
  enrichment leaves them alone. The reader and both print pages show them as line breaks
  (`HebrewWord::isLineBreak`, `withLineBreaks` in `resources/js/lib/reader.ts`); the concordance, word-study
  contexts and static word data skip them.
- Status after these: see "Checking where things stand".

Query for Phase 6, entries whose definition is a person or place but whose words are not names:

```bash
sqlite3 database/database.sqlite "
select l.strongs_number, l.hebrew, substr(l.definition,1,40), count(w.id) n,
  sum(substr(w.english_gloss,1,1) between 'a' and 'z') lower_glosses
from lemmas l join hebrew_words w on w.lemma_id=l.id
where l.definition like 'A man %' or l.definition like 'A woman %' or l.definition like '§%'
group by l.id having lower_glosses > 0 order by lower_glosses desc;"
```

### Checking where things stand

```bash
# Unlinked words, by reason:
sqlite3 database/database.sqlite "
select json_extract(enrichment,'$.lemma.source') src, count(*) words, count(distinct normalized) forms
from hebrew_words where lemma_id is null group by src order by words desc;"

# Phase 3 remaining (prints the counts; the deferred file lists shared and maqaf names):
python3 -I scripts/lemma-names.py database/database.sqlite /tmp/names.tsv /tmp/names-deferred.tsv

# Links made in review so far:
sqlite3 database/database.sqlite "
select count(*) from hebrew_words where json_extract(enrichment,'$.lemma.source')='claude-lexical-review';"
```

---

## Useful background

- Database: `database/database.sqlite`. Tables: `hebrew_words` (one row per word; `enrichment`
  JSON holds the transliteration/lemma/gloss provenance), `lemmas` (STEPBible TBESH lexicon
  plus the entries made by enrichment), `passages`, `chapters`, `books`.
- The lexicon came from STEPBible (`app/Services/StepBibleLexiconImporter.php`). It already
  includes the extended Strong's prefix and suffix entries H9001–H9049.
- Lemma linking: `app/Services/ScriptureImporter.php` (`applyLexiconPayload`,
  `applyStoredProposal`) and `app/Services/WordEnrichmentService.php`.
- What the reader shows: `app/Services/ReaderPresenter.php` (`matchType`: "confirmed lemma",
  "exact written form", "unresolved form") and `app/Services/StaticReaderExporter.php`.
- Tests: `php artisan test` (feature tests `WordEnrichmentTest`, `ScriptureImporterTest`,
  `GlossToolingTest`, `StaticReaderExportTest`, `LemmaReviewTest`).
- The database is git-ignored: the review decisions live in `scripts/lemma-review/`, and the published reader
  reads the static export in `static-reader/public/data/` (`php artisan reader:export-static`, then `npm run build:static`).
- Reader chapter numbers follow brithamashiach.org's chapters, not verse references.
- `resources/js/pages/Scripture/Show.vue` had uncommitted changes before this work started.
  They are not part of this project; leave them alone.
