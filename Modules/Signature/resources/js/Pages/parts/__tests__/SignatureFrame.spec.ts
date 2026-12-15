import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import { signatureHeight } from '../signatureHeight';
import SignatureFrame from '../SignatureFrame.vue';

const row = (text: string) => `<tr><td style="padding:2px 0;font-size:13px;line-height:20px;">${text}</td></tr>`;

describe('SignatureFrame', () => {
    it('shows the signature in a frame that runs nothing and reaches nothing', () => {
        const frame = mount(SignatureFrame, { props: { html: '<table dir="rtl"></table>', dir: 'rtl' } }).get('iframe');

        expect(frame.attributes('sandbox')).toBe('');
        expect(frame.attributes('srcdoc')).toContain('<body dir="rtl"');
        expect(frame.attributes('srcdoc')).toContain('background:#ffffff');
    });

    it('turns dark only when asked', () => {
        const frame = mount(SignatureFrame, { props: { html: '<table></table>', dir: 'rtl', dark: true } }).get('iframe');

        expect(frame.attributes('srcdoc')).not.toContain('background:#ffffff');
    });
});

describe('signatureHeight', () => {
    it('adds up rows, images and wrapped lines', () => {
        const rows = (count: number) => `<table>${row('نص').repeat(count)}</table>`;

        expect(signatureHeight(rows(10), 600) - signatureHeight(rows(5), 600)).toBeGreaterThanOrEqual(5 * 24);
        expect(signatureHeight(`<table><tr><td><img width="88" height="200"></td><td><table>${row('نص')}</table></td></tr></table>`, 600)).toBeGreaterThanOrEqual(200);
        // A long note takes more lines on a phone.
        const note = `<table>${row('كلمة '.repeat(60))}</table>`;
        expect(signatureHeight(note, 330)).toBeGreaterThan(signatureHeight(note, 600));
    });
});
