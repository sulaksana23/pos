export type JsonResult<T> = { ok: boolean; status: number; data: T };

/** The cookie always holds the latest token, while a page kept for offline use has an old one. */
function csrfHeader(): Record<string, string> {
    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie
        ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) }
        : { 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' };
}

/** GETs a JSON endpoint from the current session. */
export async function getJson<T>(url: string): Promise<JsonResult<T>> {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    const data = (await response.json().catch(() => ({}))) as T;

    return { ok: response.ok, status: response.status, data };
}

/** POSTs JSON with the CSRF token, returning the parsed body whatever the outcome. Throws when the server doesn't answer. */
export async function postJson<T>(url: string, body: unknown, timeout?: number): Promise<JsonResult<T>> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...csrfHeader(),
        },
        body: JSON.stringify(body),
        signal: timeout === undefined ? undefined : AbortSignal.timeout?.(timeout),
    });
    const data = (await response.json().catch(() => ({}))) as T;

    return { ok: response.ok, status: response.status, data };
}

/** PATCHes JSON with the CSRF token. */
export async function patchJson<T>(url: string, body: unknown): Promise<JsonResult<T>> {
    return sendJson<T>('PATCH', url, body);
}

/** DELETEs JSON with the CSRF token. */
export async function deleteJson<T>(url: string): Promise<JsonResult<T>> {
    return sendJson<T>('DELETE', url);
}

/** Sends a JSON request with any method, returning the parsed body whatever the outcome. */
export async function sendJson<T>(method: string, url: string, body?: unknown): Promise<JsonResult<T>> {
    const response = await fetch(url, {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...csrfHeader(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const data = (await response.json().catch(() => ({}))) as T;

    return { ok: response.ok, status: response.status, data };
}

/** The first validation message of a 422 payload, or the fallback. */
export function errorMessage(payload: unknown, fallback: string): string {
    const body = payload as { message?: string; errors?: Record<string, string[]> } | null;

    if (body?.errors) {
        const messages = Object.values(body.errors).flat();
        if (messages.length > 0) {
            return messages[0];
        }
    }

    return body?.message ?? fallback;
}
