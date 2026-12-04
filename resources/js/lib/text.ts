// Splits text into the characters people see, so an emoji made of several
// code points (a family, a flag, a skin tone) is never cut in half.
const characterSegmenter = new Intl.Segmenter(undefined, {
    granularity: 'grapheme',
});

/**
 * Text on one line, cut to at most `maxCharacters` characters with "…" when
 * it is longer.
 */
export function shorten(text: string, maxCharacters: number): string {
    const oneLine = text.replace(/\s+/g, ' ').trim();
    const characters = Array.from(
        characterSegmenter.segment(oneLine),
        (part) => part.segment,
    );

    if (characters.length <= maxCharacters) {
        return oneLine;
    }

    return `${characters
        .slice(0, maxCharacters - 1)
        .join('')
        .trimEnd()}…`;
}
