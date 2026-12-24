import { useEffect, useRef, useState } from 'react';
import {
  AnalysisRequestTimeout,
  ApiError,
  getLatestTicketAnalysis,
  getTicketAnalysis,
  startTicketAnalysis,
} from '../api/client';
import type {
  Ticket,
  TicketAnalysis,
  TicketAnalysisCategory,
  TicketAnalysisStatus,
  TicketPriority,
} from '../api/client';

export const ANALYSIS_POLL_INTERVAL_MS = 3000;
export const ANALYSIS_MAX_POLLS = 20;

const STATUS_LABELS: Record<TicketAnalysisStatus, string> = {
  pending: 'Sırada',
  processing: 'İşleniyor',
  completed: 'Tamamlandı',
  failed: 'Başarısız',
};

const CATEGORY_LABELS: Record<TicketAnalysisCategory, string> = {
  general: 'Genel',
  technical: 'Teknik',
  billing: 'Faturalandırma',
};

const PRIORITY_LABELS: Record<TicketPriority, string> = {
  low: 'Düşük',
  normal: 'Normal',
  high: 'Yüksek',
};

export function isTerminalAnalysisStatus(status: TicketAnalysisStatus): boolean {
  return status === 'completed' || status === 'failed';
}

/** Active jobs must only be polled, never accidentally submitted twice. */
export function canStartNewAnalysis(analysis: TicketAnalysis | null): boolean {
  return analysis === null || isTerminalAnalysisStatus(analysis.status);
}

function messageFrom(error: unknown): string {
  return error instanceof ApiError
    ? error.message
    : 'Analiz isteği tamamlanamadı. Bağlantıyı kontrol edip tekrar dene.';
}

/** Render server-provided fields as plain React text, never injected HTML. */
export function TicketAnalysisResult({ analysis }: { analysis: TicketAnalysis }) {
  return (
    <section className="ticket-analysis-result" aria-label="Analiz durumu ve önerileri">
      <p role="status" className="ticket-analysis-state">
        Durum: <strong>{STATUS_LABELS[analysis.status]}</strong>
        <span className="ticket-id"> · Analiz #{analysis.id}</span>
      </p>
      {analysis.status === 'completed' && <p className="ticket-muted">
        {analysis.provenance?.kind === 'model'
          ? `Model destekli sonuç · ${analysis.provenance.provider} · ${analysis.provenance.model ?? ''} · ${analysis.provenance.prompt_revision}`
          : 'Sentetik sonuç · çevrimdışı demo sağlayıcısı'}
      </p>}

      {analysis.status === 'completed' && (
        <div className="ticket-analysis-suggestion">
          <h4>Analiz önerisi</h4>
          <p className="ticket-analysis-summary">
            {analysis.summary ?? 'Özet sağlanmadı.'}
          </p>
          <dl className="ticket-analysis-fields">
            <div>
              <dt>Kategori önerisi</dt>
              <dd>{analysis.suggested_category
                ? CATEGORY_LABELS[analysis.suggested_category] ?? 'Belirtilmedi'
                : 'Belirtilmedi'}</dd>
            </div>
            <div>
              <dt>Öncelik önerisi</dt>
              <dd>{analysis.suggested_priority
                ? PRIORITY_LABELS[analysis.suggested_priority] ?? 'Belirtilmedi'
                : 'Belirtilmedi'}</dd>
            </div>
          </dl>
          <p className="ticket-muted">
            Bu bir öneridir. Talebin durumu ve önceliği otomatik değiştirilmez.
          </p>
        </div>
      )}

      {analysis.status === 'failed' && (
        <p role="alert" className="ticket-analysis-failed">
          Analiz tamamlanamadı. Yeni bir analiz başlatmadan önce kuyruk durumunu kontrol et.
        </p>
      )}
    </section>
  );
}

type PollState = 'idle' | 'polling' | 'timeout' | 'error';
type LookupState = 'loading' | 'ready' | 'error';

export function TicketAnalysisPanel({
  ticket,
  onCancel,
  onSessionExpired,
}: {
  ticket: Ticket;
  onCancel: () => void;
  onSessionExpired: () => void;
}) {
  const [analysis, setAnalysis] = useState<TicketAnalysis | null>(null);
  const [starting, setStarting] = useState(false);
  const [lookupState, setLookupState] = useState<LookupState>('loading');
  const [lookupRevision, setLookupRevision] = useState(0);
  const [pollState, setPollState] = useState<PollState>('idle');
  const [pollRevision, setPollRevision] = useState(0);
  const [error, setError] = useState('');
  const onExpired = useRef(onSessionExpired);
  const startController = useRef<AbortController | null>(null);
  onExpired.current = onSessionExpired;

  const analysisId = analysis && !isTerminalAnalysisStatus(analysis.status) ? analysis.id : null;
  const canStart = lookupState === 'ready' && canStartNewAnalysis(analysis);

  useEffect(() => {
    return () => startController.current?.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    setLookupState('loading');
    setAnalysis(null);
    setPollState('idle');
    setError('');
    void getLatestTicketAnalysis(ticket.id, controller.signal)
      .then((latest) => {
        if (controller.signal.aborted) return;
        setAnalysis(latest);
        setLookupState('ready');
      })
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return;
        setLookupState('error');
        if (cause instanceof ApiError && cause.status === 401) {
          onExpired.current();
          return;
        }
        setError('Kayıtlı analiz kontrol edilemedi. Yeniden kontrol et.');
      });

    return () => controller.abort();
  }, [lookupRevision, ticket.id]);

  useEffect(() => {
    if (analysisId === null) return;

    let active = true;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;
    let attempts = 0;
    setPollState('polling');

    const poll = async (): Promise<void> => {
      const currentController = new AbortController();
      controller = currentController;
      try {
        const response = await getTicketAnalysis(ticket.id, analysisId, currentController.signal);
        if (!active) return;
        if (response.id !== analysisId) {
          throw new Error('Unexpected analysis ID');
        }
        setAnalysis(response);

        if (isTerminalAnalysisStatus(response.status)) {
          setPollState('idle');
          return;
        }

        attempts += 1;
        if (attempts >= ANALYSIS_MAX_POLLS) {
          setPollState('timeout');
          return;
        }

        timer = setTimeout(() => { void poll(); }, ANALYSIS_POLL_INTERVAL_MS);
      } catch (cause) {
        if (!active || currentController.signal.aborted) return;
        setPollState('error');
        if (cause instanceof ApiError && cause.status === 401) {
          onExpired.current();
          return;
        }
        setError(cause instanceof AnalysisRequestTimeout
          ? 'Durum isteği zaman aşımına uğradı. Mevcut analizi yeniden kontrol edebilirsin.'
          : messageFrom(cause));
      }
    };

    void poll();

    return () => {
      active = false;
      if (timer !== undefined) clearTimeout(timer);
      controller?.abort();
    };
  }, [analysisId, pollRevision, ticket.id]);

  async function start(): Promise<void> {
    if (startController.current !== null || !canStart) return;

    const controller = new AbortController();
    startController.current = controller;
    setStarting(true);
    setError('');
    setPollState('idle');

    try {
      const response = await startTicketAnalysis(ticket.id, controller.signal);
      if (controller.signal.aborted) return;
      // Only an allowlisted partial response is returned by POST. GET fills
      // in suggestion fields; until then no invented data is displayed.
      setAnalysis({
        id: response.id,
        status: response.status,
        summary: null,
        suggested_category: null,
        suggested_priority: null,
        error_code: null,
        created_at: null,
        completed_at: null,
      });
      setPollRevision((value) => value + 1);
    } catch (cause) {
      if (controller.signal.aborted) return;
      if (cause instanceof ApiError && cause.status === 401) {
        onExpired.current();
        return;
      }
      if (cause instanceof ApiError && cause.status === 409) {
        // Another request owns the active slot: read and follow it, never POST again.
        setLookupRevision((value) => value + 1);
      } else if (cause instanceof AnalysisRequestTimeout) {
        setLookupState('error');
        setError('Analiz başlatma isteği zaman aşımına uğradı. Sunucu isteği kabul etmiş olabilir.');
      } else {
        setError(messageFrom(cause));
      }
    } finally {
      if (!controller.signal.aborted) setStarting(false);
      if (startController.current === controller) startController.current = null;
    }
  }

  function resumePolling(): void {
    if (analysisId === null || pollState === 'polling') return;
    setError('');
    setPollRevision((value) => value + 1);
  }

  return (
    <section className="ticket-analysis" aria-label="Talep analizi">
      <div>
        <h3>Talep #{ticket.id} — analiz</h3>
        <p className="ticket-muted"><strong>{ticket.subject}</strong> · {ticket.customer.name}</p>
        <p className="ticket-muted">
            Varsayılan demo sağlayıcısı sentetiktir. Sonucun sağlayıcı bilgisi
            analiz kaydında gösterilir; tüm öneriler operatör incelemesi içindir.
        </p>
      </div>

      {analysis && <TicketAnalysisResult analysis={analysis} />}
      {lookupState === 'loading' && (
        <p role="status" className="ticket-analysis-hint">Mevcut analiz kontrol ediliyor…</p>
      )}

      {pollState === 'polling' && (
        <p role="status" className="ticket-analysis-hint">Analiz durumu kontrol ediliyor…</p>
      )}
      {pollState === 'timeout' && (
        <p role="status" className="ticket-analysis-hint">
          Durum sorgulama sınırına ulaşıldı. Analiz sunucuda devam ediyor olabilir;
          yeni iş başlatmadan mevcut kaydı kontrol et.
        </p>
      )}
      {error && <p role="alert" className="form-error">{error}</p>}

      <div className="ticket-actions">
        {canStartNewAnalysis(analysis) && (
          <button type="button" className="primary-button"
            disabled={starting || !canStart} onClick={() => { void start(); }}>
            {starting ? 'Analiz başlatılıyor…' : analysis ? 'Yeni analiz başlat' : 'Analiz başlat'}
          </button>
        )}
        {lookupState === 'error' && (
          <button type="button" className="secondary-button" onClick={() => setLookupRevision((value) => value + 1)}>
            Mevcut analizi yeniden kontrol et
          </button>
        )}
        {analysis !== null && !isTerminalAnalysisStatus(analysis.status)
          && (pollState === 'timeout' || pollState === 'error') && (
          <button type="button" className="secondary-button" onClick={resumePolling}>
            Durumu yeniden kontrol et
          </button>
        )}
        <button type="button" className="secondary-button" onClick={onCancel}>
          Kapat
        </button>
      </div>
    </section>
  );
}
