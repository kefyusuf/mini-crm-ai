import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, createTicket, getTickets, updateTicket } from './client';

const ticket = {
  id: 17,
  customer_id: 42,
  subject: 'Cannot log in',
  description: 'Example issue',
  status: 'open',
  priority: 'normal',
  customer: { id: 42, name: 'Example Customer' },
  created_at: null,
  version: 1,
  updated_at: null,
};

const input = {
  customer_id: 42,
  subject: 'Cannot log in',
  description: 'Example issue',
  priority: 'normal' as const,
};

function jsonResponse(value: unknown, status = 200) {
  return new Response(JSON.stringify(value), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('ticket API and Sanctum client', () => {
  beforeEach(() => {
    vi.stubGlobal('document', { cookie: 'XSRF-TOKEN=encoded%3Dtoken' });
    vi.stubGlobal('fetch', vi.fn());
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('lists newest tickets with pagination and no status filter for all', async () => {
    const response = {
      data: [ticket],
      meta: { current_page: 1, last_page: 2, per_page: 10, total: 12 },
    };
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse(response));
    const abort = new AbortController();

    await expect(getTickets({ page: 1, status: 'all' }, abort.signal))
      .resolves.toEqual(response);
    expect(vi.mocked(fetch)).toHaveBeenCalledWith(
      '/api/tickets?page=1&per_page=10',
      expect.objectContaining({
        signal: abort.signal,
        method: 'GET',
        credentials: 'same-origin',
      }),
    );
  });

  it('adds the backend-supported status filter', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({
      data: [],
      meta: { current_page: 2, last_page: 2, per_page: 10, total: 12 },
    }));

    await getTickets({ page: 2, status: 'in_progress' });
    expect(vi.mocked(fetch).mock.calls[0]?.[0])
      .toBe('/api/tickets?page=2&per_page=10&status=in_progress');
  });

  it('creates a customer-linked ticket with CSRF, JSON and same-origin session', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ data: ticket }, 201));

    await expect(createTicket(input)).resolves.toEqual(ticket);
    expect(vi.mocked(fetch)).toHaveBeenCalledWith('/api/tickets', expect.objectContaining({
      method: 'POST',
      credentials: 'same-origin',
      body: JSON.stringify(input),
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': 'encoded=token',
      },
    }));
  });

  it('PATCHes status and priority with the reviewed ticket version', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({
      data: { ...ticket, status: 'resolved', priority: 'high' },
    }));
    const update = { status: 'resolved' as const, priority: 'high' as const, version: 1 };

    await updateTicket(17, update);
    const sent = vi.mocked(fetch).mock.calls[0]?.[1];
    expect(vi.mocked(fetch).mock.calls[0]?.[0]).toBe('/api/tickets/17');
    expect(sent).toMatchObject({
      method: 'PATCH',
      credentials: 'same-origin',
      body: JSON.stringify(update),
      headers: expect.objectContaining({ 'X-XSRF-TOKEN': 'encoded=token' }),
    });
    expect(JSON.parse(String(sent?.body))).toEqual(update);
    expect(JSON.parse(String(sent?.body))).not.toHaveProperty('subject');
    expect(JSON.parse(String(sent?.body))).not.toHaveProperty('customer_id');
  });

  it('exposes 422 field keys for a missing or invalid customer', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({
      message: 'Validation failed',
      errors: { customer_id: ['Selected customer does not exist.'] },
    }, 422));

    await expect(createTicket(input)).rejects.toMatchObject({
      status: 422,
      fields: { customer_id: ['Selected customer does not exist.'] },
    });
  });

  it('returns a 401 error for a revoked session', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401));

    await expect(getTickets({ page: 1, status: 'all' })).rejects.toMatchObject({
      status: 401,
    });
  });

  it('rejects mutating calls without an XSRF cookie before making requests', async () => {
    vi.stubGlobal('document', { cookie: 'theme=light' });

    await expect(createTicket(input)).rejects.toBeInstanceOf(ApiError);
    await expect(updateTicket(17, { status: 'open', priority: 'normal', version: 1 }))
      .rejects.toMatchObject({ status: 419 });
    expect(vi.mocked(fetch)).not.toHaveBeenCalled();
  });

  it('keeps a 500 as an application error, not a successful empty list', async () => {
    vi.mocked(fetch).mockResolvedValueOnce(jsonResponse({ message: 'Server Error' }, 500));

    await expect(getTickets({ page: 1, status: 'all' })).rejects.toMatchObject({
      status: 500,
      message: 'Sunucuya ulaşılamadı veya istek tamamlanamadı.',
    });
  });
});
