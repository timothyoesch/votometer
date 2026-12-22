// @vitest-environment happy-dom
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { i18n } from '@/i18n';
import EmailVerificationBanner from './EmailVerificationBanner.vue';

const props: { auth: { user: { email_verified_at: string | null } | null } } = {
    auth: { user: null },
};
const post = vi.fn();
vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props }),
    router: {
        post: (
            url: string,
            data: object,
            options: { onSuccess?: () => void },
        ) => {
            post(url);
            options.onSuccess?.();
        },
    },
}));

const render = () =>
    mount(EmailVerificationBanner, { global: { plugins: [i18n] } });

describe('EmailVerificationBanner', () => {
    beforeEach(() => post.mockClear());

    it('stays hidden for confirmed addresses and guests', () => {
        props.auth.user = { email_verified_at: '2026-12-01T10:00:00Z' };
        expect(
            render().find('[data-test="email-unverified-banner"]').exists(),
        ).toBe(false);

        props.auth.user = null;
        expect(
            render().find('[data-test="email-unverified-banner"]').exists(),
        ).toBe(false);
    });

    it('asks to confirm and resends the mail', async () => {
        props.auth.user = { email_verified_at: null };
        const wrapper = render();

        expect(wrapper.text()).toContain(
            'E-Mail-Adresse ist noch nicht bestätigt',
        );

        await wrapper
            .find('[data-test="resend-verification"]')
            .trigger('click');

        expect(post).toHaveBeenCalledWith('/email/verification-notification');
        expect(wrapper.find('[data-test="verification-sent"]').exists()).toBe(
            true,
        );
        expect(wrapper.find('[data-test="resend-verification"]').exists()).toBe(
            false,
        );
    });
});
