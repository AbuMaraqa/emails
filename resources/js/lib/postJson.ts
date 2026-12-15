/** POST JSON to the app itself and read the JSON answer: for what is asked without changing the page. */
export async function postJson<T>(url: string, body: unknown, signal?: AbortSignal): Promise<T> {
    const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];
    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
        body: JSON.stringify(body),
        signal,
    });

    if (!response.ok) throw new Error(`${url} answered ${response.status}`);

    return (await response.json()) as T;
}
