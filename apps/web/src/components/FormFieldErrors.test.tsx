// @vitest-environment happy-dom

import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { CustomerForm } from '../customers/CustomersPanel';
import { TicketUpdateForm } from '../tickets/TicketsPanel';

const customer = { id: 1, name: 'Synthetic customer', email: 'one@example.test', phone: null,
  notes: null, created_at: null, updated_at: null };
const ticket = { id: 2, customer_id: 1, subject: 'Synthetic request', description: 'Synthetic note',
  customer, status: 'open' as const, priority: 'normal' as const, version: 1, created_at: null, updated_at: null };
const callbacks = { onSaved: vi.fn(), onCancel: vi.fn(), onSessionExpired: vi.fn() };

let container: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
const fetchMock = vi.fn<typeof fetch>();

beforeEach(() => {
  fetchMock.mockReset();
  vi.stubGlobal('fetch', fetchMock);
  vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true);
  document.cookie = 'XSRF-TOKEN=synthetic; path=/';
  container = document.createElement('div');
  document.body.appendChild(container);
  root = createRoot(container);
});

afterEach(async () => {
  await act(async () => root.unmount());
  container.remove();
  vi.unstubAllGlobals();
});

it.each([
  { form: <CustomerForm initial={customer} {...callbacks} />, field: 'email',
    controlId: 'customer-email', label: 'E-posta', message: 'Bu e-posta zaten kayıtlı.' },
  { form: <TicketUpdateForm ticket={ticket} {...callbacks} />, field: 'priority',
    controlId: 'edit-ticket-priority', label: 'Öncelik', message: 'Bu öncelik kullanılamıyor.' },
])('associates the $field validation message with its labelled control until resolved', async (scenario) => {
  fetchMock.mockResolvedValueOnce(new Response(JSON.stringify({ errors: { [scenario.field]: [scenario.message] } }), {
    status: 422, headers: { 'Content-Type': 'application/json' },
  })).mockResolvedValueOnce(new Response(JSON.stringify({ data: {} }), { status: 200 }));

  await act(async () => root.render(scenario.form));
  const control = container.querySelector<HTMLInputElement | HTMLSelectElement>(`#${scenario.controlId}`)!;
  const submit = container.querySelector<HTMLButtonElement>('button[type="submit"]')!;
  await act(async () => submit.click());

  expect(control.labels?.[0]?.textContent).toBe(scenario.label);
  expect(control.getAttribute('aria-invalid')).toBe('true');
  const description = control.getAttribute('aria-describedby');
  expect(description).toBeTruthy();
  expect(document.getElementById(description!)?.textContent).toBe(scenario.message);
  control.focus();
  expect(document.activeElement).toBe(control);

  await act(async () => submit.click());
  expect(control.getAttribute('aria-invalid')).not.toBe('true');
  expect(control.hasAttribute('aria-describedby')).toBe(false);
  expect(document.getElementById(description!)).toBeNull();
  expect(control.labels?.[0]?.textContent).toBe(scenario.label);
});
