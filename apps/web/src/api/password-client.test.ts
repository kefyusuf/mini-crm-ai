import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { changePassword } from './client';

const credentials = {
  current_password: 'old-secret-password-123',
  password: 'new-secret-password-456',
  password_confirmation: 'new-secret-password-456',
};

function jsonResponse(data: unknown, status: number): Response {
  return new Response(JSON.stringify(data), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('authenticated password change API', () => {
  beforeEach(() => {
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=csrf%3Dsample' });
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('PATCHes with a session and XSRF token and accepts 204', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(new Response(null, { status: 204 }));
    await expect(changePassword(credentials)).resolves.toBeUndefined();

    expect(vi.mocked(fetch)).toHaveBeenCalledWith('/api/me/password', {
      method: 'PATCH',
      credentials: 'same-origin',
      body: JSON.stringify(credentials),
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': 'csrf=sample',
      },
    });
  });

  it('refuses to send credentials when CSRF cookie is unavailable', async () => {
    vi.stubGlobal('document', { cookie: 'other=value' });
    await expect(changePassword(credentials)).rejects.toMatchObject({ status: 419 });
    expect(vi.mocked(fetch)).not.toHaveBeenCalled();
  });

  it('returns current password field errors on validation failure', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({
      errors: { current_password: ['Invalid current password.'] },
    }, 422));

    await expect(changePassword(credentials)).rejects.toMatchObject({
      status: 422,
      fields: { current_password: ['Invalid current password.'] },
    });
  });

  it('preserves 401 session-expired response', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(
      jsonResponse({ message: 'Unauthenticated.' }, 401),
    );
    await expect(changePassword(credentials)).rejects.toMatchObject({ status: 401 });
  });
});
