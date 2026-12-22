// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Terms from './Terms.vue';

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
}));

const open = (props: Record<string, unknown>) =>
    mount(Terms, {
        props: {
            agreement: {
                title: 'Nutzungsbedingungen',
                version: 2,
                draft: 'Entwurf – rechtliche Prüfung ausstehend',
                html: '<h2>1. Zweck</h2>',
            },
            signedIn: true,
            acceptedAt: null,
            newVersion: false,
            ...props,
        },
        global: {
            plugins: [i18n],
            stubs: {
                Link: { template: '<a><slot /></a>' },
                Form: {
                    template:
                        '<form><slot :errors="{}" :processing="false" /></form>',
                },
            },
        },
    });

describe('the Nutzungsbedingungen', () => {
    it('ask a signed-in user to accept this version', () => {
        const page = open({});
        expect(page.find('[data-test="accept-terms"]').exists()).toBe(true);
        expect(
            page.find<HTMLInputElement>('input[name="version"]').element.value,
        ).toBe('2');
        expect(page.text()).toContain('Version 2');
    });

    it('say when there is a new version', () => {
        expect(open({ newVersion: true }).text()).toContain('neue Fassung');
    });

    it('show when they were accepted, and nothing to accept for guests', () => {
        expect(
            open({ acceptedAt: '2026-12-12T10:00:00+01:00' })
                .find('[data-test="terms-accepted"]')
                .text(),
        ).toContain('12.12.2026');
        const guest = open({ signedIn: false });
        expect(guest.find('[data-test="accept-terms"]').exists()).toBe(false);
        expect(guest.text()).toContain('Zur Anmeldung');
    });
});
