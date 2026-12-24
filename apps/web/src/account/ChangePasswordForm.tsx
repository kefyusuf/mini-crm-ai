import { useState } from 'react';
import type { FormEvent } from 'react';
import { ApiError, changePassword } from '../api/client';
import './account.css';

export function ChangePasswordForm({
  onCancel,
  onSessionExpired,
}: {
  onCancel: () => void;
  onSessionExpired: () => void;
}) {
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [success, setSuccess] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting) return;
    setError('');
    setFieldErrors({});
    setSuccess(false);

    if (newPassword !== confirmation) {
      setFieldErrors({ password: ['Yeni parola ve tekrarı eşleşmiyor.'] });
      return;
    }

    if (newPassword === currentPassword) {
      setFieldErrors({ password: ['Yeni parola mevcut paroladan farklı olmalı.'] });
      return;
    }

    setSubmitting(true);
    try {
      await changePassword({
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmation,
      });
      // Do not retain any password values after a successful write.
      setCurrentPassword('');
      setNewPassword('');
      setConfirmation('');
      setSuccess(true);
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 401) {
        onSessionExpired();
        return;
      }
      if (cause instanceof ApiError) {
        setFieldErrors(cause.fields);
        setError(
          cause.status === 422
            ? 'Parola bilgilerini kontrol et.'
            : cause.message,
        );
      } else {
        setError('İstek tamamlanamadı. Tekrar dene.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form className="account-password-form" onSubmit={(event) => void submit(event)}>
      <h3>Parolayı değiştir</h3>
      <p className="account-password-note">
        En az 12 karakter kullan. Mevcut parolanı bilmen gerekiyor.
      </p>

      <div className="field">
        <label htmlFor="current-operator-password">Mevcut parola</label>
        <input
          id="current-operator-password"
          type="password"
          autoComplete="current-password"
          value={currentPassword}
          onChange={(event) => setCurrentPassword(event.target.value)}
          required
          disabled={submitting}
          aria-invalid={Boolean(fieldErrors.current_password?.length)}
        />
        {fieldErrors.current_password && (
          <p role="alert" className="account-password-field-error">
            Mevcut parola doğrulanamadı.
          </p>
        )}
      </div>

      <div className="field">
        <label htmlFor="new-operator-password">Yeni parola</label>
        <input
          id="new-operator-password"
          type="password"
          autoComplete="new-password"
          minLength={12}
          maxLength={255}
          value={newPassword}
          onChange={(event) => setNewPassword(event.target.value)}
          required
          disabled={submitting}
          aria-invalid={Boolean(fieldErrors.password?.length)}
        />
        {fieldErrors.password && (
          <p role="alert" className="account-password-field-error">
            Yeni parola en az 12 karakter olmalı, tekrarıyla eşleşmeli
            ve mevcut paroladan farklı olmalı.
          </p>
        )}
      </div>

      <div className="field">
        <label htmlFor="confirm-operator-password">Yeni parolayı tekrar et</label>
        <input
          id="confirm-operator-password"
          type="password"
          autoComplete="new-password"
          minLength={12}
          maxLength={255}
          value={confirmation}
          onChange={(event) => setConfirmation(event.target.value)}
          required
          disabled={submitting}
        />
      </div>

      {success && (
        <p role="status" className="account-password-success">
          Parolan güncellendi. Mevcut oturumun açık.
        </p>
      )}
      {error && <p role="alert" className="form-error">{error}</p>}

      <div className="account-password-actions">
        <button className="primary-button" type="submit" disabled={submitting}>
          {submitting ? 'Parola güncelleniyor…' : 'Parolayı kaydet'}
        </button>
        <button className="secondary-button" type="button" disabled={submitting}
          onClick={onCancel}>Kapat</button>
      </div>
    </form>
  );
}
