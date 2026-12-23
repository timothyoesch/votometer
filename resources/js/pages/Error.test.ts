// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import Error from './Error.vue';

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
}));

const open = (status: number) =>
    mount(Error, { props: { status }, global: { plugins: [i18n] } });

describe('the error page', () => {
    it('explains a missing page and offers a way back and home', () => {
        const page = open(404);

        expect(page.get('[data-test=error-code]').text()).toBe('Fehler 404');
        expect(page.get('h1').text()).toBe('Seite nicht gefunden');
        expect(page.get('[data-test=error-home]').attributes('href')).toBe('/');
        expect(page.find('[data-test=error-back]').exists()).toBe(true);
    });

    it('has its own text for each known status', () => {
        expect(open(403).get('h1').text()).toBe('Kein Zugriff');
        expect(open(429).get('h1').text()).toBe('Zu viele Anfragen');
        expect(open(503).get('h1').text()).toBe('Gleich wieder da');
    });

    it('falls back to the general error for other codes', () => {
        const page = open(502);

        expect(page.get('[data-test=error-code]').text()).toBe('Fehler 502');
        expect(page.get('h1').text()).toBe('Da ist etwas schiefgegangen');
    });
});
