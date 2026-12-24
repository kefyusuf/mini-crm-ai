import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
  ApiError,
  createTicket,
  getCustomers,
  getTicket,
  getTickets,
  updateTicket,
} from '../api/client';
import type {
  Customer,
  CustomerPage,
  Ticket,
  TicketPage,
  TicketPriority,
  TicketStatus,
} from '../api/client';
import { FieldError, fieldErrorAttributes } from '../components/FieldError';
import { StableResults } from '../components/StableResults';
import { TicketAnalysisPanel } from './TicketAnalysisPanel';
import './tickets.css';

const STATUS_LABELS: Record<TicketStatus, string> = {
  open: 'Açık',
  in_progress: 'İşlemde',
  resolved: 'Çözüldü',
};

const PRIORITY_LABELS: Record<TicketPriority, string> = {
  low: 'Düşük',
  normal: 'Normal',
  high: 'Yüksek',
};

function messageFrom(error: unknown): string {
  return error instanceof ApiError
    ? error.message
    : 'Bağlantı kurulamadı. Lütfen tekrar dene.';
}

export function TicketCreateForm({
  onSaved,
  onCancel,
  onSessionExpired,
}: {
  onSaved: () => void;
  onCancel: () => void;
  onSessionExpired: () => void;
}) {
  const [customerQueryDraft, setCustomerQueryDraft] = useState('');
  const [customerQuery, setCustomerQuery] = useState('');
  const [customerPage, setCustomerPage] = useState(1);
  const [customerRevision, setCustomerRevision] = useState(0);
  const [customerResults, setCustomerResults] = useState<CustomerPage | null>(null);
  const [loadingCustomers, setLoadingCustomers] = useState(true);
  const [customerError, setCustomerError] = useState('');
  const [selectedCustomer, setSelectedCustomer] = useState<Customer | null>(null);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<TicketPriority>('normal');
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [error, setError] = useState('');
  const [saving, setSaving] = useState(false);
  const onExpired = useRef(onSessionExpired);
  onExpired.current = onSessionExpired;

  useEffect(() => {
    const controller = new AbortController();
    setLoadingCustomers(true);
    setCustomerError('');

    void getCustomers({ page: customerPage, search: customerQuery }, controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setCustomerResults(data);
      })
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return;
        if (cause instanceof ApiError && cause.status === 401) {
          onExpired.current();
          return;
        }
        setCustomerError(messageFrom(cause));
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingCustomers(false);
      });

    return () => controller.abort();
  }, [customerPage, customerQuery, customerRevision]);

  function searchCustomers(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setCustomerPage(1);
    setCustomerQuery(customerQueryDraft.trim());
    setCustomerRevision((value) => value + 1);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError('');
    setFields({});

    const invalid: Record<string, string[]> = {};
    if (!selectedCustomer) invalid.customer_id = ['Önce bir müşteri seç.'];
    if (!subject.trim()) invalid.subject = ['Konu zorunludur.'];
    if (!description.trim()) invalid.description = ['Açıklama zorunludur.'];
    if (Object.keys(invalid).length) {
      setFields(invalid);
      return;
    }

    setSaving(true);
    try {
      // Only fields accepted by StoreTicketRequest; the API defaults status to open.
      await createTicket({
        customer_id: selectedCustomer!.id,
        subject: subject.trim(),
        description: description.trim(),
        priority,
      });
      onSaved();
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 401) {
        onSessionExpired();
        return;
      }
      if (cause instanceof ApiError) setFields(cause.fields);
      setError(messageFrom(cause));
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="ticket-editor">
      <div>
        <h3>Yeni destek talebi</h3>
        <p className="ticket-muted">Talep, seçtiğin mevcut müşteriyle ilişkilendirilir.</p>
      </div>

      <div className="ticket-customer-picker">
        <h4>Müşteri seç *</h4>
        <form className="ticket-search" role="search" onSubmit={searchCustomers}>
          <label htmlFor="ticket-customer-search">Ad veya e-posta ile müşteri ara</label>
          <div className="ticket-search-controls">
            <input id="ticket-customer-search" maxLength={160}
              placeholder="Müşteri araması" value={customerQueryDraft}
              {...fieldErrorAttributes('ticket-customer-search', fields.customer_id)}
              onChange={(event) => setCustomerQueryDraft(event.target.value)} />
            <button type="submit" className="secondary-button">Bul</button>
          </div>
        </form>
        {selectedCustomer && (
          <p className="ticket-selected" role="status">
            Seçili müşteri: <strong>{selectedCustomer.name} (#{selectedCustomer.id})</strong>
          </p>
        )}
        <FieldError fieldId="ticket-customer-search" className="ticket-field-error" messages={fields.customer_id} />
        <StableResults
          busy={loadingCustomers}
          hasData={customerResults !== null}
          loadingLabel="Müşteriler yükleniyor…"
          error={customerError}
          onRetry={() => setCustomerRevision((value) => value + 1)}
          variant="picker"
        >
          {customerResults && (
            <>
              {customerResults.data.length ? (
                <ul className="ticket-customer-list" aria-label="Müşteri sonuçları">
                  {customerResults.data.map((customer) => (
                    <li key={customer.id}>
                      <button type="button" disabled={saving || loadingCustomers}
                        aria-pressed={selectedCustomer?.id === customer.id}
                        onClick={() => setSelectedCustomer(customer)}>
                        <strong>{customer.name}</strong>
                        <span>{customer.email ?? 'E-posta yok'} · #{customer.id}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="ticket-muted">
                  {customerQuery ? 'Eşleşen müşteri yok. Aramayı değiştir.' :
                    'Henüz müşteri yok. Önce Müşteriler ekranından kayıt oluştur.'}
                </p>
              )}
              {customerResults.meta.last_page > 1 && (
                <nav className="ticket-pager" aria-label="Müşteri seçim sayfaları">
                  <button type="button" className="secondary-button"
                    disabled={loadingCustomers || customerPage <= 1}
                    onClick={() => setCustomerPage((p) => Math.max(p - 1, 1))}>Önceki</button>
                  <span>{customerResults.meta.current_page} / {customerResults.meta.last_page}</span>
                  <button type="button" className="secondary-button"
                    disabled={loadingCustomers || customerPage >= customerResults.meta.last_page}
                    onClick={() => setCustomerPage((p) => p + 1)}>Sonraki</button>
                </nav>
              )}
            </>
          )}
        </StableResults>
      </div>

      <form className="ticket-form" onSubmit={(event) => void submit(event)}>
        <div className="field">
          <label htmlFor="ticket-subject">Konu *</label>
          <input id="ticket-subject" required maxLength={200} value={subject} disabled={saving}
            {...fieldErrorAttributes('ticket-subject', fields.subject)}
            onChange={(event) => setSubject(event.target.value)} />
          <FieldError fieldId="ticket-subject" className="ticket-field-error" messages={fields.subject} />
        </div>
        <div className="field">
          <label htmlFor="ticket-description">Açıklama *</label>
          <textarea id="ticket-description" required rows={4} maxLength={5000}
            value={description} disabled={saving}
            {...fieldErrorAttributes('ticket-description', fields.description)}
            onChange={(event) => setDescription(event.target.value)} />
          <FieldError fieldId="ticket-description" className="ticket-field-error" messages={fields.description} />
        </div>
        <div className="field">
          <label htmlFor="ticket-priority">Öncelik</label>
          <select id="ticket-priority" value={priority} disabled={saving}
            {...fieldErrorAttributes('ticket-priority', fields.priority)}
            onChange={(event) => setPriority(event.target.value as TicketPriority)}>
            {(Object.keys(PRIORITY_LABELS) as TicketPriority[]).map((value) => (
              <option key={value} value={value}>{PRIORITY_LABELS[value]}</option>
            ))}
          </select>
          <FieldError fieldId="ticket-priority" className="ticket-field-error" messages={fields.priority} />
        </div>
        {error && <p role="alert" className="form-error">{error}</p>}
        <div className="ticket-actions">
          <button className="primary-button" type="submit" disabled={saving || !selectedCustomer}>
            {saving ? 'Oluşturuluyor…' : 'Talep oluştur'}
          </button>
          <button type="button" className="secondary-button"
            disabled={saving} onClick={onCancel}>Vazgeç</button>
        </div>
      </form>
    </div>
  );
}

export function TicketUpdateForm({
  ticket,
  onSaved,
  onCancel,
  onSessionExpired,
}: {
  ticket: Ticket;
  onSaved: () => void;
  onCancel: () => void;
  onSessionExpired: () => void;
}) {
  const [status, setStatus] = useState<TicketStatus>(ticket.status);
  const [priority, setPriority] = useState<TicketPriority>(ticket.priority);
  const [version, setVersion] = useState(ticket.version);
  const [conflict, setConflict] = useState(false);
  const [reloading, setReloading] = useState(false);
  const [error, setError] = useState('');
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [saving, setSaving] = useState(false);
  const busy = saving || reloading;

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || conflict) return;
    setError('');
    setFields({});
    setSaving(true);
    try {
      // PATCH deliberately excludes customer_id, subject and description.
      await updateTicket(ticket.id, { version, status, priority });
      onSaved();
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 401) {
        onSessionExpired();
        return;
      }
      if (cause instanceof ApiError && cause.status === 409) {
        setConflict(true);
        setError('Talep başka bir oturumda değiştirildi. Düzenlemeden önce güncel talebi yükle.');
        return;
      }
      if (cause instanceof ApiError) setFields(cause.fields);
      setError(messageFrom(cause));
    } finally {
      setSaving(false);
    }
  }

  async function reloadCurrent() {
    setReloading(true);
    setError('');
    try {
      const latest = await getTicket(ticket.id);
      setStatus(latest.status);
      setPriority(latest.priority);
      setVersion(latest.version);
      setConflict(false);
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 401) {
        onSessionExpired();
        return;
      }
      setError(messageFrom(cause));
    } finally {
      setReloading(false);
    }
  }

  return (
    <form className="ticket-form ticket-editor" onSubmit={(event) => void submit(event)}>
      <h3>Talep #{ticket.id} — durum güncelle</h3>
      <p className="ticket-muted"><strong>{ticket.subject}</strong> · {ticket.customer.name}</p>
      <p className="ticket-muted">
        Konu, açıklama ve müşteri ilişkisi bu aşamada değiştirilemez.
      </p>
      <div className="field">
        <label htmlFor="edit-ticket-status">Durum</label>
        <select id="edit-ticket-status" value={status} disabled={busy || conflict}
          {...fieldErrorAttributes('edit-ticket-status', fields.status)}
          onChange={(event) => setStatus(event.target.value as TicketStatus)}>
          {(Object.keys(STATUS_LABELS) as TicketStatus[]).map((value) => (
            <option key={value} value={value}>{STATUS_LABELS[value]}</option>
          ))}
        </select>
        <FieldError fieldId="edit-ticket-status" className="ticket-field-error" messages={fields.status} />
      </div>
      <div className="field">
        <label htmlFor="edit-ticket-priority">Öncelik</label>
        <select id="edit-ticket-priority" value={priority} disabled={busy || conflict}
          {...fieldErrorAttributes('edit-ticket-priority', fields.priority)}
          onChange={(event) => setPriority(event.target.value as TicketPriority)}>
          {(Object.keys(PRIORITY_LABELS) as TicketPriority[]).map((value) => (
            <option key={value} value={value}>{PRIORITY_LABELS[value]}</option>
          ))}
        </select>
        <FieldError fieldId="edit-ticket-priority" className="ticket-field-error" messages={fields.priority} />
      </div>
      {error && <p role="alert" className="form-error">{error}</p>}
      <div className="ticket-actions">
        {conflict && (
          <button type="button" className="secondary-button" disabled={busy} onClick={() => void reloadCurrent()}>
            {reloading ? 'Güncel talep yükleniyor…' : 'Güncel talebi yükle'}
          </button>
        )}
        <button type="submit" className="primary-button" disabled={busy || conflict}>
          {saving ? 'Kaydediliyor…' : 'Değişiklikleri kaydet'}
        </button>
        <button type="button" className="secondary-button" disabled={busy} onClick={onCancel}>
          Vazgeç
        </button>
      </div>
    </form>
  );
}

export function TicketRowActions({
  ticket,
  disabled,
  onEdit,
  onAnalyze,
}: {
  ticket: Ticket;
  disabled: boolean;
  onEdit: () => void;
  onAnalyze: () => void;
}) {
  return (
    <div className="ticket-row-actions">
      <button type="button" className="ticket-edit-button" disabled={disabled}
        aria-label={ticket.subject + ' talebini güncelle'} onClick={onEdit}>
        Güncelle
      </button>
      <button type="button" className="ticket-edit-button" disabled={disabled}
        aria-label={ticket.subject + ' talebini analiz et'} onClick={onAnalyze}>
        Analiz
      </button>
    </div>
  );
}

type Editor =
  | { kind: 'create' }
  | { kind: 'update'; ticket: Ticket }
  | { kind: 'analysis'; ticket: Ticket };

export function TicketsPanel({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState<TicketStatus | 'all'>('all');
  const [revision, setRevision] = useState(0);
  const [data, setData] = useState<TicketPage | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [editor, setEditor] = useState<Editor | null>(null);
  const onExpired = useRef(onSessionExpired);
  onExpired.current = onSessionExpired;

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');
    void getTickets({ page, status: statusFilter }, controller.signal)
      .then((response) => {
        if (controller.signal.aborted) return;

        const lastPage = Math.max(1, response.meta.last_page);
        if (page > lastPage) {
          setPage(lastPage);
          return;
        }

        setData(response);
        setLoading(false);
      })
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return;
        setLoading(false);
        if (cause instanceof ApiError && cause.status === 401) {
          onExpired.current();
          return;
        }
        setError(messageFrom(cause));
      });

    return () => controller.abort();
  }, [page, statusFilter, revision]);

  function saved() {
    const wasCreate = editor?.kind === 'create';
    setEditor(null);
    if (wasCreate) {
      setPage(1);
      setStatusFilter('all');
    }
    setRevision((current) => current + 1);
  }

  return (
    <section className="ticket-panel" aria-labelledby="ticket-heading">
      <div className="ticket-heading">
        <div>
          <p className="eyebrow">Destek yönetimi</p>
          <h2 id="ticket-heading">Destek talepleri</h2>
          <p className="ticket-muted">Müşteri taleplerini ve işlem durumlarını takip et.</p>
        </div>
        <button type="button" className="primary-button" onClick={() => setEditor({ kind: 'create' })}>
          Yeni talep
        </button>
      </div>

      {editor && (
        <div className="ticket-editor-wrap">
          {editor.kind === 'create' ? (
            <TicketCreateForm key="create" onSaved={saved}
              onCancel={() => setEditor(null)} onSessionExpired={onSessionExpired} />
          ) : editor.kind === 'update' ? (
            <TicketUpdateForm key={editor.ticket.id} ticket={editor.ticket}
              onSaved={saved} onCancel={() => setEditor(null)}
              onSessionExpired={onSessionExpired} />
          ) : (
            <TicketAnalysisPanel key={editor.ticket.id} ticket={editor.ticket}
              onCancel={() => setEditor(null)}
              onSessionExpired={onSessionExpired} />
          )}
        </div>
      )}

      <div className="ticket-filter">
        <label htmlFor="ticket-status-filter">Duruma göre filtrele</label>
        <select id="ticket-status-filter" value={statusFilter}
          onChange={(event) => {
            setStatusFilter(event.target.value as TicketStatus | 'all');
            setPage(1);
          }}>
          <option value="all">Tümü</option>
          {(Object.keys(STATUS_LABELS) as TicketStatus[]).map((value) => (
            <option key={value} value={value}>{STATUS_LABELS[value]}</option>
          ))}
        </select>
      </div>

      <StableResults
        busy={loading}
        hasData={data !== null}
        loadingLabel="Talepler yükleniyor…"
        error={error}
        onRetry={() => setRevision((r) => r + 1)}
      >
        {data && (
          <>
            <p className="ticket-count" role="status">{data.meta.total} talep bulundu</p>
            {data.meta.total === 0 ? (
              <p className="ticket-empty">
                {statusFilter !== 'all' ? 'Bu durumda talep bulunmuyor.' : 'Henüz destek talebi bulunmuyor.'}
              </p>
            ) : (
              <div className="ticket-table-wrap">
                <table className="ticket-table">
                  <thead>
                    <tr>
                      <th scope="col">Talep</th>
                      <th scope="col">Müşteri</th>
                      <th scope="col">Durum</th>
                      <th scope="col">Öncelik</th>
                      <th scope="col">İşlem</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.data.map((ticket) => (
                      <tr key={ticket.id}>
                        <td>
                          <details>
                            <summary>{ticket.subject} <span className="ticket-id">#{ticket.id}</span></summary>
                            <p className="ticket-description">{ticket.description}</p>
                          </details>
                        </td>
                        <td>{ticket.customer.name}</td>
                        <td><span className="ticket-tag">{STATUS_LABELS[ticket.status]}</span></td>
                        <td>{PRIORITY_LABELS[ticket.priority]}</td>
                        <td>
                          <TicketRowActions ticket={ticket} disabled={loading}
                            onEdit={() => setEditor({ kind: 'update', ticket })}
                            onAnalyze={() => setEditor({ kind: 'analysis', ticket })} />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <nav className="ticket-pager" aria-label="Talep sayfaları">
              <button type="button" className="secondary-button" disabled={loading || page <= 1}
                onClick={() => setPage((p) => Math.max(p - 1, 1))}>Önceki</button>
              <span>Sayfa {data.meta.current_page} / {data.meta.last_page}</span>
              <button type="button" className="secondary-button"
                disabled={loading || page >= data.meta.last_page}
                onClick={() => setPage((p) => p + 1)}>Sonraki</button>
            </nav>
          </>
        )}
      </StableResults>
    </section>
  );
}
