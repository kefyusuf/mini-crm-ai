# Analysis provider

`ANALYSIS_PROVIDER` selects the provider that analyzes tickets.

| Value | Behavior |
| --- | --- |
| `fake` (default) | Returns a fixed result marked as synthetic. Makes no network request |
| `openai` | Calls the OpenAI Responses API |

A failed OpenAI request never falls back to a fake result.

## Enabling OpenAI

Use this provider with synthetic tickets only. Set these variables for both the application and the worker, then restart the worker:

```dotenv
ANALYSIS_PROVIDER=openai
ANALYSIS_EXTERNAL_ENABLED=true
ANALYSIS_SYNTHETIC_INPUTS_CONFIRMED=true
OPENAI_API_KEY=<your key>
ANALYSIS_MODEL=<model name>
ANALYSIS_DAILY_LIMIT=10
```

The automated tests use fake HTTP responses. The provider has not been tested against the live service.

## Data sent

Only the ticket subject (first 160 characters) and description (first 2,000 characters) are sent. Email addresses and phone-like numbers are replaced, but this does not make arbitrary text safe to share.

## Results

The response must contain a summary of 1 to 600 characters, a known category and a known priority. Refused, incomplete or invalid responses fail the analysis. Completed results record the provider, model, prompt revision and token counts.

## Limits and failures

- The connection times out after 3 seconds and the request after 12 seconds.
- Each analysis makes one request. Failures are not retried, which avoids paying twice.
- `ANALYSIS_DAILY_LIMIT` accepts 0 to 10 calls per day. Each response is limited to 400 output tokens.
- The daily counter is kept in the cache and resets if the cache is cleared. Set a spending limit in your OpenAI account as well.
