import type { Component } from 'vue';

import ActivityIcon from '~icons/solar/history-bold-duotone';
import BoxIcon from '~icons/solar/box-bold-duotone';
import CompaniesIcon from '~icons/solar/buildings-2-bold-duotone';
import DepartmentsIcon from '~icons/solar/structure-bold-duotone';
import DomainsIcon from '~icons/solar/global-bold-duotone';
import EmployeesIcon from '~icons/solar/users-group-two-rounded-bold-duotone';
import HomeIcon from '~icons/solar/home-2-bold-duotone';
import MailIcon from '~icons/solar/letter-bold-duotone';
import MailboxesIcon from '~icons/solar/mailbox-bold-duotone';
import ProfileRequestsIcon from '~icons/solar/user-check-rounded-bold-duotone';
import RolesIcon from '~icons/solar/shield-user-bold-duotone';
import SettingsIcon from '~icons/solar/settings-bold-duotone';
import SignaturesIcon from '~icons/solar/pen-new-square-bold-duotone';
import SignatureTemplatesIcon from '~icons/solar/palette-round-bold-duotone';
import UsersIcon from '~icons/solar/users-group-rounded-bold-duotone';

/** Sidebar providers name their icon with one of these keys. Duotone, as in the old panel. */
export const navIcons: Record<string, Component> = {
    home: HomeIcon,
    companies: CompaniesIcon,
    departments: DepartmentsIcon,
    domains: DomainsIcon,
    employees: EmployeesIcon,
    mail: MailIcon,
    mailboxes: MailboxesIcon,
    'profile-requests': ProfileRequestsIcon,
    signatures: SignaturesIcon,
    'signature-templates': SignatureTemplatesIcon,
    users: UsersIcon,
    roles: RolesIcon,
    settings: SettingsIcon,
    activity: ActivityIcon,
};

export const fallbackNavIcon = BoxIcon;

export interface NavEntry {
    type: 'item' | 'group';
    title: string;
    icon: string;
    route?: string;
    children?: NavEntry[];
    /** The heading the entry sits under ("Directory"); entries of one section come together. */
    section?: string | null;
}
