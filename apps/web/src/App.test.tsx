import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import { App } from './App';

describe('operator login shell', () => {
  it('renders the sign-in form without waiting for GET /api/me', () => {
    // React useEffect does not run during server-side static rendering.
    // The initial checking state must not block the form itself.
    const html = renderToStaticMarkup(<App />);

    expect(html).toContain('id="operator-email"');
    expect(html).toContain('id="operator-password"');
    expect(html).toContain('Mevcut oturum kontrol ediliyor');
    expect(html.indexOf('id="operator-password"'))
      .toBeLessThan(html.indexOf('Mevcut oturum kontrol ediliyor'));
  });
});
