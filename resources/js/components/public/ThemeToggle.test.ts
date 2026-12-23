// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vite-plus/test';
import { nextTick } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { i18n } from '@/i18n';
import ThemeToggle from './ThemeToggle.vue';

const toggle = () => mount(ThemeToggle, { global: { plugins: [i18n] } });

describe('the light-dark toggle (D-109)', () => {
    beforeEach(() => {
        localStorage.clear();
        document.cookie = 'appearance=;max-age=0;path=/';
        useAppearance().updateAppearance('light');
    });

    it('switches to dark and back, stored like the settings', async () => {
        const page = toggle();
        expect(page.attributes('aria-label')).toBe('Dunkle Darstellung');

        await page.trigger('click');
        await nextTick();
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');
        expect(page.attributes('aria-label')).toBe('Helle Darstellung');

        await page.trigger('click');
        await nextTick();
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(localStorage.getItem('appearance')).toBe('light');
    });
});
