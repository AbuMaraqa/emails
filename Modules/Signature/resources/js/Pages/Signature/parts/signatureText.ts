/** The signature as plain text, a line for each row: for a place that takes no formatting. */
export function signatureText(html: string): string {
    return [...new DOMParser().parseFromString(html, 'text/html').querySelectorAll('td')]
        .filter((cell) => !cell.querySelector('table'))
        .map((cell) => (cell.textContent ?? '').replace(/[\s‎‏◆]+/g, ' ').trim())
        .filter(Boolean)
        .join('\n');
}
