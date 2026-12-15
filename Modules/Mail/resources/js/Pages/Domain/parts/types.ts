export type DnsRecordKey = 'mx' | 'spf' | 'dkim' | 'dmarc';

/** What one record looked like in a check; the message is already in the user's language. */
export interface DnsRecordResult {
    ok: boolean;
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

/** Which records were right in a check, for the badges. */
export type DnsHealth = Record<DnsRecordKey, boolean>;
