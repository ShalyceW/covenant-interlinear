"""Phase 4 of the lexicon plan in NOTES.md: propose dictionary entries for unlinked words.

Usage: python3 -I scripts/lemma-candidates.py database/database.sqlite OUT.tsv [--book SLUG] [--gloss]

--ids FILE: propose entries for the listed word ids (linked or not) instead of the unlinked words.
--gloss: for forms that letter-stripping cannot match, also propose entries whose definition contains
a key word of the reviewed gloss and whose consonants occur in order in the form (evidence "gloss").

Each unlinked written form (vowels kept) is analysed once. The script removes maqaf
particles (אֶת־, עַל־ ...), up to three prefix letters (ו ה ב ל מ כ ש) and pronoun or
plural endings, and looks the remainder up in
  1. written forms that are already confirmed elsewhere (strongest evidence), and
  2. dictionary headwords.
Candidates are ranked by how well their definitions match the word's reviewed English
gloss. OUT.tsv has one line per form:

  score  evidence  form  word_ids  glosses  best_strongs  best_headword  best_gloss  others

evidence is "form" (the remainder is a written form already confirmed for that entry) or
"head" (it only matches a dictionary headword), prefixed with "tie" when the runner-up scored
the same.

A score of 3 or more means a form match plus a gloss match; review lower scores by hand.
Nothing is written to the database: turn reviewed lines into scripture:lemma-import lines.
"""

import json
import re
import sqlite3
import sys
from collections import Counter, defaultdict

LETTERS = re.compile(r"[^א-ת]")
PREFIXES = "והבלמכש"
# Longest first. Pronoun endings, plural and construct endings.
SUFFIXES = [
    "ותיהם", "ותיכם", "ותינו", "ותיו", "ותיך", "ותי", "ותם", "ותכם", "ותנו",
    "יהם", "יכם", "יהן", "יכן", "ינו", "יך", "יו", "יה",
    "הם", "כם", "הן", "כן", "נו", "תם", "תן",
    "ים", "ות", "ם", "ן", "ך", "ו", "ה", "י", "ת",
]
PARTICLES = {"את", "ואת", "עם", "ועם", "אל", "ואל", "על", "ועל", "מן", "ומן", "עד", "ועד", "אם", "ואם",
             "כי", "וכי", "כל", "וכל", "בכל", "לכל", "מכל", "לא", "ולא", "גם", "וגם", "פן", "ופן", "אשר", "כאשר"}
FUNCTION_WORDS = {
    "and", "the", "to", "for", "in", "with", "by", "on", "from", "of", "a", "an", "as", "like", "that", "which",
    "who", "whom", "than", "into", "upon", "against", "among", "about", "at", "his", "her", "its", "their", "my",
    "our", "your", "him", "them", "me", "us", "you", "it", "he", "she", "they", "we", "i", "was", "were", "is",
    "are", "be", "been", "will", "shall", "not", "no", "all", "this", "these", "those", "there", "o", "so",
    "has", "have", "had", "do", "did", "let", "may", "might", "would", "could", "should", "over", "under",
    "before", "after", "through", "out", "up", "down", "every", "some", "one",
}


def stem(word: str) -> str:
    word = word.lower().strip("!'")
    for ending in ("iness", "ness", "ings", "ing", "ies", "ied", "ed", "es", "s", "ly"):
        if len(word) > len(ending) + 2 and word.endswith(ending):
            return word[: -len(ending)]
    return word


def gloss_words(gloss: str) -> set[str]:
    return {stem(w) for w in re.split(r"[-\s/]+", gloss or "") if w and w.lower() not in FUNCTION_WORDS}


def definition_words(definition: str, alternates: str | None) -> set[str]:
    text = definition or ""
    if alternates:
        try:
            text += " " + " ".join(a.get("gloss", "") for a in json.loads(alternates))
        except (ValueError, TypeError):
            pass
    return {stem(w) for w in re.findall(r"[A-Za-z]+", text) if w.lower() not in FUNCTION_WORDS}


def matches(a: set[str], b: set[str]) -> int:
    hits = 0
    for x in a:
        if any(x == y or (len(x) >= 4 and len(y) >= 4 and (x.startswith(y) or y.startswith(x))) for y in b):
            hits += 1
    return hits


VERB_GLOSS = re.compile(r"^(and-|but-|that-|when-|then-|as-|so-|if-|not-|who-|which-)*"
                        r"((I|you|he|she|it|we|they)-|let-|to-[a-z]+(-(him|her|it|us|them|me|you))?$|[a-z]+!$|[a-z]+ing\b|was-|were-|will-|shall-|has-|have-|had-|being-)")


def gloss_pos(glosses) -> str | None:
    votes = Counter("V" if VERB_GLOSS.search(g) else "N" for g in glosses if g)
    return votes.most_common(1)[0][0] if votes else None


def cores(form: str) -> list[tuple[str, int]]:
    """Consonantal remainders of a written form, with how much was removed (0 = nothing)."""
    comps = form.split("־")
    while len(comps) > 1 and LETTERS.sub("", comps[0]) in PARTICLES:
        comps = comps[1:]
    base = LETTERS.sub("", comps[0])
    out: list[tuple[str, int]] = []
    for p in range(0, 4):
        if p and (len(base) <= p + 1 or base[p - 1] not in PREFIXES):
            break
        stem_ = base[p:]
        out.append((stem_, p))
        for suffix in SUFFIXES:
            if stem_.endswith(suffix) and len(stem_) - len(suffix) >= 2:
                out.append((stem_[: -len(suffix)], p + 1))
                # A feminine noun keeps its ת before a pronoun ending (תּוֹרָתוֹ → תורה).
                if stem_[: -len(suffix)].endswith("ת"):
                    out.append((stem_[: -len(suffix) - 1] + "ה", p + 1))
    seen, unique = set(), []
    for core, cost in out:
        if core not in seen:
            seen.add(core)
            unique.append((core, cost))
    return unique


WEAK = set("אהוינ")


def root_in(root: str, word: str) -> bool:
    """True when the entry's strong consonants occur in order in the word (weak letters may drop out)."""
    strong = [c for c in root if c not in WEAK] or list(root)
    i = 0
    for c in word:
        if i < len(strong) and c == strong[i]:
            i += 1
    return i == len(strong) and len(strong) >= 2


def main() -> None:
    db = sqlite3.connect(sys.argv[1])
    out_path = sys.argv[2]
    book = sys.argv[sys.argv.index("--book") + 1] if "--book" in sys.argv else None
    gloss_mode = "--gloss" in sys.argv

    lemmas = {}
    pos = {}
    by_headword = defaultdict(set)
    for lid, strongs, hebrew, normalized, definition, alternates, morph in db.execute(
        "select id, strongs_number, hebrew, normalized, definition, alternate_definitions, lexicon_morphology from lemmas "
        "where strongs_number is not null and strongs_number not like 'H90%' and strongs_number glob 'H*'"
    ):
        # Aramaic (A:) and proper-name (N:) entries only win on their own evidence.
        if morph and morph.startswith("N:"):
            continue
        lemmas[strongs] = (hebrew, definition or "", definition_words(definition, alternates))
        pos[strongs] = "V" if (morph or "").endswith(":V") else ("A" if (morph or "").startswith("A:") else "N")
        by_headword[normalized].add(strongs)
    by_def_word = defaultdict(set)
    by_strongs_norm = {}
    for strongs, (_, _, words) in lemmas.items():
        for w in words:
            by_def_word[w].add(strongs)
    for normalized, strongs_set in by_headword.items():
        for strongs in strongs_set:
            by_strongs_norm[strongs] = normalized
    usage = Counter(s for (s,) in db.execute(
        "select l.strongs_number from hebrew_words w join lemmas l on l.id = w.lemma_id where l.strongs_number is not null"))

    by_form = defaultdict(Counter)
    for normalized, strongs in db.execute(
        "select w.normalized, l.strongs_number from hebrew_words w join lemmas l on l.id = w.lemma_id "
        "where l.strongs_number is not null and json_extract(w.enrichment, '$.lemma.status') = 'confirmed'"
    ):
        by_form[normalized][strongs] += 1

    query = (
        "select w.id, w.hebrew, w.english_gloss from hebrew_words w join passages p on p.id = w.passage_id "
        "join chapters c on c.id = p.chapter_id join books b on b.id = c.book_id "
        "where w.lemma_id is null and coalesce(json_extract(w.enrichment, '$.lemma.source'), '') != 'claude-lexical-review'"
    )
    params: tuple = ()
    if "--ids" in sys.argv:
        # Re-examine linked words (Phase 6): one word id per line in the given file.
        ids = [int(x) for x in open(sys.argv[sys.argv.index("--ids") + 1]).read().split()]
        query = ("select w.id, w.hebrew, w.english_gloss from hebrew_words w where w.id in (%s)" % ",".join(map(str, ids)))
    if book:
        query += " and b.slug = ?"
        params = (book,)
    forms = defaultdict(list)
    for wid, hebrew, gloss in db.execute(query, params):
        form = re.sub(r"[׃׀:.,;!?]+$", "", hebrew)
        forms[form].append((wid, gloss or ""))

    rows = []
    for form, words in forms.items():
        glosses = Counter(g for _, g in words)
        gw = set().union(*(gloss_words(g) for g in glosses))
        want = gloss_pos(glosses)
        scored = {}
        evidence = {}

        def score(strongs: str, base: int, cost: int) -> int:
            s = base + min(matches(gw, lemmas[strongs][2]), 2) - (cost > 2)
            if pos[strongs] == "A":
                s -= 1
            elif want and pos[strongs] != want:
                s -= 1
            return s

        for core, cost in cores(form):
            for strongs, n in by_form.get(core, {}).items():
                if strongs in lemmas:
                    s = score(strongs, 2, cost)
                    if s > scored.get(strongs, -9):
                        scored[strongs], evidence[strongs] = s, "form"
            for strongs in by_headword.get(core, ()):
                s = score(strongs, 1, cost)
                if s > scored.get(strongs, -9):
                    scored[strongs], evidence[strongs] = s, "head"
        # Ties go to the entry already used more often in this text.
        if gloss_mode and not scored:
            # No letter-stripping match: look for entries whose definition carries the gloss's key
            # word and whose consonants occur in order in the written form.
            word = LETTERS.sub("", form.split("\u05BE")[-1])
            for gword in gw:
                for strongs in by_def_word.get(gword, ()):
                    if root_in(by_strongs_norm[strongs], word):
                        s = 1 + min(matches(gw, lemmas[strongs][2]), 2)
                        if want and pos[strongs] != want:
                            s -= 1
                        if s > scored.get(strongs, -9):
                            scored[strongs], evidence[strongs] = s, "gloss"
        ranked = sorted(scored.items(), key=lambda kv: (-kv[1], -usage[kv[0]]))
        best = ranked[0] if ranked else (None, 0)
        tie = len(ranked) > 1 and ranked[1][1] == best[1]
        others = "; ".join(f"{s} {lemmas[s][0]} {lemmas[s][1][:30]!r} {v}" for s, v in ranked[1:4])
        rows.append((
            best[1], ("tie " if tie else "") + (evidence.get(best[0], "") if best[0] else ""), form, ",".join(str(w) for w, _ in words), " | ".join(f"{g} x{n}" for g, n in glosses.most_common(3)),
            best[0] or "", lemmas[best[0]][0] if best[0] else "", (lemmas[best[0]][1][:50] if best[0] else "").replace("\n", " ").replace("\t", " "),
            others.replace("\n", " ").replace("\t", " "),
        ))
    rows.sort(key=lambda r: (-r[0], -len(r[3].split(","))))
    with open(out_path, "w") as f:
        for r in rows:
            f.write("\t".join(str(x) for x in r) + "\n")
    dist = Counter(r[0] for r in rows)
    words_by = Counter()
    for r in rows:
        words_by[r[0]] += len(r[3].split(","))
    print(f"{len(rows)} forms, {sum(words_by.values())} words")
    for score in sorted(dist, reverse=True):
        print(f"  score {score}: {dist[score]} forms, {words_by[score]} words")


if __name__ == "__main__":
    main()
