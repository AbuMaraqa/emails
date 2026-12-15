import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import AccountFields from '../AccountFields.vue';

/** AccountType: 1 personal, 2 shared, 3 alias. */
const typeOptions = [1, 2, 3].map((value) => ({ value, label: `type ${value}` }));

describe('AccountFields', () => {
    it('says which signature each type gets', async () => {
        const form = reactive({ local_part: '', domain_id: null, employee_id: null, type: 1, status: 1, quota_mb: null, signature_locales: ['ar'], default_signature_locale: 'ar', errors: {} });
        const wrapper = mount(AccountFields, {
            props: { form: form as never, domainOptions: [], employeeOptions: [], typeOptions, statusOptions: [], maxQuotaMb: 1, locales: [{ code: 'ar', native: 'العربية' }] },
        });
        const employee = 'Its signature shows the employee\'s details. Without an employee, the company\'s.';
        const company = 'Its signature shows the company\'s details only, whoever is responsible for it.';

        expect(wrapper.text()).toContain(employee);

        form.type = 2;
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain(company);
        expect(wrapper.text()).not.toContain(employee);

        form.type = 3;
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain(employee);
    });
});
