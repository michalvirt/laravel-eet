export class HttpError extends Error {
    constructor(readonly response: Response) {
        super(`HTTP ${response.status}`);
    }
}

export async function jsonRequest(
    path: string,
    options: { method?: 'POST'; body?: string; signal?: AbortSignal } = {},
) {
    const cookie = document.cookie.split('; ').find((value) => value.startsWith('XSRF-TOKEN='));
    const response = await fetch(path, {
        ...options,
        mode: 'same-origin',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? ''),
            ...(options.body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
    });
    if (!response.ok) throw new HttpError(response);
    return response;
}
