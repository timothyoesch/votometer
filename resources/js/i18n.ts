import { createI18n } from 'vue-i18n';
import de from '@/locales/de.json';

export type MessageSchema = typeof de;

/**
 * UI translations. German (Swiss orthography, informal «du», D-110) is the only
 * locale in v1; every user-facing string still goes through here so that
 * French can be added later without touching components.
 */
export const i18n = createI18n<[MessageSchema], 'de', false>({
    legacy: false,
    globalInjection: true,
    locale: 'de',
    fallbackLocale: 'de',
    messages: { de },
});

/**
 * Translate outside of a component's template, e.g. in `defineOptions`,
 * module-level navigation arrays or composables.
 */
export const t = i18n.global.t;
