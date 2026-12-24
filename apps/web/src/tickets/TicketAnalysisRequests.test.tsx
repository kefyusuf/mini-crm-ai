// @vitest-environment happy-dom

import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import type { Ticket, TicketAnalysis } from '../api/client';
import { TicketAnalysisPanel } from './TicketAnalysisPanel';

const ticket: Ticket = {
  id: 17, customer_id: 42, subject: 'Synthetic ticket', description: 'Synthetic note',
  status: 'open', priority: 'normal', version: 1, customer: { id: 42, name: 'Synthetic customer' },
  created_at: null, updated_at: null,
};

const completed: TicketAnalysis = {
  id: 81, status: 'completed', summary: 'Completed synthetic analysis',
  suggested_category: 'general', suggested_priority: 'normal', error_code: null,
  created_at: null, completed_at: null,
};

let root: ReturnType<typeof createRoot> | null;
let container: HTMLDivElement;
const fetchMock = vi.fn<typeof fetch>();
const latestMock = vi.fn<typeof fetch>();

beforeEach(() => {
  vi.useFakeTimers();
  fetchMock.mockReset();
  latestMock.mockReset().mockImplementation(async () => reply(null));
  vi.stubGlobal('fetch', (...args: Parameters<typeof fetch>) => (
    String(args[0]).endsWith('/analyses/latest') ? latestMock : fetchMock
  )(...args));
  vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
  document.cookie = 'XSRF-TOKEN=synthetic; path=/';
  container = document.createElement('div');
  document.body.appendChild(container);
  root = createRoot(container);
});

afterEach(async () => {
  await unmount();
  container.remove();
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

async function unmount() {
  await act(async () => root?.unmount());
  root = null;
}

async function click(text: string) {
  const button = Array.from(container.querySelectorAll('button')).find((item) => item.textContent === text);
  if (!button) throw new Error(`Missing button ${text}`);
  await act(async () => button.click());
}

function stalledFetch(_: unknown, init?: RequestInit): Promise<Response> {
  return new Promise((_, reject) => {
    init?.signal?.addEventListener('abort', () => reject(init.signal?.reason), { once: true });
  });
}

function reply(data: unknown, status = 200): Response {
  return new Response(JSON.stringify({ data }), { status, headers: { 'Content-Type': 'application/json' } });
}

async function showPanel() {
  await act(async () => root?.render(<TicketAnalysisPanel ticket={ticket} onCancel={vi.fn()} onSessionExpired={vi.fn()} />));
}

it('makes the uncertain result of a stalled start explicit without automatically repeating it', async () => {
  fetchMock.mockImplementationOnce(stalledFetch);
  await showPanel();
  await click('Analiz başlat');
  expect(container.querySelector('button')?.disabled).toBe(true);

  await act(async () => vi.advanceTimersByTimeAsync(10_000));
  expect(container.querySelector('[role="alert"]')?.textContent).toContain('Sunucu isteği kabul etmiş olabilir');
  expect(container.textContent).toContain('Mevcut analizi yeniden kontrol et');
  expect(fetchMock).toHaveBeenCalledTimes(1);
  expect(fetchMock.mock.calls[0][1]?.signal?.aborted).toBe(true);
  latestMock.mockResolvedValueOnce(reply(completed));
  await click('Mevcut analizi yeniden kontrol et');
  expect(container.textContent).toContain('Completed synthetic analysis');
  expect(fetchMock).toHaveBeenCalledTimes(1);
});

it('follows the analysis another operator already started when the start conflicts', async () => {
  fetchMock.mockResolvedValueOnce(reply(null, 409)).mockResolvedValueOnce(reply(completed));
  await showPanel();
  latestMock.mockResolvedValueOnce(reply({ ...completed, status: 'processing', summary: null }));
  await click('Analiz başlat');

  expect(container.textContent).toContain('Completed synthetic analysis');
  expect(container.querySelector('[role="alert"]')).toBeNull();
  expect(container.querySelector('button')?.disabled).toBe(false);
  expect(fetchMock.mock.calls.map(([url, init]) => [url, init?.method])).toEqual([
    ['/api/tickets/17/analyses', 'POST'],
    ['/api/tickets/17/analyses/81', 'GET'],
  ]);
});

it('aborts a stalled GET and resumes the same analysis without a second POST', async () => {
  fetchMock.mockResolvedValueOnce(reply({ id: 81, status: 'pending' }, 202))
    .mockImplementationOnce(stalledFetch)
    .mockResolvedValueOnce(reply(completed));
  await showPanel();
  await click('Analiz başlat');

  await act(async () => vi.advanceTimersByTimeAsync(10_000));
  expect(container.textContent).toContain('Analiz #81');
  expect(fetchMock.mock.calls[1][1]?.signal?.aborted).toBe(true);
  await click('Durumu yeniden kontrol et');
  expect(container.textContent).toContain('Completed synthetic analysis');
  expect(fetchMock.mock.calls.map(([url, init]) => [url, init?.method])).toEqual([
    ['/api/tickets/17/analyses', 'POST'],
    ['/api/tickets/17/analyses/81', 'GET'],
    ['/api/tickets/17/analyses/81', 'GET'],
  ]);
});

it.each(['POST', 'GET'])('cancels a stalled %s and clears the deadline when the panel closes', async (method) => {
  if (method === 'GET') fetchMock.mockResolvedValueOnce(reply({ id: 81, status: 'pending' }, 202));
  fetchMock.mockImplementationOnce(stalledFetch);
  await showPanel();
  await click('Analiz başlat');
  const request = fetchMock.mock.lastCall?.[1];
  expect(request?.method).toBe(method);
  await unmount();
  expect(request?.signal?.aborted).toBe(true);
  expect(vi.getTimerCount()).toBe(0);
});

it('reopens a completed analysis without starting or polling a job', async () => {
  latestMock.mockResolvedValueOnce(reply(completed));
  await showPanel();

  expect(latestMock).toHaveBeenCalledExactlyOnceWith('/api/tickets/17/analyses/latest', expect.objectContaining({ method: 'GET' }));
  expect(container.textContent).toContain('Completed synthetic analysis');
  expect(container.textContent).toContain('Yeni analiz başlat');
  expect(fetchMock).not.toHaveBeenCalled();
});

it('reopens a processing analysis and continues GET polling for that ticket only', async () => {
  const pending = { ...completed, status: 'processing', summary: null };
  latestMock.mockResolvedValueOnce(reply(pending));
  fetchMock.mockResolvedValueOnce(reply(pending));
  await showPanel();

  expect(container.textContent).toContain('İşleniyor');
  expect(container.textContent).not.toContain('Analiz başlat');
  expect(fetchMock).toHaveBeenCalledExactlyOnceWith('/api/tickets/17/analyses/81', expect.objectContaining({ method: 'GET' }));
});

it('offers the first explicit start only after finding no stored analysis', async () => {
  await showPanel();

  expect(latestMock).toHaveBeenCalledTimes(1);
  expect(fetchMock).not.toHaveBeenCalled();
  expect(container.querySelector('button')?.disabled).toBe(false);
  expect(container.textContent).toContain('Analiz başlat');
});
