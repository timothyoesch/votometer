import { describe, expect, it } from 'vite-plus/test';
import { i18n } from '@/i18n';
import de from './de.json';

/**
 * vue-i18n compiles messages at runtime: a special character such as an
 * unescaped «@», «$» or «|» breaks the component that uses the string (it
 * then silently doesn't render). Compile every string once here.
 */
function keys(node: unknown, prefix = ''): string[] {
    if (typeof node === 'string') return [prefix];
    return Object.entries(node as Record<string, unknown>).flatMap(([k, v]) =>
        keys(v, prefix ? `${prefix}.${k}` : k),
    );
}

describe('German UI strings', () => {
    it.each(keys(de))('%s compiles', (key) => {
        expect(() =>
            i18n.global.t(key, { count: 1, name: 'x', date: 'x', total: 1 }, 1),
        ).not.toThrow();
    });
});
