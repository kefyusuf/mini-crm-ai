# Analysis provider

## Offline default and opt-in

`ANALYSIS_PROVIDER=fake` is the default. It never uses a network or model and returns a clearly synthetic result. Existing completed records without provenance remain classified as synthetic; pending, processing and failed analyses report null provenance. There is no automatic fallback from external failure to fabricated success.

The optional `openai` provider uses the Responses API with strict JSON schema, `store=false`, no tools, no redirects, a 3-second connection timeout and a 12-second total timeout. The worker job timeout is 20 seconds, supervisor timeout 30 seconds and Redis retry interval 90 seconds. Reference: [OpenAI structured outputs](https://developers.openai.com/api/docs/guides/structured-outputs).

Enable it only in an isolated environment using synthetic fixtures:

```dotenv
ANALYSIS_PROVIDER=openai
ANALYSIS_EXTERNAL_ENABLED=true
ANALYSIS_SYNTHETIC_INPUTS_CONFIRMED=true
OPENAI_API_KEY=<local secret; never commit>
ANALYSIS_MODEL=<explicitly reviewed Responses-compatible model>
ANALYSIS_DAILY_LIMIT=10
```

The demo Compose stack intentionally supplies none of these opt-ins. Pass them through a separately reviewed local override to both app and worker. Restart workers when changing provider configuration. The live service has not been tested; the automated tests use `Http::fake`.

## Data and output

Only ticket subject (160 characters) and description (2,000 characters) are transmitted. Customer/user models, notes and credentials are excluded. Email and telephone-like sequences are replaced. Pattern redaction **does not establish that arbitrary free text is safe**; only author-confirmed synthetic ticket content is permitted. Text is treated as untrusted data, with no tool execution or automatic ticket mutation.

Output is an object containing a nonempty summary of at most 600 characters and allowlisted category/priority. Refusal, incomplete output, extra fields, invalid JSON and bodies above 32 KiB are rejected. Provenance records synthetic/model classification, provider, configured model, prompt revision and reported token counts. Historical synthetic rows are preserved.

## Cost and failure behavior

Each external attempt reserves one counter entry atomically in the shared cache. The configured daily limit is clamped to 0–10 calls, with at most 400 output tokens per call and bounded input. This is an application limit, **not a billing guarantee**; clearing Redis, separate installations, provider pricing or other API clients can invalidate a monetary expectation. Configure provider-side limits manually before any separately approved live smoke.

There is one HTTP attempt. Network/HTTP errors, 429, refusal and invalid output are terminal for that analysis; no automatic paid retry. Upstream exception content is discarded before reaching Laravel/Horizon failed-job logs. An expired in-flight call cannot write a late result, but the provider may still bill it. Successful token counts are recorded only if the processing claim still holds; failed/expired uncertain calls have unknown cost and must be checked in the provider console. No external exactly-once execution or exact cost accounting is claimed.

## Logical request identity

`POST /api/tickets/{ticket}/analyses` accepts an optional UUID `request_key`. The browser sends a new UUID for each explicit analysis action and does not automatically resubmit uncertain POSTs. API clients retrying the same intent must reuse the UUID.

Identity is scoped to authenticated operator + ticket + UUID, retained for the lifetime of the analysis row. A repeat returns that record even after completion/failure and never enqueues new work. A different UUID while another analysis is active returns 409; look up the active status first. A deliberately new UUID after termination starts a new request. Legacy clients without a UUID retain active-only deduplication. The unique active-ticket database constraint and PostgreSQL ticket-row lock remain in force.

The additive migration introduces nullable `request_key` and `provenance`. Roll back application code before considering migration rollback, because dropping identity history loses replay protection.
