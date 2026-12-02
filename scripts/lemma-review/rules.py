import re
L=lambda h: re.sub(r'[^א-ת]','',h)
def rule(form, gloss, strongs):
    """General corrections found while reviewing (noun/verb or adjective picks from one root)."""
    n=L(form)
    if strongs=='H7563' and 'wicked' in gloss and 'wicked-' not in gloss and not gloss.endswith('wicked'):
        return 'H7564' if ('רשעת' in n or n.endswith('רשעה')) else 'H7562'
    if strongs=='H310' and re.search(r'\bothers?\b', gloss): return 'H312'
    if strongs=='H2449' and 'wisdom' in gloss: return 'H2451'
    if strongs=='H3045' and re.search(r'knowledge', gloss): return 'H1847'
    if strongs.startswith('H6887') and 'narrow' in gloss: return 'H6862a'
    if strongs=='H853' and re.search(r'\bsigns?\b', gloss): return 'H226'
    if strongs=='H7451a' and re.search(r'wickedness|evil-deeds|calamit|disaster|trouble|hardship|sorrow|misfortune', gloss): return 'H7451b'
    return strongs
