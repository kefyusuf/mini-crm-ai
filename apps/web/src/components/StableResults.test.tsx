import { describe, expect, it } from 'vitest';
import { renderToStaticMarkup } from 'react-dom/server';
import { StableResults } from './StableResults';

describe('stable async result layout', () => {
  it('reserves space and shows an accessible loading indicator before the first response', () => {
    const html = renderToStaticMarkup(
      <StableResults busy hasData={false} loadingLabel="Müşteriler yükleniyor…">
        <p>Real records</p>
      </StableResults>,
    );

    expect(html).toContain('stable-results--table');
    expect(html).toContain('aria-busy="true"');
    expect(html).toContain('stable-results-skeleton');
    expect(html).toContain('class="stable-results-progress"');
    expect(html).toContain('role="status"');
    expect(html).toContain('aria-live="polite"');
    expect(html).toContain('Müşteriler yükleniyor');
    expect(html).not.toContain('Real records');
  });

  it('keeps the existing rows mounted while a new search is pending', () => {
    const rows = <table><tbody><tr><td>Existing customer</td></tr></tbody></table>;
    const loading = renderToStaticMarkup(
      <StableResults busy hasData loadingLabel="Müşteriler yükleniyor…">
        {rows}
      </StableResults>,
    );
    const resolved = renderToStaticMarkup(
      <StableResults busy={false} hasData loadingLabel="Müşteriler yükleniyor…">
        {rows}
      </StableResults>,
    );

    expect(loading).toContain('Existing customer');
    expect(resolved).toContain('Existing customer');
    expect(loading).toContain('aria-busy="true"');
    expect(loading).toContain('inert=""');
    expect(loading).toContain('class="stable-results-progress"');
    expect(resolved).toContain('aria-busy="false"');
    expect(resolved).not.toContain('stable-results-progress');
    expect(resolved).not.toContain('stable-results-pill');
  });

  it('retains a reserved customer-picker region during customer lookup', () => {
    const html = renderToStaticMarkup(
      <StableResults busy hasData={false} variant="picker" loadingLabel="Müşteriler yükleniyor…">
        <ul />
      </StableResults>,
    );

    expect(html).toContain('stable-results--picker');
    expect(html).toContain('stable-results-skeleton');
  });

  it('places a retryable failure inside the same region instead of replacing the whole layout', () => {
    const html = renderToStaticMarkup(
      <StableResults busy={false} hasData error="İstek başarısız." onRetry={() => {}}
        loadingLabel="Müşteriler yükleniyor…">
        <p>Previous results</p>
      </StableResults>,
    );

    expect(html).toContain('Previous results');
    expect(html).toContain('stable-results-error-overlay');
    expect(html).toContain('İstek başarısız.');
    expect(html).toContain('Tekrar dene');
  });
});
