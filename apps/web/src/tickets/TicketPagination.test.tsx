// @vitest-environment happy-dom

import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { ApiError, getTickets, updateTicket, type Ticket } from '../api/client';
import { TicketsPanel, TicketUpdateForm } from './TicketsPanel';

vi.mock('../api/client', async (importOriginal) => ({
  ...await importOriginal<typeof import('../api/client')>(),
  getTickets: vi.fn(),
  updateTicket: vi.fn(),
}));

const ticket: Ticket = {
  id: 1,
  customer_id: 1,
  subject: 'Earlier ticket',
  description: 'Synthetic description',
  status: 'open',
  priority: 'normal',
  version: 1,
  customer: { id: 1, name: 'Synthetic customer' },
  created_at: null,
  updated_at: null,
};

let container: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

beforeEach(() => {
  vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
  container = document.createElement('div');
  document.body.appendChild(container);
  root = createRoot(container);
});

afterEach(async () => {
  await act(async () => root.unmount());
  container.remove();
  vi.unstubAllGlobals();
});

function button(text: string): HTMLButtonElement {
  const match = Array.from(container.querySelectorAll('button')).find((candidate) => candidate.textContent === text);
  if (!match) throw new Error(`Missing button ${text}`);
  return match;
}

it('keeps the filter and returns to a valid page after editing its final ticket', async () => {
  const finalTicket = { ...ticket, id: 11, subject: 'Final page ticket' };
  let resolved = false;
  vi.mocked(getTickets).mockImplementation(async ({ page }) => ({
    data: page === 1 ? [ticket] : resolved ? [] : [finalTicket],
    meta: { current_page: page, last_page: resolved ? 1 : 2, per_page: 10, total: resolved ? 10 : 11 },
  }));
  vi.mocked(updateTicket).mockImplementation(async (_, update) => {
    resolved = update.status === 'resolved';
    return { ...finalTicket, ...update };
  });

  await act(async () => root.render(<TicketsPanel onSessionExpired={vi.fn()} />));
  const filter = container.querySelector<HTMLSelectElement>('#ticket-status-filter')!;
  await act(async () => {
    filter.value = 'open';
    filter.dispatchEvent(new Event('change', { bubbles: true }));
  });
  await act(async () => button('Sonraki').click());
  expect(container.textContent).toContain('Sayfa 2 / 2');
  await act(async () => button('Güncelle').click());
  const status = container.querySelector<HTMLSelectElement>('#edit-ticket-status')!;
  await act(async () => {
    status.value = 'resolved';
    status.dispatchEvent(new Event('change', { bubbles: true }));
  });
  await act(async () => button('Değişiklikleri kaydet').click());

  expect(updateTicket).toHaveBeenCalledWith(11, { version: 1, status: 'resolved', priority: 'normal' });
  expect(getTickets).toHaveBeenLastCalledWith({ page: 1, status: 'open' }, expect.any(AbortSignal));
  expect(filter.value).toBe('open');
  expect(container.textContent).toContain('Sayfa 1 / 1');
  expect(container.textContent).toContain('Earlier ticket');
  expect(container.textContent).not.toContain('Bu durumda talep bulunmuyor.');
});

it('explains a stale edit and requires reviewing the current values before saving again', async () => {
  const original = { ...ticket, version: 1 };
  const latest = { ...original, status: 'resolved' as const, version: 2 };
  const onSaved = vi.fn();
  vi.mocked(updateTicket).mockRejectedValueOnce(new ApiError(409)).mockResolvedValueOnce(latest);
  const read = vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: latest }), {
    headers: { 'Content-Type': 'application/json' },
  }));
  vi.stubGlobal('fetch', read);

  await act(async () => root.render(
    <TicketUpdateForm ticket={original} onSaved={onSaved} onCancel={vi.fn()} onSessionExpired={vi.fn()} />,
  ));
  await act(async () => button('Değişiklikleri kaydet').click());
  expect(button('Değişiklikleri kaydet').disabled).toBe(true);
  expect(container.querySelector('[role="alert"]')?.textContent).toContain('Talep başka bir oturumda değiştirildi');
  expect(onSaved).not.toHaveBeenCalled();

  await act(async () => button('Güncel talebi yükle').click());
  expect(read).toHaveBeenCalledExactlyOnceWith('/api/tickets/1', expect.objectContaining({ method: 'GET' }));
  expect(container.querySelector<HTMLSelectElement>('#edit-ticket-status')?.value).toBe('resolved');
  expect(updateTicket).toHaveBeenCalledTimes(1);
  expect(button('Değişiklikleri kaydet').disabled).toBe(false);

  await act(async () => button('Değişiklikleri kaydet').click());
  expect(updateTicket).toHaveBeenLastCalledWith(1, { version: 2, status: 'resolved', priority: 'normal' });
  expect(onSaved).toHaveBeenCalledTimes(1);
});
