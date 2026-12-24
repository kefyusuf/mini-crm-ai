import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  ApiError,
  getCurrentOperator,
  login,
  logout,
  readXsrfCookie,
} from './client';

const operator = { id: 7, name: 'Example Operator', email: 'operator@example.test' };

function jsonResponse(data: unknown, status = 200): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('Sanctum SPA client', () => {
  beforeEach(() => {
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=encoded%3Dtoken; theme=light' });
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('decodes only the XSRF-TOKEN browser cookie', () => {
    expect(readXsrfCookie('other=abc; XSRF-TOKEN=hello%2Bworld%3D; theme=dark'))
      .toBe('hello+world=');
    expect(readXsrfCookie('other=abc')).toBeNull();
  });

  it('requests CSRF cookie before a login and sends a same-origin session request', async () => {
    const mockFetch = vi.mocked(fetch);
    mockFetch.mockResolvedValueOnce(new Response(null, { status: 204 }));
    mockFetch.mockResolvedValueOnce(jsonResponse({ data: operator }));

    await expect(login('operator@example.test', 'temporary-password'))
      .resolves.toEqual(operator);

    expect(mockFetch).toHaveBeenCalledTimes(2);
    expect(mockFetch.mock.calls[0]?.[0]).toBe('/sanctum/csrf-cookie');
    expect(mockFetch.mock.calls[0]?.[1]).toMatchObject({
      credentials: 'same-origin',
      method: 'GET',
    });
    expect(mockFetch.mock.calls[1]?.[0]).toBe('/login');
    expect(mockFetch.mock.calls[1]?.[1]).toMatchObject({
      method: 'POST',
      credentials: 'same-origin',
      body: JSON.stringify({
        email: 'operator@example.test',
        password: 'temporary-password',
      }),
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': 'encoded=token',
      },
    });
  });

  it('treats an anonymous /api/me as a signed-out operator, not a crash', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401));

    await expect(getCurrentOperator()).resolves.toBeNull();

    expect(vi.mocked(fetch)).toHaveBeenCalledWith('/api/me', expect.objectContaining({
      credentials: 'same-origin',
      method: 'GET',
    }));
  });

  it('returns the public profile for an authenticated operator', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ data: operator }));

    await expect(getCurrentOperator()).resolves.toEqual(operator);
  });

  it('exposes status and field keys for invalid credentials without leaking a password', async () => {
    vi.mocked(fetch)
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
      .mockResolvedValueOnce(jsonResponse({
        message: 'Validation error',
        errors: { email: ['Invalid credentials.'] },
      }, 422));

    const attempt = login('operator@example.test', 'do-not-display');

    await expect(attempt).rejects.toMatchObject({
      status: 422,
      fields: { email: ['Invalid credentials.'] },
    });
    await expect(attempt).rejects.toBeInstanceOf(ApiError);
  });

  it('refuses unsafe requests when the XSRF cookie is missing', async () => {
    vi.stubGlobal('document', { cookie: 'theme=dark' });

    await expect(logout()).rejects.toMatchObject({ status: 419 });
    expect(vi.mocked(fetch)).not.toHaveBeenCalled();
  });

  it('sends a CSRF-protected logout with the session cookie', async () => {
    const mockFetch = vi.mocked(fetch);
    mockFetch.mockResolvedValueOnce(new Response(null, { status: 204 }));

    await expect(logout()).resolves.toBeUndefined();

    expect(mockFetch).toHaveBeenCalledWith('/logout', expect.objectContaining({
      method: 'POST',
      credentials: 'same-origin',
      headers: expect.objectContaining({
        'X-XSRF-TOKEN': 'encoded=token',
      }),
    }));
  });
});
