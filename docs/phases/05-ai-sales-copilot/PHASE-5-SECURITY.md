# Phase 5 Security Notes

- Never expose the inbound webhook secret in frontend code or logs.
- The generic HMAC contract is not equivalent to a provider-native webhook signature. Verify provider signatures before mapping payloads.
- Configure a strict request body limit at Nginx and Laravel.
- Apply inbound sender allow/deny policies and verify campaign association before linking a reply to a recipient.
- Treat email bodies as untrusted prompt data. The classifier prompt explicitly says not to follow instructions inside the email.
- AI generated copy must be reviewed by a human; do not automatically approve or dispatch it.
- Do not log API keys, full email bodies, or raw webhook signatures.
- Consider storing inbound content encrypted and define a retention/deletion policy.
