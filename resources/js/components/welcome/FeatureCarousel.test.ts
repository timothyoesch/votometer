// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import FeatureCarousel from './FeatureCarousel.vue';

describe('FeatureCarousel', () => {
    const scrollTo = vi.fn();

    beforeEach(() => {
        scrollTo.mockClear();
        Element.prototype.scrollTo = scrollTo;
        window.matchMedia = vi.fn().mockReturnValue({ matches: false });
    });

    const render = () =>
        mount(FeatureCarousel, { global: { plugins: [i18n] } });

    it('has a desktop and a phone picture and a description for each feature', () => {
        const slides = render().findAll('figure');

        expect(slides.length).toBe(6);
        for (const slide of slides) {
            expect(slide.find('source').attributes('srcset')).toContain(
                '-desktop',
            );
            expect(slide.find('img').attributes('src')).toContain('-phone');
            expect(slide.find('img').attributes('alt')).not.toContain(
                'welcome.',
            );
        }
    });

    it('moves with the buttons and stops at both ends', async () => {
        const wrapper = render();
        const previous = wrapper.find('[data-test=feature-previous]');
        const next = wrapper.find('[data-test=feature-next]');
        expect(previous.attributes('disabled')).toBeDefined();

        await next.trigger('click');
        expect(scrollTo).toHaveBeenCalledOnce();
        expect(previous.attributes('disabled')).toBeUndefined();

        await wrapper.find('[data-test=feature-guests]').trigger('click');
        expect(next.attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('6 / 6');
    });
});
