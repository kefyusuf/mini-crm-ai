import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import { TicketCreateForm, TicketUpdateForm, TicketRowActions, TicketsPanel } from './TicketsPanel';
import { App } from '../App';

const ticket = {
  id: 17,
  customer_id: 42,
  subject: 'Example request',
  description: 'Example description',
  status: 'open' as const,
  priority: 'normal' as const,
  version: 1,
  customer: { id: 42, name: 'Example Customer' },
  created_at: null,
  updated_at: null,
};

const callbacks = {
  onSaved: () => {},
  onCancel: () => {},
  onSessionExpired: () => {},
};

describe('ticket operator interface', () => {
  it('starts with real loading and filter controls, no invented rows', () => {
    const html = renderToStaticMarkup(
      <TicketsPanel onSessionExpired={() => {}} />,
    );

    expect(html).toContain('id="ticket-status-filter"');
    expect(html).toContain('Yeni talep');
    expect(html).toContain('Talepler yükleniyor');
    expect(html).not.toContain('Example request');
  });

  it('requires a customer, subject and description in the create workflow', () => {
    const html = renderToStaticMarkup(<TicketCreateForm {...callbacks} />);

    expect(html).toContain('id="ticket-customer-search"');
    expect(html).toContain('Müşteriler yükleniyor');
    expect(html).toContain('id="ticket-subject"');
    expect(html).toContain('id="ticket-description"');
    expect(html).toContain('id="ticket-priority"');
    expect(html).toContain('Talep oluştur');
    expect(html).toContain('disabled=""');
  });

  it('shows only status/priority editors for an existing ticket', () => {
    const html = renderToStaticMarkup(
      <TicketUpdateForm ticket={ticket} {...callbacks} />,
    );

    expect(html).toContain('Talep #17');
    expect(html).toContain('Example Customer');
    expect(html).toContain('id="edit-ticket-status"');
    expect(html).toContain('id="edit-ticket-priority"');
    expect(html).not.toContain('id="ticket-description"');
    expect(html).not.toContain('id="ticket-subject"');
  });

  it('offers an explicit analysis action separately from ticket editing', () => {
    const html = renderToStaticMarkup(
      <TicketRowActions ticket={ticket} disabled={false}
        onEdit={() => {}} onAnalyze={() => {}} />,
    );

    expect(html).toContain('talebini güncelle');
    expect(html).toContain('talebini analiz et');
    expect(html).toContain('Güncelle');
    expect(html).toContain('Analiz');
    expect(html).not.toContain('disabled=""');
  });

  it('preserves the login-first initial render with no unauthenticated ticket panel', () => {
    const html = renderToStaticMarkup(<App />);

    expect(html).toContain('id="operator-email"');
    expect(html).not.toContain('id="ticket-status-filter"');
    expect(html).not.toContain('id="ticket-subject"');
  });
});
