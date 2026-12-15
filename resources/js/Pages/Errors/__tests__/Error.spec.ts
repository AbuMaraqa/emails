import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { page, router } from '@/test/setup';

import ErrorPage from '../Error.vue';

const props = page.props as Record<string, unknown> & { ziggy: { routes: Record<string, unknown> } };

describe('Error page', () => {
    beforeEach(() => {
        router.post.mockClear();
        props.ziggy.routes.logout = { uri: 'logout', methods: ['POST'] };
    });

    afterEach(() => {
        delete props.auth;
        delete props.ziggy.routes.logout;
    });

    it('lets a signed-in user sign out, so an employee is not stuck on 403', async () => {
        props.auth = { user: { id: 7, name: 'Employee' } };

        const wrapper = mount(ErrorPage, { props: { status: 403, home: '/' } });
        const button = wrapper.findAll('button').find((b) => b.text() === 'Sign Out');

        expect(button).toBeDefined();
        await button!.trigger('click');
        expect(router.post).toHaveBeenCalledWith('http://localhost/logout');
    });

    it('shows why when the server says so', () => {
        props.auth = { user: { id: 7, name: 'Employee' } };

        expect(mount(ErrorPage, { props: { status: 403, message: 'Your company is suspended.' } }).text()).toContain('Your company is suspended.');
    });

    it('offers no sign out to a guest', () => {
        props.auth = { user: null };

        const wrapper = mount(ErrorPage, { props: { status: 404, home: '/' } });

        expect(wrapper.findAll('button').some((b) => b.text() === 'Sign Out')).toBe(false);
    });
});
