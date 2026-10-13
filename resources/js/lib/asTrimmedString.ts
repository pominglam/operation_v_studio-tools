/** Safe trim for form refs that Vue number inputs may coerce to a number. */
export function asTrimmedString(value: unknown): string {
    if (value === null || value === undefined) {
        return '';
    }

    return String(value).trim();
}
