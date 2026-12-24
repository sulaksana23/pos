export type JsonResult<T> = { ok: boolean; status: number; data: T };

function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/** GETs a JSON endpoint from the current session. */
export async function getJson<T>(url: string): Promise<JsonResult<T>> {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    const data = (await response.json().catch(() => ({}))) as T;

    return { ok: response.ok, status: response.status, data };
}

/** POSTs JSON with the CSRF token, returning the parsed body whatever the outcome. */
export async function postJson<T>(url: string, body: unknown): Promise<JsonResult<T>> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(body),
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
