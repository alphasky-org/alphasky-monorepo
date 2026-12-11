# Website design foundations

`DesignPlan` validates ordered dependency steps, owner/site identity, revisions and approval fingerprints. It is a data-only component; it does not execute, persist, install or charge. Hosts must persist plans atomically and verify their current owner before each action. A revised plan invalidates approval. An ownership transfer invalidates the previous owner's approval.

`SiteConnection` calls existing activation and read/wait library operations using `ALPHASKY_SITE_TOKEN`, `alphasky.server_url`, `alphasky.api_key` and `app.url`. Credentials and domain never come from frontend payloads. Activation responses are reduced to status/remaining units and never return the echoed activation secret. TLS verification remains enabled and redirects disabled. Urgent/paid operations are deliberately not exposed.

This release does not expose a public endpoint, grant a new site token, start model calls or enable the designer UI. Site provisioning, adaptive planning, storage, execution and accounting integration must be completed before enabling the feature.

## Accounting contract

An activation token identifies a site; AI usage tokens are metered credit. Runure's wallet is the authoritative money balance, shared across all sites owned by that account. Do not independently assign each site the entire wallet balance.

Before any billable planning or build request: authenticate owner, snapshot the price version/provider/model and input/output limits, reserve a maximum amount atomically, and issue a short-lived authorization for that operation/site. AlphaSky must enforce that limit, record authoritative usage and return an authenticated settlement with a unique operation ID. Settle once, release the unused reservation, and retain unresolved reservations for reconciliation after timeouts. Never trust frontend usage, estimate a successful zero-cost request on transport failure, or retry an ambiguous billed generation blindly.

Prices must be configured per provider/model and input/output/cached tokens as applicable, with integer monetary subunits and deterministic rounding. Missing prices disable billing rather than assume a conversion. Failed calls may still incur provider usage; customer charging policy must be explicit. Legacy `token_count` alone cannot represent all model costs and must not authorize an unfunded operation.

All calls, including planning, refinement, JSON repair and generation, belong to the operation ledger. Urgent direct-code execution remains phase two. No wallet debits are introduced by this foundation release.


## Central design client (1.3.0)

`DesignSiteClient` runs as the customer site Unix user through a trusted hosting broker. The broker resolves the site and owner, admits a wallet operation, and supplies server URL, gateway key, site token and a short-lived operation HMAC on stdin. Never accept these values or installation paths from a browser. Generate first, recheck ownership, then request the immutable result and install it. Central history and usage remain authoritative.

`DesignPublisher` publishes a generated frontend shortcode as the homepage and applies validated hex colors and re-encoded PNG/JPEG/WebP logos. The previous homepage ID and module files are retained. An interrupted install requires reconciliation; SQL migrations are not claimed to be automatically reversible.

The client requires `/api/v1/website-design` on the configured central server and does not substitute for that service. `SiteConnection` keeps its existing restricted activation/library contract.

## Copilot credit and development requests

The authorized Copilot administrator opens the assistant from the site's dashboard. Opening it and completing a request refresh the read-only credit indicator. An independent activation key shows exact remaining units. Developer and Runure wallets show an approximate token equivalent using the wallet owner's configured conversion rate. Model-specific billing still uses actual usage. “Track plugin development requests” lists requests that required additional development for this site. Opening the list does not spend credit.

The admin POST route is named `system.alphasky-balance`. The site derives the domain from its own application URL. Standalone sites need their AlphaSky gateway and a generator supporting `balance_only` on `activatekey`. Runure-managed sites use the authenticated Runure website design balance endpoint. Configure `RUNURE_SITE_BALANCE_URL` for a custom deployment. Sites already provisioned with the standard managed mail URL reuse its trusted origin. The browser receives only the source and count. A failed lookup has its own state and can be retried by reopening the panel.

### How do I retry a Copilot request after a connection error?

Open Copilot in the CMS dashboard and resend the retained draft with the same provider, strength, and attachments. The client keeps the operation ID until completion. On a compatible AlphaSky server a duplicate developer-wallet request returns its recorded status. Open the same conversation in history for the previous result. A completed request followed by a new send starts a new operation. Older CMS releases and third-party clients can supply a stable UUID in `operation_id` when posting to the prompt API.
