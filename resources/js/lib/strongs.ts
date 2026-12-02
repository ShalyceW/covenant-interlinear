// Strong's numbers as Blue Letter Bible knows them. STEPBible's extended numbers
// (H3925G, H1004b, H0591) map to their base number; its prefix entries (H9001+)
// and Book of Mormon entries have no Blue Letter Bible page.
const LAST = { H: 8674, G: 5624 } as const;

export interface StrongsPage {
    number: string;
    url: string;
}

export function strongsPage(code: string): StrongsPage | null {
    const match = /^([HG])0*(\d{1,5})[A-Za-z]?$/i.exec(code.trim());
    if (!match) return null;
    const letter = match[1].toUpperCase() as 'H' | 'G';
    const value = Number(match[2]);
    if (value < 1 || value > LAST[letter]) return null;
    const number = `${letter}${value}`;
    const text = letter === 'H' ? 'wlc' : 'tr';

    return {
        number,
        url: `https://www.blueletterbible.org/lexicon/${number.toLowerCase()}/kjv/${text}/0-1/`,
    };
}

export interface StrongsSegment {
    text: string;
    code?: string;
}

// Splits text such as 'Aramaic equivalent: shum (שֻׁם "name" H8036)' so the
// Strong's references can be rendered as links.
export function strongsSegments(text: string): StrongsSegment[] {
    const segments: StrongsSegment[] = [];
    let last = 0;
    for (const match of text.matchAll(/\b[HG]\d{1,5}[A-Za-z]?\b/g)) {
        if (!strongsPage(match[0])) continue;
        const start = match.index ?? 0;
        if (start > last) segments.push({ text: text.slice(last, start) });
        segments.push({ text: match[0], code: match[0] });
        last = start + match[0].length;
    }
    if (last < text.length) segments.push({ text: text.slice(last) });

    return segments;
}
