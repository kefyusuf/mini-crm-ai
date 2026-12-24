import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ApiError, getCurrentOperator, login, logout } from './api/client';
import type { Operator } from './api/client';
import { CustomersPanel } from './customers/CustomersPanel';
import { TicketsPanel } from './tickets/TicketsPanel';
import { ChangePasswordForm } from './account/ChangePasswordForm';

function LoginForm({ onLogin, onAttempt }: { onLogin: (operator: Operator) => void; onAttempt: () => void }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onAttempt();
    setError('');
    setSubmitting(true);

    try {
      const operator = await login(email, password);
      setPassword('');
      onLogin(operator);
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : 'Bağlantı kurulamadı. Tekrar dene.');
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form className="login-form" onSubmit={(event) => void submit(event)}>
      <div className="field">
        <label htmlFor="operator-email">E-posta adresi</label>
        <input
          autoComplete="username"
          id="operator-email"
          name="email"
          type="email"
          placeholder="operator@example.test"
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          required
          disabled={submitting}
        />
      </div>
      <div className="field">
        <label htmlFor="operator-password">Parola</label>
        <input
          autoComplete="current-password"
          id="operator-password"
          name="password"
          type="password"
          placeholder="••••••••"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          required
          disabled={submitting}
        />
      </div>
      {error && <p role="alert" className="form-error">{error}</p>}
      <button className="primary-button" type="submit" disabled={submitting}>
        {submitting ? 'Giriş kontrol ediliyor…' : 'Giriş yap'}
      </button>
      <p className="form-note">Hesabınla giriş yaparak müşteri ve destek taleplerine erişebilirsin.</p>
    </form>
  );
}

export function App() {
  const [operator, setOperator] = useState<Operator | null>(null);
  const [activeWorkspace, setActiveWorkspace] = useState<'customers' | 'tickets'>('customers');
  const [checking, setChecking] = useState(true);
  const [error, setError] = useState('');
  const [signingOut, setSigningOut] = useState(false);
  const [showPasswordForm, setShowPasswordForm] = useState(false);
  const pendingSessionCheck = useRef<AbortController | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    pendingSessionCheck.current = controller;

    void getCurrentOperator(controller.signal)
      .then((current) => {
        if (!controller.signal.aborted) setOperator(current);
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setError('Bağlantı kurulamadı. Kısa bir süre sonra yeniden dene.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setChecking(false);
          if (pendingSessionCheck.current === controller) {
            pendingSessionCheck.current = null;
          }
        }
      });

    return () => {
      controller.abort();
      if (pendingSessionCheck.current === controller) {
        pendingSessionCheck.current = null;
      }
    };
  }, []);

  function cancelPendingSessionCheck() {
    // A delayed /api/me response must never override a newer login.
    pendingSessionCheck.current?.abort();
    pendingSessionCheck.current = null;
    setChecking(false);
  }

  function sessionExpired() {
    setShowPasswordForm(false);
    setOperator(null);
    setActiveWorkspace('customers');
    setError('Oturum sona erdi. Yeniden giriş yap.');
  }

  async function signOut() {
    setError('');
    setSigningOut(true);

    try {
      await logout();
      setShowPasswordForm(false);
      setOperator(null);
      setActiveWorkspace('customers');
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : 'Çıkış işlemi tamamlanamadı.');
    } finally {
      setSigningOut(false);
    }
  }

  return (
    <div className="shell">
      <header className="topbar">
        <div className="brand-mark" aria-hidden="true">M</div>
        <div className="brand-copy">
          <span className="brand-name">Mini CRM</span>
          <span className="brand-subtitle">AI Ops · Operatör paneli</span>
        </div>
        <span className="environment-label">Yerel demo</span>
      </header>
      <main className="main-content">
        <section className="intro">
          <p className="eyebrow">Müşteri ilişkileri ve destek</p>
          <h1>{operator ? 'Operatör çalışma alanı' : 'Operatör girişi'}</h1>
          <p className="lead">
            {operator
              ? 'Müşterilerini ve destek taleplerini tek çalışma alanından yönet.'
              : 'CRM arayüzüne devam etmek için mevcut operatör hesabınla giriş yap.'}
          </p>
        </section>

        <section className="content-card">
          {operator ? (
            <>
            <div className="profile">
              <div className="profile-avatar" aria-hidden="true">
                {operator.name.slice(0, 1).toLocaleUpperCase('tr-TR')}
              </div>
              <div className="profile-details">
                <p className="eyebrow">Aktif oturum</p>
                <h2>{operator.name}</h2>
                <p>{operator.email}</p>
              </div>
              <div className="account-profile-actions">
                <button className="secondary-button" type="button"
                  onClick={() => setShowPasswordForm((open) => !open)}
                  disabled={signingOut}
                  aria-expanded={showPasswordForm}
                  aria-controls="operator-password-settings">
                  {showPasswordForm ? 'Parola formunu kapat' : 'Parolayı değiştir'}
                </button>
                <button className="secondary-button" type="button"
                  onClick={() => void signOut()} disabled={signingOut}>
                  {signingOut ? 'Çıkış yapılıyor…' : 'Çıkış yap'}
                </button>
              </div>
            </div>
            {showPasswordForm && (
              <div id="operator-password-settings">
                <ChangePasswordForm
                  onCancel={() => setShowPasswordForm(false)}
                  onSessionExpired={sessionExpired}
                />
              </div>
            )}
            </>
          ) : (
            <div>
              <LoginForm
                onAttempt={cancelPendingSessionCheck}
                onLogin={(current) => { setError(''); setShowPasswordForm(false); setOperator(current); }}
              />
              {checking && (
                <p role="status" className="loading">Mevcut oturum kontrol ediliyor…</p>
              )}
            </div>
          )}
          {error && <p role="alert" className="form-error">{error}</p>}
        </section>

        {operator && (
          <>
            <nav className="workspace-tabs" aria-label="CRM çalışma alanı">
              <button type="button" aria-pressed={activeWorkspace === 'customers'}
                onClick={() => setActiveWorkspace('customers')}>Müşteriler</button>
              <button type="button" aria-pressed={activeWorkspace === 'tickets'}
                onClick={() => setActiveWorkspace('tickets')}>Destek talepleri</button>
            </nav>
            {activeWorkspace === 'customers' ? (
              <CustomersPanel onSessionExpired={sessionExpired} />
            ) : (
              <TicketsPanel onSessionExpired={sessionExpired} />
            )}
          </>
        )}

        <div className="next-grid" aria-label="CRM modülleri">
          <article className="next-card">
            <span className="next-number">01</span>
            <h3>Müşteriler</h3>
            <p>{operator ? 'Müşteri listeleme, arama ve düzenleme ekranı aktif.' : 'Giriş yaptıktan sonra müşteri yönetimi kullanılabilir.'}</p>
          </article>
          <article className="next-card">
            <span className="next-number">02</span>
            <h3>Destek talepleri</h3>
            <p>{operator ? 'Talepleri takip et, durum ve önceliklerini güncelle.' : 'Giriş yaptıktan sonra destek talepleri kullanılabilir.'}</p>
          </article>
          <article className="next-card muted">
            <span className="next-number">03</span>
            <h3>AI önerileri</h3>
            <p>Talep ekranından analiz iste, öneriyi incele ve son kararı kendin ver.</p>
          </article>
        </div>
      </main>
      <footer className="footer">Mini CRM AI Ops · Portfolyo demosu</footer>
    </div>
  );
}
