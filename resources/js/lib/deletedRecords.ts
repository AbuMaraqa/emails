import { t } from '@/lib/i18n';
import type { TableFilter, TablePayload } from '@/types/table';

/** The filter that shows a list's deleted records, to restore one (AdminFilter::deleted on the server). */
export function deletedFilter(): TableFilter {
    return { key: 'deleted', label: t('Records'), options: [{ value: 1, label: t('Deleted only') }], emptyLabel: t('Not deleted') };
}

export function showsDeleted(table: TablePayload<unknown>): boolean {
    return String(table.query.filter.deleted ?? '') === '1';
}
