"""Turn reviewed candidate lines into scripture:lemma-import lines.

Usage: python3 -I scripts/lemma-review/merge.py database/database.sqlite CANDIDATES.tsv \
         scripts/lemma-review/overrides.tsv scripts/lemma-review/rules.py OUT.tsv

CANDIDATES.tsv is (part of) the output of scripts/lemma-candidates.py, reviewed by reading it.
overrides.tsv: "written form<TAB>Strong's" corrections found in review ("-" skips the form).
rules.py: general corrections (a noun/verb or adjective picked from the right root).
It stops on nothing; it reports Strong's numbers that are not in the dictionary, which
scripture:lemma-import would refuse.
"""
import sys,sqlite3,importlib.util,unicodedata
nfc=lambda t: unicodedata.normalize('NFC', t)
spec=importlib.util.spec_from_file_location('rules',sys.argv[4]); rules=importlib.util.module_from_spec(spec); spec.loader.exec_module(rules)
db=sqlite3.connect(sys.argv[1])
known={s for (s,) in db.execute("select strongs_number from lemmas where strongs_number is not null")}
# Forms are compared in NFC: typed Hebrew often orders its vowel marks differently.
over={nfc(f): v for f, v in (l.rstrip('\n').split('\t') for l in open(sys.argv[3]) if l.strip())}
out=[];changed=0;missing=set();forms=0
for l in open(sys.argv[2]):
    r=l.rstrip('\n').split('\t')
    form,ids,glosses,best=r[2],r[3],r[4],r[5]
    s=over.get(nfc(form)) or (rules.rule(form,glosses,best) if best else None)
    if not s: continue
    if s=='-': continue
    if s!=best: changed+=1
    if s not in known: missing.add(s)
    forms+=1
    for i in ids.split(','): out.append(f"{i}\t{s}")
open(sys.argv[5],'w').write('\n'.join(out)+'\n')
unused=set(over)-{nfc(l.split('\t')[2]) for l in open(sys.argv[2])}
print(forms,'forms',len(out),'words; corrected',changed,'; unknown strongs:',missing or 'none','; overrides not in this file:',len(unused))
