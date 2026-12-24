import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  ApiError,
  getTicketAnalysis,
  startTicketAnalysis,
} from './client';

function jsonResponse(value: unknown, status = 200): Response {
  return new Response(JSON.stringify(value), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

const completed = {
  id: 81,
  status: 'completed',
  summary: 'Synthetic analysis only. Operator review required.',
  suggested_category: 'general',
  suggested_priority: 'normal',
  error_code: null,
  created_at: '2026-11-10T07:00:00.000Z',
  completed_at: '2026-11-10T07:00:03.000Z',
};

describe('ticket analysis API client', () => {
  beforeEach(() => {
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=secure%2Btest' });
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('starts one explicit analysis using the existing session/CSRF boundary', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(
      jsonResponse({ data: { id: 81, status: 'pending' } }, 202),
    );

    await expect(startTicketAnalysis(17))
      .resolves.toEqual({ id: 81, status: 'pending' });

    expect(fetch).toHaveBeenCalledTimes(1);
    expect(fetch).toHaveBeenCalledWith(
      '/api/tickets/17/analyses',
      expect.objectContaining({
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-XSRF-TOKEN': 'secure+test',
          'Content-Type': 'application/json',
        },
      }),
    );
    const options = vi.mocked(fetch).mock.calls[0]?.[1];
    expect(JSON.parse(options?.body as string).request_key).toMatch(/^[0-9a-f-]{36}$/);
    expect(JSON.stringify(options)).not.toContain('suggested_priority');
  });

  it('polls the same analysis ID using an abortable read-only GET', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ data: completed }));
    const controller = new AbortController();

    await expect(getTicketAnalysis(17, 81, controller.signal))
      .resolves.toEqual(completed);
    expect(fetch).toHaveBeenCalledWith(
      '/api/tickets/17/analyses/81',
      expect.objectContaining({
        signal: expect.any(AbortSignal),
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      }),
    );
    const signal = vi.mocked(fetch).mock.calls[0]?.[1]?.signal;
    controller.abort();
    expect(signal?.aborted).toBe(true);
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  it('refuses an analysis POST without an XSRF cookie', async () => {
    vi.stubGlobal('document', { cookie: 'theme=dark' });

    await expect(startTicketAnalysis(17)).rejects.toMatchObject({ status: 419 });
    expect(fetch).not.toHaveBeenCalled();
  });

  it('propagates expired sessions and throttled requests without inventing data', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401));
    await expect(getTicketAnalysis(17, 81)).rejects.toMatchObject({ status: 401 });

    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Too many requests' }, 429));
    await expect(startTicketAnalysis(17)).rejects.toMatchObject({
      status: 429,
      message: 'Çok fazla istek. Daha sonra tekrar dene.',
    });
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  it('reports a cross-ticket 404 as an API error, not a result', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Not Found' }, 404));
    await expect(getTicketAnalysis(99, 81)).rejects.toBeInstanceOf(ApiError);
  });
});
