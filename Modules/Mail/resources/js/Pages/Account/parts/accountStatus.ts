/** AccountStatus: 0 pending, 1 active, 2 suspended, 9 deleted on the server. */
export const ACCOUNT_PENDING = 0;
export const ACCOUNT_ACTIVE = 1;
export const ACCOUNT_SUSPENDED = 2;
export const ACCOUNT_DELETED_ON_SERVER = 9;

export function accountStatusTone(status: number): 'success' | 'neutral' | 'warning' | 'danger' {
    if (status === ACCOUNT_ACTIVE) {
        return 'success';
    }

    if (status === ACCOUNT_SUSPENDED) {
        return 'warning';
    }

    return status === ACCOUNT_DELETED_ON_SERVER ? 'danger' : 'neutral';
}
