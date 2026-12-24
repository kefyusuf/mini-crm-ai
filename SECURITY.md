# Security policy

## Reporting a vulnerability

Contact the maintainer privately. Do not include vulnerability details or secrets in a public issue or pull request.

## Data handling

- Use synthetic data only. The project is not designed for real customer or health records.
- Keep secrets in ignored local environment files. Never commit credentials, keys or database dumps.
- Only the ticket subject and description can reach an analysis provider. Customer records, contact fields and notes are excluded.

## Application controls

- Browser sessions use HTTP-only cookies with CSRF protection.
- The API authorizes every CRM request; hiding a control in the interface is not access control.
- Sign-in, password changes and analysis requests are rate limited.
- Analysis suggestions never change a ticket automatically.

The Compose files are for local use. A production deployment needs HTTPS, managed secrets, restricted network access and tested backups.
