# Work-in-progress notes

Handoff notes for continuing three unfinished pieces of work in a later session.
Last updated: 2026-12-01. Branch: `static-reader` (not yet merged into `main`).

---

## 1. Background enrichment of the imported books

All 16 books were imported on 2026-11-30 (`scripture:import <slug> --all`).
Enrichment (`scripture:enrich <slug> <chapter>`) fills transliterations, lemmas, morphology,
and rule-based glosses. It was running chapter by chapter in book order and had reached
**Alma 12** when these notes were written. Each chapter takes about 2–5 minutes, mostly
waiting on brithamashiach.org.

A background job stops when the session that started it ends, so check what is still
unenriched before doing anything else.

```bash
# Chapters with no enriched words yet (transliteration source missing):
sqlite3 database/database.sqlite "
select b.slug, c.number from chapters c join books b on b.id=c.book_id
where exists (select 1 from passages p join hebrew_words w on w.passage_id=p.id
  where p.chapter_id=c.id and json_extract(w.enrichment,'$.transliteration.source') is null)
order by b.position, c.number;"

# Enrich each one listed (run in the background; it takes hours for Alma onward):
php artisan scripture:enrich alma 13
```

Notes:

- The main run (2 Nephi through the Dedication) finished on 2026-11-30. Alma 7–9 failed
  once on "database is locked" and were re-run.
- 1 Nephi had only chapter 1 enriched; chapters 2–7 were enriched afterwards. As of
  2026-11-30 the query above returns nothing: **enrichment is complete**.
- `config/database.php` now sets a 30-second SQLite busy timeout so concurrent writers
  wait instead of failing.

---

## 2. Contextual glossing pass (done by Claude in-session, no API cost)

**Goal:** every Hebrew word gets an accurate, contextual English gloss. Empty glosses are
filled, and wrong rule-generated glosses are corrected. Work through the books **in order**:
2 Nephi → Jacob (`yaakov`) → Enos (`enosh`) → Jarom (`yahram`) → Omni (`ameni`) →
Words of Mormon (`words-of-mraman`) → Mosiah (`moshiyah`) → Alma → Helaman (`cheleman`) →
3 Nephi (`3nefi`) → 4 Nephi (`4nefi`) → Mormon (`mraman`) → Ether (`eter`) →
Moroni (`mroni`) → Dedication (`title`), then 1 Nephi (`1nefi`).

Gloss a book only after enrichment has finished for it (section 1).

### Progress

| Book                               | Chapters (reader numbering) | Status                         |
| ---------------------------------- | --------------------------- | ------------------------------ |
| 2 Nephi (`2nefi`)                  | 1–15                        | Done and accepted              |
| Jacob (`yaakov`)                   | 1–5                         | Done and accepted              |
| Enos, Jarom, Omni, Words of Mormon | 1 each                      | Done and accepted              |
| Mosiah (`moshiyah`)                | 1–13                        | Done and accepted              |
| Alma (`alma`)                      | 1–30                        | Done and accepted              |
| Helaman (`cheleman`)               | 1–5                         | Done and accepted              |
| 3 Nephi (`3nefi`)                  | 1–14                        | Done and accepted              |
| 4 Nephi (`4nefi`)                  | 1                           | Done and accepted              |
| Mormon (`mraman`)                  | 1–4                         | Done and accepted              |
| Ether (`eter`)                     | 1–6                         | Done and accepted              |
| Moroni (`mroni`)                   | 1–10                        | Done and accepted              |
| Dedication (`title`)               | 1                           | Done and accepted              |
| 1 Nephi (`1nefi`)                  | 1–7                         | Done and accepted (2026-12-02) |

**The glossing pass is complete (2026-12-02):** no empty glosses remain in any book. Check with:
`select b.slug, sum(w.english_gloss is null or w.english_gloss='') from hebrew_words w join passages p on p.id=w.passage_id join chapters c on c.id=p.chapter_id join books b on b.id=c.book_id group by b.slug;`

Ether names, as brithamashiach.org spells them: עֶתֶר `Ether` (rule gloss `pray`),
יֶרֶד/יָרֶד `Jared` (rule gloss `go-down`), אֲחִי יֶרֶד `the-brother-of` `Jared`, כֹּרִיאַנְתּוֹר
`Coriantor`, כֹרִיאַנְתּוּם `Coriantum`, קוּם `Com`, חֵת `Heth`, חַרְטֹם `Hearthom`, מוֹרִיאָנְתּוֹן
`Morianton`, רִפְלָכִישׁ `Riplakish`, שֵׁז `Shez`, אִמֵּר `Emer`, עֹמֶר `Omer`, שׁוּלֶה `Shule`,
כִּיב `Kib`, אוֹרִיָּה `Orihah`, נִמְרֹד `Nimrod`, מֹרִיאַנְכּוּמֶר `Moriancumer`, הַר־שֶׁלֶם
`Mount` `Shelem`, דֶּסֶרֶת `deseret`, קֹרֵחֹר `Corihor` (Alma's antichrist is `Korihor`), כֹּחוֹר `Cohor`,
אָכִישׁ `Akish`, חֶצְרוֹן `Esrom`, פָּגָג `Pagag`, מוֹרוֹן `Moron`, נָחֹר `Nehor`, שָׁרֵד `Shared`, שִׁיז `Shiz`, לִיב `Lib`, גִּלְעָד `Gilead`,
אַמְנִיגַדָּה `Amnigaddah`, עַמְגֵּד `Amgid`, קִים `Kim` (rule gloss `adversary`), קְרוֹם `Corom`, קִישׁ `Kish`,
שִׁבְלוֹן `Shiblon`, אֶתֶם `Ethem`, אָחָה `Ahah`, שֵׁת `Seth`, נִמְרָה `Nimrah`, אַבְלוֹם `Ablom`, שִׁים `Shim`,
זֵרִין `Zerin`, עוֹגַת `Ogath`, רָמָה `Ramah`, כָּמְרוֹן `Comron`, שׁוּר `Shurr`, אָגֹשׁ `Agosh`, חֶשְׁלוֹן `Heshlon`,
רִפְלִיַּנְכּוּם `Ripliancum`, גִלְגָּל `Gilgal`. In Ether, the Hebrew אֶרֶץ הַשְּׁבוּעָה is "the land of
promise", so gloss שְׁבוּעָה there as `promise`. שְׂרָפִים (snakes) is `fiery`; גִּבּוֹר חַיִל is
`a-mighty-man-of` `strength`; standalone חֶסֶד is `kindness`, אַהֲבַת חֶסֶד (charity) `the-love-of` `kindness`.

In 1 Nephi, לָבָן is `white` in Lehi's dream (8:5, 8:11, 14:19), not `Laban`.
Settled in 1 Nephi: when the Spirit speaks or acts as a person (feminine verbs such as וַתֹּאמֶר הָרוּחַ),
the gloss uses `He` (`and-He-said`, `and-He-carried-me`), following the English "He asked me";
בְּרִיחַ הַבַּרְזֶל is `the-rod-of` `the-iron`; הַשָּׂטָן follows the English line (`Satan` in 13:29 and 22:15, 22:26).

Propagation check: after each `gloss-propagate`, list that run's propagated glosses (source
`claude-propagated`, `gloss.at` within the last minutes) with their English line and fix any that don't fit.
So far the misfits were idioms (לְמַלֵּא יַד "ordain", שֵׁשׁ "fine linen" vs "six") and wording
that suits one verse but not another (רָעָה, מִלְחָמָה, וַיְהִי).

Glosses settled in 3 Nephi–Mormon, reused by `--suggest`:

- רוּחַ הַקֹּדֶשׁ: `the-Spirit-of` `the-holiness`.
- חַי־אָנִי: `as-I-live`.
- הָאָב: `the-Father`; אָבִי when it refers to God: `my-Father`.
- שׁוּב, where the English says repent: `repent!` / `they-turned`.
- רִבְבָה: `ten-thousand`.
- כְּמוֹרָה: `Cumorah`.
- Malachi, Isaiah 54 and the Sermon at the Temple follow KJV-style wording.

Settled in Moroni: אֱלֹהִים אֲבִי עוֹלָם `God` `Father-of` `eternity`; בִּנְךָ / בְּנוֹ for Christ `your-Son` /
`his-Son`; מִלֵּא יַד (ordain) `I-fill` `your-hand`; עָנִי וּשְׁפַל־רוּחַ `humble` `and-lowly-of-spirit`;
בֶּאֱמוּנַת שָׁוְא (unbelief) `in-the-faith-of` `vanity`; תְּמִימִים (complete in Christ) `perfect`.

Reader chapter numbers follow brithamashiach.org's chapters, not verse references. For
example, reader chapter `2nefi 9` covers 2 Nephi 16:1–22:6.

### Commands (in the repo, uncommitted)

| Command                                                                        | Purpose                                                                                                                                                                                                                                                                                                         |
| ------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `php artisan scripture:gloss-export <book> <chapter>`                          | Prints the chapter. `hebrew=gloss` is protected; `<id>hebrew=gloss` is a rule/propagated gloss you may correct; `[id]hebrew` is empty and must be glossed.                                                                                                                                                      |
| `php artisan scripture:gloss-import <file> [--accept=book:chapter] [--revise]` | Applies `word_id<TAB>gloss` lines as `proposed` glosses with source `claude-contextual`. Fills empty and rule-generated glosses only. `--accept` marks the rest of that chapter as reviewed. `--revise` lets you correct earlier `claude-contextual` glosses. It never touches `manual` or `editorial` glosses. |
| `php artisan scripture:gloss-propagate`                                        | Copies a written form's dominant reviewed gloss to its empty or rule-generated occurrences in every book, when it comes from at least 3 different passages and at least 85% of that form's reviewed passages. Withdraws earlier reuse when no gloss dominates (restoring the prior gloss).                      |

The rules for which glosses may be replaced are in `app/Services/GlossProvenance.php`.
Enrichment re-runs keep `claude-contextual` and `claude-propagated` glosses.

### Batch loop (several chapters per import)

1. `php artisan scripture:gloss-export <book> 1-4 --suggest > $SCRATCH/gb.txt` and read it
   in parts. `--suggest` appends `~gloss`, the form's most common reviewed gloss from any
   book: on `[id]` words as a ready-made gloss, and on `<id>` words when the machine gloss
   disagrees with it (usually a rule error). Suggestions are only reuse, not context:
   check each one against the passage and the brithamashiach.org English line.
2. Write `$SCRATCH/ob.txt`, one `word_id gloss` line per item (space-separated):
    - every `[id]` word with no suggestion or a wrong one;
    - every `<id>` word whose gloss is wrong in context; `word_id ~` takes its suggestion.

    Leave correct `<id>` glosses out; `--accept` approves them. Check every `<id>` line
    before accepting: `--accept` protects whatever is there, including rule errors such as
    אִם־=`mother`, פֶּן־=`corner`, לוֹ=`ask`, אֶת־הַדָּבָר=`counsellor`, `apartness`.

3. Merge (your lines win over suggestions) and check coverage:
    ```bash
    python3 -I scripts/gloss-merge.py $SCRATCH/gb.txt $SCRATCH/ob.txt > $SCRATCH/wb.tsv
    ```
    It prints `MISSING:` for any `[id]` still without a gloss, and stops on `id ~` for a
    word that has no suggestion. An `<id>` word shows no `~` when its gloss already matches
    the suggestion, so remove such `id ~` lines from the overrides before merging; that gloss
    then stays as it is and `--accept` approves it.
4. One import and one propagation for the whole batch:
   `php artisan scripture:gloss-import $SCRATCH/wb.tsv --accept=<book>:1 --accept=<book>:2 ... --revise`,
   then `php artisan scripture:gloss-propagate`.
5. Update the progress table above.

### Gloss style (match it exactly)

- Lowercase, words joined with hyphens: `and-he-said`, `from-the-land-of`, `in-their-ears`.
- Spell out prefixes: ו `and-`, ה `the-`, ב `in-`/`with-`/`by-`, ל `to-`/`for-`,
  מ `from-`, כ `as-`/`like-`, ש `that-`.
- Spell out pronoun suffixes: `his-hand`, `their-fathers`, `to-them`, `me`.
- Construct forms end in `-of` and always take `the`: `the-words-of`, `the-sons-of`,
  `to-the-sons-of`, `in-the-eyes-of`. Exceptions: adjective phrases (`hard-of-heart`),
  quantities (`thousands-of`), and titles (`Prince-of-Peace`).
- Verbs carry their person: `he-said`, `they-went`, `I-will-write`, `you-were-born`.
  Imperatives end in `!` (`go!`, `remember!`).
- Numbers 11–19 are two words: שְׁתֵּים עֶשְׂרֵה is `two` `ten`.
- וַיְהִי follows its context; it does not need one gloss book-wide:
    - before a time clause (`when…`, `after…`, `in-the-year…`, `as…`): `and-it-came-to-pass`;
    - when something comes into being (war, peace, a man, a cry): `and-there-was`;
    - with a person as subject: `and-he-was` or `and-he-became`;
    - with a description: `and-it-was`.
- Proper names are capitalized and spelled as in the brithamashiach.org English line
  (`Helaman`, `Zerahemnah`, `Isabel`, not a literal reading such as `seed` or `Jezebel`):
  `Nephi`, `Lehi`, `Laman`, `Zion`. Rule glosses often mangle names (חֶלָּמָן=`Laman`,
  זֶרַע־חֶמְנָה=`seed`), so check every name. Write יהוה as `LORD`,
  אֲדֹנָי as `Lord`, and אֱלֹהִים / הָאֱלֹהִים as `God`. Standalone יהוה after a construct
  word stays `LORD` (`the-commandments-of` `LORD`). הַשָּׂטָן follows the English line:
  `Satan` or `the-accuser`.
- With a prefix, LORD takes `the` and the preposition its context calls for:
  `to-the-LORD`, `in-the-LORD`, `of-the-LORD`, `upon-the-LORD`, `and-the-LORD`,
  `the-word-of-the-LORD`, `the-LORD's`. Never `to-LORD`.
- Capitalize `Spirit` only when it's a name or title, matching the brithamashiach.org
  English: Holy Ghost, Spirit of God/the Lord, His Spirit, the Lamanites' Great Spirit.
  Human, evil and lying spirits, and "spirit of prophecy", stay lowercase.
- The object marker אֵת alone is `object-marker`. With a suffix it is the pronoun:
  אֹתוֹ `him`, אֶתְכֶם `you`, אֹתָם `them`.
- Poetic line-break tokens `/` get the gloss `/`.
- For Isaiah passages, KJV wording works well (`the-burden-of`, `the-stem-of`).
- Follow the passage's English translation where the Hebrew allows. Where they diverge,
  gloss the Hebrew literally.

### Known pitfalls

- Common rule-generated errors to look out for: `בּוֹ=rejoice` (should be `in-him` or
  `against-him`); `לְחִי=jaw-of` (`Lehi`); `לִי=call-me` (`to-me`); `לְךָ=go!` (`to-you`);
  `מִן־...=manna` (`from-...`); `אִם־...=mother` (`if-...`); `כָּל־בָּשָׂר=bear-news`
  (`all-flesh`); hyphenated compounds glossed as a single word (`בְּנֵי־לָמָן=in-Laman`
  should be `sons-of-Laman`).
- About 218 occurrences of הָאָרֶץ were cleared on purpose (`propagation-reverted`). Gloss
  them in context as `the-land` or `the-earth`.

---

## 3. Static GitHub Pages reader (committed on `static-reader`)

Already built: `php artisan reader:export-static` → `static-reader/public/data`,
`npm run build:static` → `dist-static/`, and `.github/workflows/static-reader.yml`.
See the README section "Static reader (GitHub Pages)".

Remaining steps, in order:

1. Wait for enrichment (section 1) and enough of the glossing pass (section 2) for the
   data to be worth publishing.
2. ~~Commit the glossing tooling~~ Done 2026-12-02: the gloss commands, `GlossProvenance`, the
   transliterator fixes, and feature tests (`GlossToolingTest`, `WordEnrichmentTest`) are committed on `static-reader`.
3. ~~Export and commit the static data~~ Done 2026-12-02: exported from the finished glosses
   (data version f32b30e31c4abc1e, 120,787 words, 82 MB) and committed `static-reader/public/data`.
   `npm run build:static` succeeds. A browser spot-check with `npm run preview:static` is still worth doing.
4. **Ask the user first:** switch GitHub Pages to "GitHub Actions" (repo Settings → Pages,
   currently legacy branch mode). It can also be done with
   `gh api -X PUT repos/ShalyceW/covenant-interlinear/pages -f build_type=workflow`.
5. **Ask the user first:** open a PR or merge `static-reader` into `main`. The deploy runs
   on pushes to `main`.

To refresh later: `php artisan reader:export-static`, commit `static-reader/public/data`,
and push to `main`.

---

## Offered but not started

- Word study panel: show the written form beside each occurrence and add an "only this
  exact form" filter. Occurrences are grouped by lemma; for example, H853 groups
  אֵת/אֹתוֹ/אֹתָם, which confused the user.
