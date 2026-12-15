import { usePage } from '@inertiajs/vue3';

export interface OpenedCompany {
    id: number;
    name: string;
}

/**
 * The company this page was opened for (null: "All companies"), read once in setup. The session
 * holds the current company for every tab, so a page that writes into it sends this id as
 * `company_id`: the server refuses it when another tab has switched company since
 * (CurrentCompany::confirm). Not reactive on purpose: the page keeps the company it showed.
 */
export function openedCompany(): OpenedCompany | null {
    const company = usePage().props.currentCompany as OpenedCompany | null | undefined;

    return company ? { id: company.id, name: company.name } : null;
}
