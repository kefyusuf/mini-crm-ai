import { afterEach, describe, expect, it, vi } from 'vitest';
import { createTicket, getCustomers, getTicketAnalysis } from './client';

afterEach(() => vi.unstubAllGlobals());

describe('identifier precision', () => {
  it('rejects unsafe linked identifiers in creation payloads', async () => {
    const fetch = vi.fn();
    vi.stubGlobal('fetch', fetch);
    await expect(createTicket({ customer_id: Number.MAX_SAFE_INTEGER + 1,
      subject: 'Sample', description: 'Synthetic fixture', priority: 'normal' })).rejects.toThrow(/identifier/i);
    expect(fetch).not.toHaveBeenCalled();
  });
  it('rejects an unsafe identifier in a linked resource before presenting rounded data', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(
      '{"data":[{"id":1,"customer":{"id":9007199254740993}}]}',
      { headers: { 'Content-Type': 'application/json' } },
    )));
    await expect(getCustomers({ page: 1, search: '' })).rejects.toThrow(/identifier/i);
  });

  it('does not request a path using an already rounded identifier', async () => {
    const fetch = vi.fn();
    vi.stubGlobal('fetch', fetch);
    await expect(getTicketAnalysis(Number.MAX_SAFE_INTEGER + 1, 1)).rejects.toThrow(/identifier/i);
    expect(fetch).not.toHaveBeenCalled();
  });

  it('accepts the maximum exactly representable identifier', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response('{"data":{"id":9007199254740991}}'));
    vi.stubGlobal('fetch', fetch);
    const result = await getTicketAnalysis(Number.MAX_SAFE_INTEGER, Number.MAX_SAFE_INTEGER);
    expect(result.id).toBe(Number.MAX_SAFE_INTEGER);
  });
});
