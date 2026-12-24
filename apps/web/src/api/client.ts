export interface Operator {
  id: number;
  name: string;
  email: string;
}

interface Envelope<T> {
  data: T;
}

interface ValidationPayload {
  errors?: Record<string, string[]>;
}

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly fields: Record<string, string[]> = {},
  ) {
    super(
      status === 419 ? 'CSRF oturum doğrulaması başarısız.' :
      status === 422 ? 'Gönderilen bilgiler doğrulanamadı.' :
      status === 429 ? 'Çok fazla istek. Daha sonra tekrar dene.' :
      status === 401 ? 'Oturum gerekli.' :
      'Sunucuya ulaşılamadı veya istek tamamlanamadı.',
    );
    this.name = 'ApiError';
  }
}

/** Laravel sets a readable XSRF-TOKEN cookie, distinct from its HttpOnly session cookie. */
export function readXsrfCookie(cookieHeader: string): string | null {
  const raw = cookieHeader
    .split(';')
    .map((value) => value.trim())
    .find((part) => part.startsWith('XSRF-TOKEN='))
    ?.slice('XSRF-TOKEN='.length);

  if (!raw) return null;

  try {
    return decodeURIComponent(raw);
  } catch {
    return null;
  }
}

function resourceId(id: number): string {
  if (!Number.isSafeInteger(id) || id < 1) throw new Error('Unsupported resource identifier.');
  return encodeURIComponent(String(id));
}

function validateIdentifiers(value: unknown): void {
  if (!value || typeof value !== 'object') return;
  for (const [key, item] of Object.entries(value)) {
    if ((key === 'id' || key.endsWith('_id')) && item !== null &&
        (typeof item !== 'number' || !Number.isSafeInteger(item) || item < 1)) {
      throw new Error('Unsupported resource identifier.');
    }
    validateIdentifiers(item);
  }
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method ?? 'GET').toUpperCase();
  const unsafe = !['GET', 'HEAD', 'OPTIONS'].includes(method);
  const xsrf = unsafe ? readXsrfCookie(document.cookie) : null;

  // Never send a state-mutating request without the anti-CSRF cookie.
  if (unsafe && !xsrf) throw new ApiError(419);

  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(unsafe ? { 'X-XSRF-TOKEN': xsrf as string } : {}),
  };

  const response = await fetch(path, {
    ...options,
    method,
    credentials: 'same-origin',
    headers,
  });

  if (!response.ok) {
    let payload: ValidationPayload | null = null;

    try {
      if (response.headers.get('Content-Type')?.includes('application/json')) {
        payload = (await response.json()) as ValidationPayload;
      }
    } catch {
      // Invalid HTTP error body is not shown to the user or logged.
    }

    throw new ApiError(response.status, payload?.errors ?? {});
  }

  if (response.status === 204) return undefined as T;

  const payload: unknown = await response.json();
  validateIdentifiers(payload);
  return payload as T;
}

export async function getCurrentOperator(signal?: AbortSignal): Promise<Operator | null> {
  try {
    const response = await request<Envelope<Operator>>('/api/me', { signal });
    return response.data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) return null;
    throw error;
  }
}

export async function login(email: string, password: string): Promise<Operator> {
  // Browser applies Set-Cookie automatically; JS only reads XSRF-TOKEN.
  await request<void>('/sanctum/csrf-cookie');

  const result = await request<Envelope<Operator>>('/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  });

  return result.data;
}

export async function logout(): Promise<void> {
  await request<void>('/logout', { method: 'POST' });
}


/** Customer endpoints share the existing Sanctum cookie + CSRF request boundary. */
export interface Customer {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  notes: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface CustomerInput {
  name: string;
  email: string | null;
  phone: string | null;
  notes: string | null;
}

export interface CustomerPage {
  data: Customer[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export async function getCustomers(
  filters: { page: number; search: string },
  signal?: AbortSignal,
): Promise<CustomerPage> {
  const params = new URLSearchParams({
    page: String(filters.page),
    per_page: '10',
  });
  if (filters.search.trim()) params.set('search', filters.search.trim());

  return request<CustomerPage>('/api/customers?' + params.toString(), { signal });
}

export async function createCustomer(input: CustomerInput): Promise<Customer> {
  const response = await request<Envelope<Customer>>('/api/customers', {
    method: 'POST',
    body: JSON.stringify(input),
  });
  return response.data;
}

export async function updateCustomer(
  id: number,
  input: CustomerInput,
): Promise<Customer> {
  const response = await request<Envelope<Customer>>('/api/customers/' + resourceId(id), {
    method: 'PATCH',
    body: JSON.stringify(input),
  });
  return response.data;
}


/** Tickets use existing Laravel session/CSRF handling; updates are status/priority only. */
export type TicketStatus = 'open' | 'in_progress' | 'resolved';
export type TicketPriority = 'low' | 'normal' | 'high';

export interface Ticket {
  id: number;
  customer_id: number;
  subject: string;
  description: string;
  status: TicketStatus;
  priority: TicketPriority;
  version: number;
  customer: { id: number; name: string };
  created_at: string | null;
  updated_at: string | null;
}

export interface TicketPage {
  data: Ticket[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface CreateTicketInput {
  customer_id: number;
  subject: string;
  description: string;
  priority: TicketPriority;
}

export interface UpdateTicketInput {
  status: TicketStatus;
  priority: TicketPriority;
  version: number;
}

export async function getTickets(
  filters: { page: number; status: TicketStatus | 'all' },
  signal?: AbortSignal,
): Promise<TicketPage> {
  const params = new URLSearchParams({
    page: String(filters.page),
    per_page: '10',
  });
  if (filters.status !== 'all') params.set('status', filters.status);

  return request<TicketPage>('/api/tickets?' + params.toString(), { signal });
}

export async function createTicket(input: CreateTicketInput): Promise<Ticket> {
  validateIdentifiers(input);
  const response = await request<Envelope<Ticket>>('/api/tickets', {
    method: 'POST',
    body: JSON.stringify(input),
  });
  return response.data;
}

export async function updateTicket(
  id: number,
  input: UpdateTicketInput,
): Promise<Ticket> {
  const response = await request<Envelope<Ticket>>(
    '/api/tickets/' + resourceId(id),
    { method: 'PATCH', body: JSON.stringify(input) },
  );
  return response.data;
}

export async function getTicket(id: number): Promise<Ticket> {
  const response = await request<Envelope<Ticket>>('/api/tickets/' + resourceId(id));
  return response.data;
}


/** User-triggered synthetic analysis; no ticket updates are sent. */
export type TicketAnalysisStatus = 'pending' | 'processing' | 'completed' | 'failed';
export type TicketAnalysisCategory = 'general' | 'technical' | 'billing';

export interface TicketAnalysis {
  id: number;
  status: TicketAnalysisStatus;
  summary: string | null;
  suggested_category: TicketAnalysisCategory | null;
  suggested_priority: TicketPriority | null;
  error_code: string | null;
  created_at: string | null;
  completed_at: string | null;
  provenance?: { kind: 'synthetic' | 'model'; provider: string; model?: string; prompt_revision: string } | null;
}

export interface StartedTicketAnalysis {
  id: number;
  status: TicketAnalysisStatus;
}

export class AnalysisRequestTimeout extends Error {}

async function requestTicketAnalysis<T>(path: string, options: RequestInit): Promise<T> {
  const deadline = new AbortController();
  const signal = options.signal ? AbortSignal.any([options.signal, deadline.signal]) : deadline.signal;
  const timer = setTimeout(() => deadline.abort(new AnalysisRequestTimeout()), 10_000);
  try {
    return await request<T>(path, { ...options, signal });
  } catch (error) {
    if (deadline.signal.aborted && !options.signal?.aborted) throw deadline.signal.reason;
    throw error;
  } finally {
    clearTimeout(timer);
  }
}

/**
 * Explicit POST only; the Laravel endpoint reuses an active analysis rather
 * than enqueuing a second job. Never send customer data or priority edits.
 */
export async function startTicketAnalysis(
  ticketId: number,
  signal?: AbortSignal,
  requestKey: string = crypto.randomUUID(),
): Promise<StartedTicketAnalysis> {
  const response = await requestTicketAnalysis<Envelope<StartedTicketAnalysis>>(
    '/api/tickets/' + resourceId(ticketId) + '/analyses',
    { method: 'POST', signal, body: JSON.stringify({ request_key: requestKey }) },
  );
  return response.data;
}

export async function getLatestTicketAnalysis(ticketId: number, signal?: AbortSignal): Promise<TicketAnalysis | null> {
  const response = await requestTicketAnalysis<Envelope<TicketAnalysis | null>>(
    '/api/tickets/' + resourceId(ticketId) + '/analyses/latest', { signal },
  );
  return response.data;
}

/** Poll a known analysis ID, scoped to the same ticket. */
export async function getTicketAnalysis(
  ticketId: number,
  analysisId: number,
  signal?: AbortSignal,
): Promise<TicketAnalysis> {
  const response = await requestTicketAnalysis<Envelope<TicketAnalysis>>(
    '/api/tickets/' + resourceId(ticketId) +
      '/analyses/' + resourceId(analysisId),
    { signal },
  );
  return response.data;
}


/** Password changes require the authenticated first-party session and CSRF token. */
export interface PasswordChangeInput {
  current_password: string;
  password: string;
  password_confirmation: string;
}

export async function changePassword(input: PasswordChangeInput): Promise<void> {
  await request<void>('/api/me/password', {
    method: 'PATCH',
    body: JSON.stringify(input),
  });
}
