import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { copyHtml, copyText } from '../copyHtml';

const html = '<table dir="rtl"><tr><td><img src="https://mail.test/photo.png" width="88" height="88" alt=""></td><td>سامر</td></tr></table>';

/** What a paste would get: the types and the text of each. */
class FakeClipboardItem {
    constructor(public items: Record<string, Blob>) {}
}

/** The browser's own copy, as it works on a plain http page: whoever listens fills the clipboard. */
function browserCopy(works = true): Record<string, string> {
    const clipboard: Record<string, string> = {};
    document.execCommand = vi.fn(() => {
        if (!works) return false;
        const event = new Event('copy', { bubbles: true, cancelable: true }) as Event & { clipboardData: unknown };
        event.clipboardData = { setData: (type: string, value: string) => (clipboard[type] = value) };
        document.dispatchEvent(event);

        return true;
    });

    return clipboard;
}

describe('copying a signature', () => {
    const write = vi.fn();
    const secure = (value: boolean) => vi.stubGlobal('isSecureContext', value);

    beforeEach(() => {
        write.mockReset().mockResolvedValue(undefined);
        vi.stubGlobal('ClipboardItem', FakeClipboardItem);
        Object.defineProperty(navigator, 'clipboard', { value: { write, writeText: vi.fn() }, configurable: true });
        secure(true);
    });

    afterEach(() => vi.unstubAllGlobals());

    it('puts real HTML and a plain text on the clipboard', async () => {
        expect(await copyHtml(html, 'سامر')).toBe(true);

        const { items } = write.mock.calls[0][0][0] as FakeClipboardItem;
        expect(Object.keys(items)).toEqual(['text/html', 'text/plain']);
        expect(items['text/html'].type).toBe('text/html');
        expect(await items['text/html'].text()).toBe(html);
        expect(await items['text/plain'].text()).toBe('سامر');
    });

    it('falls back to the browser copy on a page without https', async () => {
        secure(false);
        const clipboard = browserCopy();

        expect(await copyHtml(html, 'سامر')).toBe(true);
        expect(write).not.toHaveBeenCalled();
        expect(clipboard).toEqual({ 'text/html': html, 'text/plain': 'سامر' });
        // Nothing of it stays on the page.
        expect(document.body.innerHTML).toBe('');
    });

    it('falls back when the browser refuses the first way', async () => {
        write.mockRejectedValue(new DOMException('', 'NotAllowedError'));
        const clipboard = browserCopy();

        expect(await copyHtml(html, 'سامر')).toBe(true);
        expect(clipboard['text/html']).toBe(html);
    });

    it('never says it worked when it did not', async () => {
        write.mockRejectedValue(new DOMException('', 'NotAllowedError'));
        browserCopy(false);
        expect(await copyHtml(html, 'سامر')).toBe(false);

        // The command may claim success while nothing was copied.
        document.execCommand = vi.fn(() => true);
        expect(await copyHtml(html, 'سامر')).toBe(false);
    });

    it('copies the code as text only', async () => {
        secure(false);
        const clipboard = browserCopy();

        expect(await copyText(html)).toBe(true);
        expect(clipboard).toEqual({ 'text/plain': html });
    });
});
