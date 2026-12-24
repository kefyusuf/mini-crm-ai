import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
  ApiError,
  createCustomer,
  getCustomers,
  updateCustomer,
} from '../api/client';
import type { Customer, CustomerInput, CustomerPage } from '../api/client';
import { FieldError, fieldErrorAttributes } from '../components/FieldError';
import { StableResults } from '../components/StableResults';
import './customers.css';

function errorMessage(cause: unknown): string {
  return cause instanceof ApiError
    ? cause.message
    : 'İstek tamamlanamadı. Bağlantını kontrol ederek tekrar dene.';
}

export function CustomerForm({
  initial,
  onSaved,
  onCancel,
  onSessionExpired,
}: {
  initial: Customer | null;
  onSaved: () => void;
  onCancel: () => void;
  onSessionExpired: () => void;
}) {
  const [name, setName] = useState(initial?.name ?? '');
  const [email, setEmail] = useState(initial?.email ?? '');
  const [phone, setPhone] = useState(initial?.phone ?? '');
  const [notes, setNotes] = useState(initial?.notes ?? '');
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError('');
    setFields({});

    if (!name.trim()) {
      setFields({ name: ['Müşteri adı zorunludur.'] });
      return;
    }

    const input: CustomerInput = {
      name: name.trim(),
      email: email.trim() || null,
      phone: phone.trim() || null,
      notes: notes.trim() || null,
    };

    setSaving(true);
    try {
      if (initial) {
        await updateCustomer(initial.id, input);
      } else {
        await createCustomer(input);
      }
      onSaved();
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 401) {
        onSessionExpired();
        return;
      }
      if (cause instanceof ApiError) setFields(cause.fields);
      setError(errorMessage(cause));
    } finally {
      setSaving(false);
    }
  }

  return (
    <form className="customer-form" onSubmit={(event) => void submit(event)}>
      <h3>{initial ? 'Müşteriyi düzenle' : 'Yeni müşteri'}</h3>
      <p className="customer-muted">Yalnızca müşteri adı zorunludur. E-posta benzersiz olmalıdır.</p>
      {initial && <p className="customer-muted">Başka bir operatörün değişikliklerini görmeden kaydetmek üzerine yazabilir. Güncel kaydı görmek için formu kapatıp listeyi yenile.</p>}
      <div className="customer-fields">
        <div className="field">
          <label htmlFor="customer-name">Müşteri adı *</label>
          <input id="customer-name" required maxLength={160} value={name} disabled={saving}
            {...fieldErrorAttributes('customer-name', fields.name)}
            onChange={(event) => setName(event.target.value)} />
          <FieldError fieldId="customer-name" className="customer-field-error" messages={fields.name} />
        </div>
        <div className="field">
          <label htmlFor="customer-email">E-posta</label>
          <input id="customer-email" type="email" maxLength={255} value={email} disabled={saving}
            {...fieldErrorAttributes('customer-email', fields.email)}
            onChange={(event) => setEmail(event.target.value)} />
          <FieldError fieldId="customer-email" className="customer-field-error" messages={fields.email} />
        </div>
        <div className="field">
          <label htmlFor="customer-phone">Telefon</label>
          <input id="customer-phone" type="tel" maxLength={40} value={phone} disabled={saving}
            {...fieldErrorAttributes('customer-phone', fields.phone)}
            onChange={(event) => setPhone(event.target.value)} />
          <FieldError fieldId="customer-phone" className="customer-field-error" messages={fields.phone} />
        </div>
        <div className="field">
          <label htmlFor="customer-notes">Notlar</label>
          <textarea id="customer-notes" maxLength={5000} rows={3} value={notes} disabled={saving}
            {...fieldErrorAttributes('customer-notes', fields.notes)}
            onChange={(event) => setNotes(event.target.value)} />
          <FieldError fieldId="customer-notes" className="customer-field-error" messages={fields.notes} />
        </div>
      </div>
      {error && <p role="alert" className="form-error">{error}</p>}
      <div className="customer-actions">
        <button className="primary-button" disabled={saving} type="submit">
          {saving ? 'Kaydediliyor…' : initial ? 'Değişiklikleri kaydet' : 'Müşteri oluştur'}
        </button>
        <button className="secondary-button" disabled={saving} type="button" onClick={onCancel}>
          Vazgeç
        </button>
      </div>
    </form>
  );
}

export function CustomersPanel({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [searchDraft, setSearchDraft] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [result, setResult] = useState<CustomerPage | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editorOpen, setEditorOpen] = useState(false);
  const [editing, setEditing] = useState<Customer | null>(null);
  const onExpired = useRef(onSessionExpired);
  onExpired.current = onSessionExpired;

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');

    void getCustomers({ page, search }, controller.signal)
      .then((response) => {
        if (!controller.signal.aborted) setResult(response);
      })
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return;
        if (cause instanceof ApiError && cause.status === 401) {
          onExpired.current();
          return;
        }
        setError(errorMessage(cause));
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    return () => controller.abort();
  }, [page, search, revision]);

  function applySearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = searchDraft.trim();
    setPage(1);
    setSearch(value);
    setRevision((current) => current + 1);
  }

  function openEditor(customer: Customer | null) {
    setEditing(customer);
    setEditorOpen(true);
  }

  function saved() {
    setEditorOpen(false);
    setEditing(null);
    setSearch('');
    setSearchDraft('');
    setPage(1);
    setRevision((current) => current + 1);
  }

  return (
    <section className="customer-panel" aria-labelledby="customer-heading">
      <div className="customer-heading">
        <div>
          <p className="eyebrow">Müşteri yönetimi</p>
          <h2 id="customer-heading">Müşteriler</h2>
          <p className="customer-muted">Kayıtları ara, görüntüle ve güncelle.</p>
        </div>
        <button className="primary-button" type="button" onClick={() => openEditor(null)}>
          Yeni müşteri
        </button>
      </div>

      {editorOpen && (
        <div className="customer-editor">
          <CustomerForm
            key={editing?.id ?? 'new'}
            initial={editing}
            onSaved={saved}
            onCancel={() => setEditorOpen(false)}
            onSessionExpired={onSessionExpired}
          />
        </div>
      )}

      <form className="customer-search" onSubmit={applySearch} role="search">
        <label htmlFor="customer-search">Müşteri ara</label>
        <div className="customer-search-controls">
          <input id="customer-search" placeholder="Ad veya e-posta" maxLength={160}
            value={searchDraft} onChange={(event) => setSearchDraft(event.target.value)} />
          <button type="submit" className="secondary-button">Ara</button>
        </div>
      </form>

      <StableResults
        busy={loading}
        hasData={result !== null}
        loadingLabel="Müşteriler yükleniyor…"
        error={error}
        onRetry={() => setRevision((current) => current + 1)}
      >
        {result && (
          <>
            <p className="customer-count" role="status">
              {result.meta.total} müşteri bulundu
            </p>
            {result.data.length === 0 ? (
              <p className="customer-empty">
                {search ? 'Bu aramayla eşleşen müşteri yok.' : 'Henüz müşteri kaydı bulunmuyor.'}
              </p>
            ) : (
              <div className="customer-table-wrap">
                <table className="customer-table">
                  <thead>
                    <tr>
                      <th scope="col">Müşteri</th>
                      <th scope="col">E-posta</th>
                      <th scope="col">Telefon</th>
                      <th scope="col">İşlem</th>
                    </tr>
                  </thead>
                  <tbody>
                    {result.data.map((customer) => (
                      <tr key={customer.id}>
                        <td><strong>{customer.name}</strong><span className="customer-id">#{customer.id}</span></td>
                        <td>{customer.email ?? '—'}</td>
                        <td>{customer.phone ?? '—'}</td>
                        <td><button className="customer-edit-button" type="button"
                          disabled={loading}
                          onClick={() => openEditor(customer)} aria-label={customer.name + ' müşterisini düzenle'}>
                          Düzenle
                        </button></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <nav className="customer-pagination" aria-label="Müşteri sayfaları">
              <button className="secondary-button" type="button" disabled={loading || page <= 1}
                onClick={() => setPage((current) => Math.max(1, current - 1))}>Önceki</button>
              <span>Sayfa {result.meta.current_page} / {result.meta.last_page}</span>
              <button className="secondary-button" type="button"
                disabled={loading || page >= result.meta.last_page}
                onClick={() => setPage((current) => current + 1)}>Sonraki</button>
            </nav>
          </>
        )}
      </StableResults>
    </section>
  );
}
