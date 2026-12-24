import type { ReactNode } from 'react';
import './stable-results.css';

/**
 * Keeps the previous result set mounted during AJAX refresh.
 * Loading/error indicators are positioned over a reserved result region,
 * so removing and reinserting the table cannot move the surrounding page.
 */
export function StableResults({
  busy,
  hasData,
  loadingLabel,
  error,
  onRetry,
  variant = 'table',
  children,
}: {
  busy: boolean;
  hasData: boolean;
  loadingLabel: string;
  error?: string;
  onRetry?: () => void;
  variant?: 'table' | 'picker';
  children: ReactNode;
}) {
  const blocked = busy || Boolean(error);

  return (
    <div
      className={`stable-results stable-results--${variant}`}
      aria-busy={busy}
      data-busy={busy ? 'true' : 'false'}
    >
      {hasData ? (
        <div className="stable-results-content" inert={blocked}>
          {children}
        </div>
      ) : (
        <div className="stable-results-skeleton" aria-hidden="true">
          <span /><span /><span /><span />
        </div>
      )}
      {busy && (
        <div className="stable-results-progress" role="status" aria-live="polite">
          <span className="stable-results-pill">
            <span className="stable-results-spinner" aria-hidden="true" />
            {loadingLabel}
          </span>
        </div>
      )}
      {!busy && error && (
        <div className="stable-results-error-overlay" role="alert">
          <p className="form-error">{error}</p>
          {onRetry && (
            <button className="secondary-button" type="button" onClick={onRetry}>
              Tekrar dene
            </button>
          )}
        </div>
      )}
    </div>
  );
}
