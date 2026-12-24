import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  ApiError,
  createCustomer,
  getCustomers,
  updateCustomer,
} from './client';

const customer = {
  id: 42,
  name: 'Sample Customer',
  email: 'contact@example.test',
  phone: null,
  notes: null,
  created_at: null,
  updated_at: null,
};

const input = {
  name: 'Sample Customer',
  email: 'contact@example.test',
  phone: null,
  notes: null,
};

function jsonResponse(data: unknown, status = 200): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('authenticated customer API client', () => {
  beforeEach(() => {
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=encoded%3Dtoken' });
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('requests a URL-encoded search and page using same-origin credentials', async () => {
    const response = {
      data: [customer],
      meta: { current_page: 2, last_page: 3, per_page: 10, total: 21 },
    };
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse(response));

    const controller = new AbortController();
    await expect(getCustomers({ page: 2, search: ' A&B ' }, controller.signal))
      .resolves.toEqual(response);

    expect(vi.mocked(fetch)).toHaveBeenCalledWith(
      '/api/customers?page=2&per_page=10&search=A%26B',
      expect.objectContaining({
        method: 'GET',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: { Accept: 'application/json' },
      }),
    );
  });

  it('creates a customer using JSON, a session cookie and CSRF header', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ data: customer }, 201));

    await expect(createCustomer(input)).resolves.toEqual(customer);
    expect(vi.mocked(fetch)).toHaveBeenCalledWith(
      '/api/customers',
      expect.objectContaining({
        method: 'POST',
        credentials: 'same-origin',
        body: JSON.stringify(input),
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': 'encoded=token',
        },
      }),
    );
  });

  it('updates only the selected customer with PATCH', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ data: customer }));

    await expect(updateCustomer(42, input)).resolves.toEqual(customer);
    expect(vi.mocked(fetch)).toHaveBeenCalledWith(
      '/api/customers/42',
      expect.objectContaining({
        method: 'PATCH',
        credentials: 'same-origin',
        body: JSON.stringify(input),
        headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'encoded=token' }),
      }),
    );
  });

  it('preserves server validation field keys without exposing backend messages in UI', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({
      message: 'Validation failed',
      errors: { email: ['The email has already been taken.'] },
    }, 422));

    await expect(createCustomer(input)).rejects.toMatchObject({
      status: 422,
      fields: { email: ['The email has already been taken.'] },
    });
  });

  it('surfaces session expiry as 401 for the view to handle', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401));

    await expect(getCustomers({ page: 1, search: '' })).rejects.toMatchObject({
      status: 401,
    });
  });

  it('rejects a write before fetch if the anti-CSRF cookie is missing', async () => {
    vi.stubGlobal('document', { cookie: 'theme=dark' });

    await expect(createCustomer(input)).rejects.toBeInstanceOf(ApiError);
    await expect(updateCustomer(42, input)).rejects.toMatchObject({ status: 419 });
    expect(vi.mocked(fetch)).not.toHaveBeenCalled();
  });
});
