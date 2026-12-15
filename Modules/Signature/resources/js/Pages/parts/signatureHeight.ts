/** The room around the signature inside its frame, in pixels. */
export const FRAME_PADDING = 16;

const px = (value: string, fallback = 0): number => Number.parseFloat(value) || fallback;

/** The size written on an image: one that is not drawn yet has no other. */
const size = (image: HTMLImageElement, side: 'width' | 'height'): number => px(image.getAttribute(side) ?? '');

/** The lines a text takes: letters are counted a little wide, so the answer is rather too tall. */
function textHeight(cell: HTMLTableCellElement, width: number): number {
    const text = (cell.textContent ?? '').replace(/\s+/g, ' ').trim();
    if (!text) return 0;

    const letter = px(cell.style.fontSize, 13) * 0.6;
    const lines = Math.ceil((text.length * letter) / Math.max(width, 40)) + cell.querySelectorAll('br').length;

    return lines * px(cell.style.lineHeight, 20);
}

function tableHeight(table: HTMLTableElement, width: number): number {
    return [...table.rows].reduce((total, row) => {
        const cells = [...row.cells];
        const images = cells.map((cell) => (cell.querySelector('table') ? null : cell.querySelector('img')));
        const left = width - images.reduce((sum, image) => sum + (image ? size(image, 'width') + FRAME_PADDING : 0), 0);

        return (
            total +
            Math.max(
                0,
                ...cells.map((cell, index) => {
                    const inner = [...cell.children].filter((child): child is HTMLTableElement => child.tagName === 'TABLE');
                    const content = inner.length ? inner.reduce((sum, child) => sum + tableHeight(child, left), 0) : images[index] ? size(images[index], 'height') : textHeight(cell, left);

                    return px(cell.style.paddingTop) + px(cell.style.paddingBottom) + content;
                }),
            )
        );
    }, 0);
}

/**
 * How tall a frame must be to show a signature whole at this width. A sandboxed frame cannot be
 * measured from outside, so the rows are added up from the signature's own HTML, in a document that
 * is never shown: nothing in it runs or loads. Rather too tall than too short; the frame scrolls
 * if the sum is ever wrong.
 */
export function signatureHeight(html: string, width: number): number {
    const tables = [...new DOMParser().parseFromString(html, 'text/html').body.children].filter((child): child is HTMLTableElement => child.tagName === 'TABLE');
    const content = tables.reduce((sum, table) => sum + tableHeight(table, width - FRAME_PADDING * 2), 0);

    return Math.ceil(content + FRAME_PADDING * 2 + 16);
}
