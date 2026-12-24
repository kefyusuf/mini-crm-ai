import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import type { Ticket, TicketAnalysis } from '../api/client';
import {
  ANALYSIS_MAX_POLLS,
  ANALYSIS_POLL_INTERVAL_MS,
  canStartNewAnalysis,
  isTerminalAnalysisStatus,
  TicketAnalysisPanel,
  TicketAnalysisResult,
} from './TicketAnalysisPanel';

const ticket: Ticket = {
  id: 17,
  customer_id: 42,
  subject: 'Synthetic ticket',
  description: 'Synthetic ticket description',
  status: 'open',
  priority: 'high',
  version: 1,
  customer: { id: 42, name: 'Example Customer' },
  created_at: null,
  updated_at: null,
};

const completed: TicketAnalysis = {
  id: 81,
  status: 'completed',
  summary: 'Synthetic analysis only. Operator review required.',
  suggested_category: 'general',
  suggested_priority: 'normal',
  error_code: null,
  created_at: null,
  completed_at: null,
};

describe('ticket analysis operator panel', () => {
  it('distinguishes a model result from historical synthetic records', () => {
    const html = renderToStaticMarkup(<TicketAnalysisResult analysis={{ ...completed,
      provenance: { kind: 'model', provider: 'openai', model: 'test-model', prompt_revision: 'support-v1' },
    }} />);
    expect(html).toContain('Model destekli sonuç');
    expect(html).toContain('test-model');
    expect(html).not.toContain('Sentetik sonuç');
  });
  it('starts empty with an explicit action and a clearly synthetic provider disclaimer', () => {
    const html = renderToStaticMarkup(
      <TicketAnalysisPanel
        ticket={ticket}
        onCancel={() => {}}
        onSessionExpired={() => {}}
      />,
    );

    expect(html).toContain('Talep #17');
    expect(html).toContain('Analiz başlat');
    expect(html).toContain('Varsayılan demo sağlayıcısı sentetiktir');
    expect(html).not.toContain('Synthetic analysis only');
    expect(html).not.toContain('Önceliği kaydet');
  });

  it('renders completed results as suggestions without an automatic ticket update', () => {
    const html = renderToStaticMarkup(<TicketAnalysisResult analysis={completed} />);

    expect(html).toContain('Tamamlandı');
    expect(html).toContain('Synthetic analysis only');
    expect(html).toContain('Genel');
    expect(html).toContain('Normal');
    expect(html).toContain('Analiz önerisi');
    expect(html).not.toContain('Değişiklikleri kaydet');
    expect(html).not.toContain('Güncelle');
  });

  it('renders distinct pending, processing, failed statuses and hides suggestions on failure', () => {
    for (const [status, text] of [
      ['pending', 'Sırada'],
      ['processing', 'İşleniyor'],
      ['failed', 'Başarısız'],
    ] as const) {
      const html = renderToStaticMarkup(
        <TicketAnalysisResult analysis={{
          ...completed,
          status,
          summary: null,
          suggested_priority: null,
          suggested_category: null,
          error_code: status === 'failed' ? 'analysis_abandoned' : null,
        }} />,
      );
      expect(html).toContain(text);
      expect(html).not.toContain('Synthetic analysis only');
    }
  });

  it('escapes model-derived summary text rather than inserting HTML', () => {
    const html = renderToStaticMarkup(
      <TicketAnalysisResult analysis={{ ...completed, summary: '<script>attack()</script>' }} />,
    );
    expect(html).toContain('&lt;script&gt;attack()&lt;/script&gt;');
    expect(html).not.toContain('<script>');
  });

  it('bounds polling and distinguishes active and terminal states', () => {
    expect(ANALYSIS_POLL_INTERVAL_MS).toBe(3000);
    expect(ANALYSIS_MAX_POLLS).toBe(20);
    expect(canStartNewAnalysis(null)).toBe(true);
    expect(canStartNewAnalysis({ ...completed, status: 'pending' })).toBe(false);
    expect(canStartNewAnalysis({ ...completed, status: 'processing' })).toBe(false);
    expect(canStartNewAnalysis(completed)).toBe(true);
    expect(canStartNewAnalysis({ ...completed, status: 'failed' })).toBe(true);
    expect(isTerminalAnalysisStatus('pending')).toBe(false);
    expect(isTerminalAnalysisStatus('processing')).toBe(false);
    expect(isTerminalAnalysisStatus('completed')).toBe(true);
    expect(isTerminalAnalysisStatus('failed')).toBe(true);
  });
});
