export type JsonResult<T> =
    | { ok: true; data: T }
    | { ok: false; message: string; errors: Record<string, string[]> };

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Small JSON helper for endpoints that are not Inertia pages (the SRI dialog).
 * Never throws: network and server errors come back as { ok: false }.
 */
export async function requestJson<T>(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    body?: Record<string, unknown>,
): Promise<JsonResult<T>> {
    try {
        const init: RequestInit = {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
        };

        if (body && method !== 'GET') {
            init.body = JSON.stringify(body);
        }

        const response = await fetch(url, init);

        const payload = (await response.json().catch(() => ({}))) as Record<
            string,
            unknown
        >;

        if (response.ok) {
            return { ok: true, data: payload as T };
        }

        const errors = (payload.errors ?? {}) as Record<string, string[]>;
        const firstError = Object.values(errors)[0]?.[0];

        return {
            ok: false,
            message:
                firstError ??
                (typeof payload.message === 'string' && response.status < 500
                    ? payload.message
                    : response.status === 429
                      ? 'Demasiadas consultas seguidas. Espera un minuto.'
                      : 'Algo salió mal. Inténtalo de nuevo.'),
            errors,
        };
    } catch {
        return {
            ok: false,
            message: 'Sin conexión. Revisa tu internet e inténtalo de nuevo.',
            errors: {},
        };
    }
}
