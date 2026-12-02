"""Phase 3 of the lexicon plan in NOTES.md: link words glossed as Book of Mormon names.

Usage: python3 -I scripts/lemma-names.py database/database.sqlite OUT.tsv DEFERRED.tsv
Writes scripture:lemma-import lines to OUT.tsv. DEFERRED.tsv counts the words left for review:
"shared" names that the Hebrew Bible lexicon also has (decide each occurrence: Bible person or
Book of Mormon person) and "compound" construct phrases such as בְּנֵי־לָמָן (link to the head word).
Re-running is safe: words already on their name's entry are skipped.
"""
import sqlite3,sys,re,unicodedata,json
from collections import defaultdict,Counter
db=sqlite3.connect(sys.argv[1]); out=sys.argv[2]; deferred=sys.argv[3]
TITLES={'Messiah','Father','Lord','LORD','God','Creator','Redeemer','Savior','Maker','Spirit','Only-Begotten','Beloved','Shepherd',
 'Comforter','Lamb','Most-High','Everlasting-Father','Satan','Gentiles','Jews','Christians','Son','He','His','Him','You','Your',
 'I','O','Holy','Mighty','God-gracious','Lucifer','Jesus','Christ','Almighty'}
# Unlinked Bible people and places in Bible contexts (checked in context).
BIBLE={'Jerusalem':'H3389','Eve':'H2332','Jordan':'H3383','David':'H1732','Solomon':'H8010','Jeremiah':'H3414',
 'Carchemish':'H3751','Samaria':'H8111','Shinar':'H8152','Hamath':'H2574'}
# Capitalized glosses that are not Book of Mormon names: Bible nations and places already on
# their entries, titles and common words (Phase 4), and New Testament names (decide later).
EXCLUDE={'Assyrian','Calno','Chaldeans','Egyptians','Medes','Philistines','Syrians','Sinim','Ramath','Maher','Shear','Immanu',
 'Counselor','Wonderful','I-Am','Holy-One','Only-One',"LORD's",'King','Red','Sea','Desolation','Aleph','Tav','Bountiful',
 'Mary','John','Nazareth','Aiath'}
# Headwords the bare-form rule gets wrong.
HEADWORDS={'Gazelem':'גַּזֶּלֶם'}
FUNC={'and','to','for','in','with','by','on','from','than','like','as','the','about','against','upon','into','among',
 'before','between','or','unto','at','over','concerning','toward','through','after','under','O'}
PARTICLES={'את','ואת','עם','ועם','אל','ואל','על','ועל','מן','ומן'}
LETTER={'and':'ו','the':'ה','to':'ל','for':'ל','unto':'ל','in':'ב','with':'ב','by':'ב','on':'ב','against':'ב','upon':'ב','into':'ב','among':'ב','at':'ב','through':'ב','from':'מ','than':'מ','like':'כ','as':'כ'}
def clean(h): return re.sub(r'[׃׀:.,;!?]+$','',h)
def norm(h): return re.sub(r'[^א-ת]','',h)
def strip(h,prefixes):
    s=h
    for p in prefixes:
        exp=LETTER.get(p)
        if not exp: continue
        if s and s[0]==exp:
            i=1
            while i<len(s) and unicodedata.category(s[i])=='Mn': i+=1
            s=s[i:]
        elif p=='the': continue
        else: break
    if len(s)>1 and s[1]=='ּ' and s[0] not in 'בגדכפת': s=s[0]+s[2:]
    return s
# Names that the Hebrew Bible lexicon also has: these need a per-occurrence decision.
shared=set()
for (alts,) in db.execute("select alternate_definitions from lemmas where alternate_definitions is not null"):
    for a in json.loads(alts):
        g=a.get('gloss','')
        if re.match(r'^[A-Z][a-z]+$',g): shared.add(g)
db.create_function('regexp',2,lambda p,s: s is not None and re.search(p,s) is not None)
rows=db.execute("""select w.id,w.hebrew,w.english_gloss,w.lemma_id,l.strongs_number,l.source_reference,l.definition,
  json_extract(w.enrichment,'$.lemma.source'),p.reference from hebrew_words w left join lemmas l on l.id=w.lemma_id join passages p on p.id=w.passage_id
  where w.english_gloss regexp '[A-Z]'""").fetchall()
items=[]; defer=Counter(); bare=defaultdict(Counter)
for i,h,g,lid,s,src,d,lsrc,ref in rows:
    parts=g.split('-')
    k=0
    while k<len(parts) and parts[k] in FUNC: k+=1
    name='-'.join(parts[k:])
    if not re.match(r"^[A-Z][A-Za-z']*(-[A-Z][A-Za-z']*)*$",name) or name in TITLES: continue
    # Editorial links, and words already decided in review (see NOTES.md Decisions), are left alone.
    if lsrc in ('manual','editorial','claude-lexical-review'): continue
    h=clean(h); comps=h.split('־')
    while len(comps)>1 and norm(comps[0]) in PARTICLES: comps=comps[1:]
    if len(comps)>1: defer[('compound',name)]+=1; continue
    core=strip(comps[0],parts[:k])
    if k==0 and len(h.split('־'))==1: bare[name][core]+=1
    items.append((i,lid,s,src,d,name,core,ref))
lines=[]; summary=defaultdict(Counter)
for i,lid,s,src,d,name,core,ref in items:
    if name in EXCLUDE: continue
    if name in BIBLE:
        if s!=BIBLE[name]: lines.append(f'{i}\t{BIBLE[name]}'); summary[name][BIBLE[name]]+=1
        continue
    elif name in shared:
        defer[('shared',name)]+=1; continue
    if s is None and src in ('covenant-proper-name://','local-config://hebrew.local_lemmas') and d in (name, f'Proper name (Book of Mormon): {name}'):
        continue  # already on this name's entry
    head=HEADWORDS.get(name) or (bare[name].most_common(1)[0][0] if bare[name] else core)
    lines.append(f'{i}\tname\t{head}\t{name}'); summary[name][('was '+(s or ('-' if lid is None else 'name')))]+=1
open(out,'w').write('\n'.join(lines)+'\n')
open(deferred,'w').write('\n'.join(f'{n}\t{k}\t{name}' for (k,name),n in defer.most_common())+'\n')
print(len(lines),'words to link;',sum(defer.values()),'deferred')
for name,c in sorted(summary.items()): print(name, bare[name].most_common(1)[0][0] if bare[name] else '(derived)', dict(c))
