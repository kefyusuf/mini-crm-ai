import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import { ChangePasswordForm } from './ChangePasswordForm';
import { App } from '../App';

const callbacks = {
  onCancel: () => {},
  onSessionExpired: () => {},
};

describe('operator password settings', () => {
  it('renders password-only fields and does not prefill credentials', () => {
    const html = renderToStaticMarkup(<ChangePasswordForm {...callbacks} />);

    expect(html).toContain('id="current-operator-password"');
    expect(html).toContain('type="password"');
    expect(html).toMatch(/auto[Cc]omplete="current-password"/);
    expect(html).toContain('id="new-operator-password"');
    expect(html).toContain('id="confirm-operator-password"');
    expect(html).toContain('Parolayı kaydet');
    expect(html).not.toContain('value="new-secret-password');
  });

  it('does not show account controls before a user authenticates', () => {
    const html = renderToStaticMarkup(<App />);
    expect(html).toContain('id="operator-email"');
    expect(html).not.toContain('current-operator-password');
    expect(html).not.toContain('operator-password-settings');
  });
});
