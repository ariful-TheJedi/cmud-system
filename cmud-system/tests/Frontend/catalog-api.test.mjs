import assert from 'node:assert/strict';
import { afterEach, mock, test } from 'node:test';
import { apiRequest, catalogPageRequest } from '../../resources/js/lib/catalog-api.ts';

afterEach(() => mock.restoreAll());

test('loads batch pagination without changing its records', async () => {
    const page = { data: [{ id: 1, name: 'Batch 1' }], current_page: 1, last_page: 1 };
    mock.method(globalThis, 'fetch', async () => Response.json(page));
    assert.deepEqual(await catalogPageRequest('/batches'), page);
});

test('preserves an abort while reading the response body', async () => {
    const controller = new AbortController();
    mock.method(globalThis, 'fetch', async () => ({
        ok: true,
        async json() {
            controller.abort();
            throw controller.signal.reason;
        },
    }));
    await assert.rejects(apiRequest('/batches', { signal: controller.signal }), { name: 'AbortError' });
});

test('rejects a response completed after its request was cancelled', async () => {
    const controller = new AbortController();
    mock.method(globalThis, 'fetch', async () => ({
        ok: true,
        async json() {
            controller.abort();
            return { data: [], current_page: 1, last_page: 1 };
        },
    }));
    await assert.rejects(catalogPageRequest('/batches', { signal: controller.signal }), { name: 'AbortError' });
});

test('shows the server validation message for a 422 response', async () => {
    mock.method(globalThis, 'fetch', async () => Response.json({
        message: 'Validation failed.',
        errors: { branch_id: ['Assign the branch to the course before creating a batch for it.'] },
    }, { status: 422 }));
    await assert.rejects(apiRequest('/batches'), /Assign the branch to the course/);
});

test('rejects null and malformed JSON instead of returning null', async () => {
    for (const body of ['null', '', '<html>Error</html>']) {
        mock.method(globalThis, 'fetch', async () => new Response(body));
        await assert.rejects(apiRequest('/batches'), /server returned an (empty|invalid) response/);
        mock.restoreAll();
    }
});

test('rejects non-paginated payloads before they reach table state', async () => {
    for (const payload of [{}, { data: null }, { data: [] }]) {
        mock.method(globalThis, 'fetch', async () => Response.json(payload));
        await assert.rejects(catalogPageRequest('/batches'), /invalid catalog list/);
        mock.restoreAll();
    }
});
