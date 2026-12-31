/** Keep failed or cancelled responses out of the catalog's record state. */
export async function apiRequest<T>(url: string, init?: RequestInit): Promise<T> {
    const csrfToken = typeof document === 'undefined'
        ? undefined
        : document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const response = await fetch(url, {
        ...init,
        headers: {
            Accept: 'application/json',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            ...(init?.body && !(init.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
            ...init?.headers,
        },
        credentials: 'same-origin',
    });
    let result: (T & { message?: string; errors?: Record<string, string[]> }) | null;
    try {
        result = await response.json();
    } catch (error) {
        // Navigation can abort body parsing after the response headers arrive.
        if (init?.signal?.aborted || (error instanceof DOMException && error.name === 'AbortError')) throw error;
        throw new Error(response.ok ? 'The server returned an invalid response. Please try again.' : `Request failed (${response.status}).`);
    }

    init?.signal?.throwIfAborted();
    if (!response.ok) {
        const validationMessage = result?.errors ? Object.values(result.errors).flat()[0] : null;
        throw new Error(validationMessage ?? result?.message ?? `Request failed (${response.status}).`);
    }
    if (result === null) throw new Error('The server returned an empty response. Please try again.');

    return result;
}

/** Validate list responses before they replace a working table or option list. */
export async function catalogPageRequest<T extends { data: unknown[]; current_page: number; last_page: number }>(url: string, init?: RequestInit): Promise<T> {
    const result = await apiRequest<T>(url, init);
    if (!Array.isArray(result.data) || !Number.isInteger(result.current_page) || !Number.isInteger(result.last_page)) {
        throw new Error('The server returned an invalid catalog list. Please try again.');
    }
    return result;
}
