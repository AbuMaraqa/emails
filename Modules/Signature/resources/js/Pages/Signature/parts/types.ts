/** What AccountSignatures::of() sends for one mail account. */
export interface ReadySignature {
    locale: string;
    native: string;
    dir: 'rtl' | 'ltr';
    html: string;
}

/** `get` opens a page, `post` does it here (try again). */
export interface SignatureReason {
    text: string;
    action: { label: string; url: string; method: 'get' | 'post' } | null;
}

export interface AccountSignature {
    email: string;
    /** The default language first. With none, `reason` says why; with some, that they are not up to date. */
    signatures: ReadySignature[];
    reason: SignatureReason | null;
    /** False on a copy of the site on someone's computer: nobody else can load the images. */
    images_public: boolean;
}
