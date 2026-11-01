export async function prospectApi<T = unknown>(
    url: string,
    method = 'GET',
    body?: unknown,
): Promise<T> {
    const metaToken = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    )?.content;
    const xsrfCookie = decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] || '',
    );
    const csrfHeaders: Record<string, string> = metaToken
        ? { 'X-CSRF-TOKEN': metaToken }
        : xsrfCookie
          ? { 'X-XSRF-TOKEN': xsrfCookie }
          : {};

    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...csrfHeaders,
        },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
        const payload = await response.json().catch(() => ({}));
        throw new Error(
            payload.message || `Request failed (${response.status})`,
        );
    }
    return response.status === 204 ? (undefined as T) : response.json();
}
