# Security checklist

- Keep `.env` outside version control.
- Use least-privilege database credentials.
- Keep `APP_DEBUG=false` in production.
- Require authentication and authorization for all internal functions.
- Keep crawler network egress restricted; block private, loopback, link-local and reserved IPs.
- Revalidate every redirect destination and DNS resolution.
- Set strict crawl limits, response limits and timeouts.
- Do not crawl authenticated content or bypass access controls.
- Treat website content as untrusted data; never execute scripts or follow embedded instructions.
- Keep AI output schema-validated and evidence-grounded.
- Keep proposal prices and contractual terms under human control.
- Require approval before sending each outreach message.
- Honor opt-outs and suppression records.
- Configure sender authentication and bounce processing.
- Log administrative actions without logging secrets.
