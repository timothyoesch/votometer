import { echo, echoIsConfigured } from '@laravel/echo-vue';

/**
 * JSON POST for fast interactions that aren't page visits (assessment
 * clicks). Sends the CSRF token and the socket ID, so that the sender's own
 * broadcast is not echoed back.
 */
export async function postJson<T>(url: string, body: unknown): Promise<T> {
    const token = decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '',
    );
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': token,
    };

    const socketId = echoIsConfigured() ? echo().socketId() : undefined;
    if (socketId) headers['X-Socket-ID'] = socketId;

    const response = await fetch(url, {
        method: 'POST',
        headers,
        body: JSON.stringify(body),
        credentials: 'same-origin',
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const message =
            (data as { message?: string }).message ?? `HTTP ${response.status}`;
        throw new Error(message);
    }

    return data as T;
}

export async function getJson<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(
            (data as { message?: string }).message ?? `HTTP ${response.status}`,
        );
    }

    return data as T;
}
