/**
 * Same-origin JSON client for Inertia pages.
 */
function readCookie(name: string): string {
    const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return match ? decodeURIComponent(match[1]) : '';
}

export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
        public errors?: Record<string, string[]>,
    ) {
        super(message);
    }
}

export function errorMessage(e: unknown, fallback = 'Something went wrong'): string {
    if (e instanceof ApiError && e.message) return e.message;
    if (e instanceof Error && e.message) return e.message;
    return fallback;
}

async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;

    if (body !== undefined) {
        if (!isFormData) {
            headers['Content-Type'] = 'application/json';
        }
        headers['X-XSRF-TOKEN'] = readCookie('XSRF-TOKEN');
    }

    const response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : isFormData ? (body as FormData) : JSON.stringify(body),
    });

    const payload = await response.json().catch(() => null);

    if (!response.ok) {
        throw new ApiError(
            payload?.message ?? `Request failed (${response.status})`,
            response.status,
            payload?.errors,
        );
    }

    return payload as T;
}

export const api = {
    get: <T>(url: string) => request<T>('GET', url),
    post: <T>(url: string, body?: unknown) => request<T>('POST', url, body ?? {}),
    put: <T>(url: string, body?: unknown) => request<T>('PUT', url, body ?? {}),
    patch: <T>(url: string, body?: unknown) => request<T>('PATCH', url, body ?? {}),
    del: <T>(url: string, body?: unknown) => request<T>('DELETE', url, body),
};
