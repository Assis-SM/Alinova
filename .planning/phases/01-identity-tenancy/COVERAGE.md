# API Coverage — Mailgun

> Full coverage by default. Opt-outs are explicit, reasoned decisions.
> Phase 1 sends invitations, password-recovery links and security notices (D-40, D-41).

| capability | decision | reason |
|---|---|---|
| send-message (SMTP or HTTP `/messages`) | INTEGRATE | the only path this phase needs for invitation, recovery and notice mail |
| stored-templates (`/domains/{d}/templates`) | INTEGRATE | one pt-BR template per message type keeps copy out of PHP and out of the binary (D-42) |
| webhook: `delivered` | INTEGRATE | a delivered invitation is recorded in the audit journal, closing the "did it arrive" support loop |
| webhook: `permanent_fail` | INTEGRATE | a hard bounce must surface in the journal and on the invite screen, never fail silently |
| webhook: `temporary_fail` | INTEGRATE | retry visibility; the same handler path as `permanent_fail` with a different disposition |
| webhook: `complained` | INTEGRATE | a complaint must stop further sends to that address — a suppressions check alone misses it |
| suppressions list (`/suppressions/{type}`) read | INTEGRATE | check before send so a hard-bounced address is not re-mailed by a resend |
| suppressions list write | OPT-OUT | Mailgun maintains suppressions from its own events; writing them ourselves duplicates state we would have to reconcile |
| webhook: `opened` / `clicked` | OPT-OUT | tracking pixels/redirects are surveillance of a pt-BR end user for no Phase 1 need; adding them later needs an LGPD basis (ADR-013) |
| webhook: `unsubscribed` | OPT-OUT | Phase 1 mail is transactional only — there is no marketing list to unsubscribe from |
| inbound routing / routes / forward | OPT-OUT | nothing in Phase 1 receives mail; replies to invitations are not parsed |
| mailing lists | OPT-OUT | no broadcast surface exists in Phase 1 |
| domain management API (`/domains` create/verify) | OPT-OUT | domain and DKIM setup is a one-time console operation, not application behaviour |
| stats / analytics API | OPT-OUT | operational metrics come from our own journal and OpenTelemetry, not a second provider dashboard |
| address validation API | OPT-OUT | syntax validation is local; a paid deliverability check on invite is not justified in Phase 1 |
| EU region endpoint (`api.eu.mailgun.net`) | INTEGRATE | data residency for LGPD; chosen at account creation and not changeable later (D-40) |

## Notes

- Sending is asynchronous (`queued` mailable) so a provider outage cannot block a request. `MAIL_MAILER=mailgun` in staging/production, `smtp` → Mailpit locally, `log` in tests.
- Every webhook handler verifies the Mailgun signing key (`timestamp` + `token` + `signature` HMAC) before writing anything; an unverified webhook is dropped and journaled as a rejected call.
- A bounce or complaint never deletes the user row — it flips the invitation to `failed` and surfaces the reason on the invite screen (no physical deletion of business data).
