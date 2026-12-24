import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import { CustomerForm, CustomersPanel } from './CustomersPanel';

const customer = {
  id: 42,
  name: 'Sample Customer',
  email: 'contact@example.test',
  phone: null,
  notes: 'Follow up',
  created_at: null,
  updated_at: null,
};

describe('customer workspace', () => {
  it('renders usable search and create controls before an API response', () => {
    const html = renderToStaticMarkup(
      <CustomersPanel onSessionExpired={() => {}} />,
    );
    expect(html).toContain('id="customer-search"');
    expect(html).toContain('Yeni müşteri');
    expect(html).toContain('Müşteriler yükleniyor');
    expect(html).not.toContain('Sample Customer');
  });

  it('renders a create form with required name and optional customer fields', () => {
    const html = renderToStaticMarkup(
      <CustomerForm initial={null} onSaved={() => {}} onCancel={() => {}}
        onSessionExpired={() => {}} />,
    );
    expect(html).toContain('id="customer-name"');
    expect(html).toContain('required=""');
    expect(html).toContain('id="customer-email"');
    expect(html).toContain('id="customer-notes"');
    expect(html).toContain('Müşteri oluştur');
  });

  it('prepopulates the edit form with the selected record', () => {
    const html = renderToStaticMarkup(
      <CustomerForm initial={customer} onSaved={() => {}} onCancel={() => {}}
        onSessionExpired={() => {}} />,
    );
    expect(html).toContain('value="Sample Customer"');
    expect(html).toContain('Follow up');
    expect(html).toContain('Değişiklikleri kaydet');
  });
});
