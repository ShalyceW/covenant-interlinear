"""Phase 6c of the lexicon plan in NOTES.md: audit links whose dictionary entry shares no word with the gloss.

  python3 -I scripts/lemma-audit.py list DB OUT.tsv
      One line per (written form, gloss, entry), most words first:
        form  gloss  words  strongs  headword  definition  word_ids  sample_reference
      Only unreviewed links (lemma.source is not claude-lexical-review, manual or editorial) to a
      Strong's entry whose definition shares no key word with the gloss are listed.

  python3 -I scripts/lemma-audit.py list DB OUT.tsv --proposed
      Phase 6d: every unreviewed link whose status is still "proposed", whether or not it matches the gloss.

  python3 -I scripts/lemma-audit.py apply DB LIST.tsv N DECISIONS.tsv OUTDIR
      Rows 1..N of LIST.tsv have been read. Every word in them is written to OUTDIR/links.tsv
      (scripture:lemma-import): its current entry unless DECISIONS.tsv says otherwise, so kept links
      become reviewed. Gloss corrections go to OUTDIR/glosses.tsv (scripture:gloss-import --revise).

DECISIONS.tsv lines (forms compared in NFC):
    form<TAB>gloss<TAB>current_strongs<TAB>new_strongs or "="<TAB>new gloss (optional)
"=" keeps the entry. new_strongs may also be "-" (unlink) or "name:Headword:English" /
"term:Headword:English" for Book of Mormon entries. A line with the form and gloss but "*" as
current_strongs applies whatever the current entry is.
"""

import importlib.util
import json
import os
import re
import sqlite3
import sys
import unicodedata
from collections import defaultdict

HERE = os.path.dirname(os.path.abspath(__file__))
_spec = importlib.util.spec_from_file_location("lemma_candidates", os.path.join(HERE, "lemma-candidates.py"))
lc = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(lc)

PROTECTED = ("claude-lexical-review", "manual", "editorial")


def nfc(text: str) -> str:
    return unicodedata.normalize("NFC", text)


def form_of(hebrew: str) -> str:
    return nfc(re.sub(r"[׃׀:.,;!?]+$", "", hebrew))


def list_rows(db_path: str, out_path: str, proposed: bool = False) -> None:
    db = sqlite3.connect(db_path)
    groups = defaultdict(list)
    meta = {}
    for wid, hebrew, gloss, strongs, headword, definition, alternates, source, ref, status in db.execute(
        "select w.id, w.hebrew, coalesce(w.english_gloss,''), l.strongs_number, l.hebrew, l.definition, "
        "l.alternate_definitions, coalesce(json_extract(w.enrichment,'$.lemma.source'),''), p.reference, "
        "coalesce(json_extract(w.enrichment,'$.lemma.status'),'') "
        "from hebrew_words w join lemmas l on l.id = w.lemma_id join passages p on p.id = w.passage_id "
        "where l.strongs_number is not null order by w.id"
    ):
        if source in PROTECTED:
            continue
        if proposed:
            if status != "proposed":
                continue
        else:
            gw = lc.gloss_words(gloss)
            if not gw or lc.matches(gw, lc.definition_words(definition or "", alternates)):
                continue
        key = (form_of(hebrew), gloss, strongs)
        groups[key].append((wid, ref))
        meta[key] = (headword, re.sub(r"\s+", " ", definition or "")[:60])
    rows = sorted(groups.items(), key=lambda kv: (-len(kv[1]), kv[0]))
    with open(out_path, "w") as f:
        for (form, gloss, strongs), words in rows:
            headword, definition = meta[(form, gloss, strongs)]
            f.write("\t".join([form, gloss, str(len(words)), strongs, headword, definition,
                               ",".join(str(w) for w, _ in words), words[0][1]]) + "\n")
    print(f"{len(rows)} combinations, {sum(len(w) for w in groups.values())} words")


def apply(db_path: str, list_path: str, n: int, decisions_path: str, out_dir: str) -> None:
    decisions = {}
    for line in open(decisions_path):
        if not line.strip() or line.startswith("#"):
            continue
        parts = line.rstrip("\n").split("\t")
        if len(parts) < 4:
            sys.exit(f"Malformed decision: {line!r}")
        decisions[(nfc(parts[0]), parts[1], parts[2])] = (parts[3], parts[4] if len(parts) > 4 else "")
    known = {s for (s,) in sqlite3.connect(db_path).execute("select strongs_number from lemmas where strongs_number is not null")}
    links, glosses, used = [], [], set()
    with open(list_path) as f:
        rows = [line.rstrip("\n").split("\t") for line in f][:n]
    for form, gloss, _, strongs, *_rest in rows:
        ids = _rest[2].split(",")
        key = (nfc(form), gloss, strongs)
        wild = (nfc(form), gloss, "*")
        target, new_gloss = decisions.get(key) or decisions.get(wild) or ("=", "")
        used.add(key if key in decisions else wild)
        target = strongs if target == "=" else target
        if target.startswith(("name:", "term:")):
            kind, headword, english = target.split(":", 2)
            line_for = lambda wid: f"{wid}\t{kind}\t{headword}\t{english}"
        else:
            if target != "-" and target not in known:
                sys.exit(f"Unknown Strong's number {target} for {form} {gloss}")
            line_for = lambda wid: f"{wid}\t{target}"
        links += [line_for(wid) for wid in ids]
        if new_gloss:
            glosses += [f"{wid}\t{new_gloss}" for wid in ids]
    unused = [k for k in decisions if k not in used]
    os.makedirs(out_dir, exist_ok=True)
    open(os.path.join(out_dir, "links.tsv"), "w").write("\n".join(links) + "\n")
    open(os.path.join(out_dir, "glosses.tsv"), "w").write("\n".join(glosses) + ("\n" if glosses else ""))
    print(f"{len(rows)} rows: {len(links)} links, {len(glosses)} gloss corrections")
    if unused:
        print(f"{len(unused)} decisions matched no row in 1..{n} (fine if they belong to a later batch):")
        for k in unused[:20]:
            print("   ", *k)


if __name__ == "__main__":
    if sys.argv[1] == "list":
        list_rows(sys.argv[2], sys.argv[3], "--proposed" in sys.argv)
    elif sys.argv[1] == "apply":
        apply(sys.argv[2], sys.argv[3], int(sys.argv[4]), sys.argv[5], sys.argv[6])
    else:
        sys.exit(__doc__)
