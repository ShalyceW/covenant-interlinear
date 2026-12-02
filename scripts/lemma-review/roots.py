"""Turn "written form<TAB>root" lines into overrides.tsv lines.

Usage: python3 -I scripts/lemma-review/roots.py database/database.sqlite CANDIDATES.tsv ROOTS.tsv >> scripts/lemma-review/overrides.tsv

ROOTS.tsv lines: the written form, a tab, then either a Strong's number (H1234, G1234) or the root/headword
in consonants (טבל). A root resolves to the dictionary entry with those letters, preferring a verb when the
form's gloss reads like a verb (and a noun otherwise), then the entry this text already uses most.
Roots that resolve to nothing are reported on stderr and left out.
"""
import re
import sqlite3
import sys
import unicodedata
from collections import Counter

db = sqlite3.connect(sys.argv[1])
glosses = {}
for line in open(sys.argv[2]):
    r = line.rstrip("\n").split("\t")
    glosses[unicodedata.normalize("NFC", r[2])] = r[4]
usage = Counter(s for (s,) in db.execute(
    "select l.strongs_number from hebrew_words w join lemmas l on l.id = w.lemma_id where l.strongs_number is not null"))
entries = {}
for strongs, normalized, morph in db.execute(
        "select strongs_number, normalized, lexicon_morphology from lemmas where strongs_number glob 'H*'"):
    if (morph or "").startswith("N:") or (morph or "").startswith("A:"):
        continue
    entries.setdefault(normalized, []).append((strongs, (morph or "").endswith(":V")))
VERB = re.compile(r"(^|-)(I|you|he|she|it|we|they|let)-|^(and-)?to-[a-z]+$|!|ing\b|(^|-)(was|were|is|are|be|been)-")
for line in open(sys.argv[3]):
    if not line.strip():
        continue
    form, target = line.rstrip("\n").split("\t")
    if re.match(r"^[HG]\d", target) or target == "-":
        print(f"{form}\t{target}")
        continue
    options = entries.get(re.sub(r"[^א-ת]", "", target), [])
    if not options:
        print(f"no entry for {target} ({form})", file=sys.stderr)
        continue
    want_verb = bool(VERB.search(glosses.get(unicodedata.normalize("NFC", form), "")))
    best = sorted(options, key=lambda o: (o[1] != want_verb, -usage[o[0]]))[0][0]
    print(f"{form}\t{best}")
