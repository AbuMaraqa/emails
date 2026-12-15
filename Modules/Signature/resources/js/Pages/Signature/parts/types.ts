/** What AccountSignatures::of() sends for one mail account. */
export interface ReadySignature {
    locale: string;
    native: string;
    dir: 'rtl' | 'ltr';
    html: string;
}

export interface AccountSignature {
    email: string;
    /** The default language first; empty when there is none, and `reason` says why. */
    signatures: ReadySignature[];
    reason: { text: string; action: { label: string; url: string } | null } | null;
    /** False on a copy of the site on someone's computer: nobody else can load the images. */
    images_public: boolean;
}
