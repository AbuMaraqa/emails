/**
 * Put content on the clipboard, each type as it is: `text/html` is what mail programs paste with its
 * images and layout. Answers whether it is really there, so the page never says "copied" for nothing.
 */
async function copy(items: Record<string, string>): Promise<boolean> {
    // The modern way exists on https (and localhost) only, and the browser may still refuse it.
    if (window.isSecureContext && typeof ClipboardItem !== 'undefined' && navigator.clipboard?.write) {
        try {
            await navigator.clipboard.write([new ClipboardItem(Object.fromEntries(Object.entries(items).map(([type, value]) => [type, new Blob([value], { type })])))]);

            return true;
        } catch {
            // Try the older way.
        }
    }

    return copyBySelection(items);
}

/**
 * The browser's own copy command, which works on plain http too. Something must be selected for it
 * to run; what is copied is written in its event, so the HTML never becomes part of this page.
 */
function copyBySelection(items: Record<string, string>): boolean {
    const selection = window.getSelection();
    const earlier = selection && selection.rangeCount > 0 ? selection.getRangeAt(0) : null;
    const marker = document.createElement('span');
    marker.textContent = '.';
    marker.style.cssText = 'position:fixed;top:0;opacity:0;user-select:text;-webkit-user-select:text;';
    document.body.append(marker);
    selection?.selectAllChildren(marker);

    let written = false;
    const write = (event: ClipboardEvent): void => {
        if (!event.clipboardData) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        for (const [type, value] of Object.entries(items)) event.clipboardData.setData(type, value);
        written = true;
    };

    document.addEventListener('copy', write, { capture: true });

    try {
        return document.execCommand('copy') && written;
    } catch {
        return false;
    } finally {
        document.removeEventListener('copy', write, { capture: true });
        marker.remove();
        selection?.removeAllRanges();
        if (earlier) selection?.addRange(earlier);
    }
}

export const copyHtml = (html: string, text: string): Promise<boolean> => copy({ 'text/html': html, 'text/plain': text });

export const copyText = (text: string): Promise<boolean> => copy({ 'text/plain': text });
