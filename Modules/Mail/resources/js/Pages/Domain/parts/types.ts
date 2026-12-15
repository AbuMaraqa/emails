export type DnsRecordKey = 'mx' | 'spf' | 'dkim' | 'dmarc';

/** What one record looked like in a check; the message is already in the user's language. */
export interface DnsRecordResult {
    /** Null: the record could not be looked up. */
    ok: boolean | null;
    host: string | null;
    records: string[];
    message: string;
}

export interface DnsCheckDetails {
    mx_ok: boolean;
    spf_ok: boolean;
    dkim_ok: boolean;
    dmarc_ok: boolean;
    connect_ok: boolean | null;
    checked_at: string | null;
    records: Record<DnsRecordKey, DnsRecordResult>;
}

/** Which records were right in a check, for the badges; null when one could not be looked up. */
export type DnsHealth = Record<DnsRecordKey, boolean | null>;
