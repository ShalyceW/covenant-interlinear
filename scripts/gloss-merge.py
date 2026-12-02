"""Merge export suggestions with hand overrides into an import TSV.

usage: python3 -I merge.py export.txt overrides.txt > out.tsv
- every [id]heb~sugg becomes id<TAB>sugg unless overridden
- override lines are "id gloss"; "id ~" takes that word's ~suggestion
- reports [id] words left without any gloss on stderr
"""
import re, sys

export, overrides = sys.argv[1], sys.argv[2]
text = open(export, encoding="utf-8").read()
need, sugg = set(), {}
for m in re.finditer(r"\[(\d+)\][^\s~]*(?:~(\S+))?", text):
    need.add(m.group(1))
    if m.group(2):
        sugg[m.group(1)] = m.group(2)
for m in re.finditer(r"<(\d+)>[^\s]*?~(\S+)", text):
    sugg[m.group(1)] = m.group(2)

out = {i: sugg[i] for i in need if i in sugg}
for line in open(overrides, encoding="utf-8"):
    line = line.strip()
    if not line:
        continue
    wid, gloss = line.split(" ", 1)
    if gloss == "~":
        if wid not in sugg:
            sys.exit(f"no suggestion for {wid}")
        gloss = sugg[wid]
    out[wid] = gloss
missing = sorted(need - out.keys(), key=int)
if missing:
    print("MISSING:", " ".join(missing), file=sys.stderr)
for wid in sorted(out, key=int):
    print(f"{wid}\t{out[wid]}")
