// Passages suggested for a description typed in place of a reference (§4.4).

export type VerseRange = {
    book: number;
    chapter: number;
    from: number;
    to: number;
};

export type FoundPassage = {
    label: string;
    why: string;
    ranges: VerseRange[];
    /** Null when the text couldn't be fetched. */
    verses: { chapter: number; number: number; text: string }[] | null;
    verse_count: number;
    in_library: boolean;
};

export type Found = {
    status: 'found' | 'none' | 'failed' | 'limited';
    message: string | null;
    passages: FoundPassage[];
};

// Ticked at first, unless they're already in the library.
export function initiallyTicked(passages: FoundPassage[]): number[] {
    return passages.flatMap((passage, index) =>
        passage.in_library ? [] : [index],
    );
}

// What the ticked passages add, for the button and the request.
export function selection(passages: FoundPassage[], ticked: number[]) {
    const chosen = passages.filter((_, index) => ticked.includes(index));
    const verses = chosen.reduce((total, p) => total + p.verse_count, 0);

    return {
        ranges: chosen.flatMap((passage) => passage.ranges),
        passages: chosen.length,
        verses,
        label:
            chosen.length === 0
                ? 'Add'
                : `Add ${chosen.length} ${chosen.length === 1 ? 'passage' : 'passages'} (${verses} ${verses === 1 ? 'verse' : 'verses'})`,
    };
}
