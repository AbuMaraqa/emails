/** DomainStatus: 0 waiting for a check, 1 verified, 2 needs attention, 3 inactive. */
export const DOMAIN_PENDING = 0;
export const DOMAIN_VERIFIED = 1;
export const DOMAIN_PROBLEM = 2;
export const DOMAIN_INACTIVE = 3;

export function domainStatusTone(status: number): 'success' | 'neutral' | 'warning' | 'danger' {
    if (status === DOMAIN_VERIFIED) {
        return 'success';
    }

    if (status === DOMAIN_PROBLEM) {
        return 'danger';
    }

    return status === DOMAIN_INACTIVE ? 'warning' : 'neutral';
}
