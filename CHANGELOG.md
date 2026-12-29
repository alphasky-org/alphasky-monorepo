## 1.29.8

- Allow the authenticated site owner to open the registered dashboard through the existing one-time entry service even without visible widgets.
- Fit dashboard statistics to the available space. Keep long values, labels and descriptions readable in both directions.

## 1.29.7

- Render plugin theme fields with conditional visibility, including newsletter sections and cookie consent toggles.
- Preserve explicit toggle values and pass named select and text arguments in the order expected by their form components.

## 1.29.6

- Load plugin-specific Composer libraries during activation and subsequent requests without changing the site's shared dependencies.
- Verify the marketplace download digest and plugin identity before copying the installation. Use separate temporary directories and report copy failures.
- Only provide existing optional licensing routes to the admin scripts.

## 1.29.5

- Render optional descriptions for authorized dashboard statistics and translate recent activity counts in English and Arabic.

## 1.29.4

- Support optional automatic loading and permission-checked links for dashboard widgets. Store reports, recent orders, blog and contact widgets can now register on the shared dashboard.

## 1.29.3

- Allow active catalog plugins to import a declared JSON resource from a verified release through their own configuration handler. Preserve installed code and existing settings. Keep plain dependency installs idempotent.

## 1.29.2

- Resolve optional localized theme names and descriptions after reading cached manifests. Use the Store hero label in Arabic and English while preserving existing slider selections.

## 1.29.1

- Keep the guest code, circular refresh control and answer in one row. Fit narrow phones, follow the form’s text direction and show a subtle spin during refresh when motion is enabled.
- Refine the local image for readability. Keep the accessible action name, restore focus to the answer and retain the visitor's other fields.

## 1.29.0

- Replace guest math questions with a locally generated image of four random digits. Accept Western, Arabic and Persian digits and keep leading zeros. Reuse single-use verification, throttling and authenticated exemptions.
- Guest clients now render the image_url returned by the question endpoint and submit guest_answer as a four-character string. Fetch the private PNG with the same session or API client. PHP GD with FreeType and the bundled Roboto font are required.

## 1.28.2

- Keep the guest verification label and error text legible when a theme overrides form colours in dark mode.

## 1.28.1

- Discover generated guest API form actions on public pages and load their API-scoped question. Keep unrelated forms unchanged.

## 1.28.0

- Require single-use local math verification for anonymous contact, enquiry, comment and reply submissions, including the contacts API. Accept Western and Arabic digits. Apply rate limits independently of session renewal.
- New public message forms use the guest.message middleware on POST and the data-guest-message attribute on the form. Existing contact and enquiry URLs are covered automatically. Signed-in users, members and customers skip the question.
- Guest API clients should fetch GET /api/v1/guest-message/question, then include guest_challenge (id) and guest_answer with POST /api/v1/contacts. Request a new question after each attempt. The challenge expires in ten minutes. Respect Retry-After on HTTP 429. This does not enable a disabled API.

## 1.27.0

- Serve installed themes, plugins and CMS user display names for in-app dashboard counters.
- Expose enabled page languages and locale-specific revisions, content and paths. Keep template, image and publication shared. Reject stale or unsupported translations.

## 1.26.0

- Generate tenant page and member forms from native controls. Support safe section editing, sorting, publication and confirmed deletion with revision checks.
- Return read-only workspace deltas. Exchange short-lived, single-use dashboard tickets for authorized local admin destinations.

## 1.25.2

- Refresh the tenant settings and UI inventory for authorized roadmap builds and collect published translation text only for the approved locale. Ignore submitted build inventories.

## 1.25.1

- Verify a published homepage after a single same-site redirect to a registered language. Keep the revision query and all existing page checks. Reject other destinations, additional redirects and unsuccessful responses.

## 1.25.0

- Add AlphaSky Studio under Appearance with the theme.options permission. Compare the current public page with an isolated draft, edit text and appearance, reorder sibling sections and try three responsive options using local image signals or public HTTPS colors.
- Persist private per-actor page drafts and per-theme Studio revision history. Share a revocable signed review for 30 minutes and restore an earlier published overlay. Published presentation requires the theme footer and JavaScript. Existing CMS data is preserved.
- Check public revision data and screen geometry after publishing. Include state, permissions and bilingual browser tests under theme/tests.

## 1.24.0

- Add opt-in Slider Studio for the managed homepage slider. Compare classic and photo layouts in sandboxed frames using existing public language rows.
- Bind publishing to a short-lived review, dashboard permissions and the source revision. Reuse the native theme settings writer, check public HTML and support restoring the previous template.
- Register read-only preview destinations for the site chat and include SQLite and browser coverage. Enable per site with ALPHASKY_SLIDER_STUDIO=true after installing the matching chat integration.

## 1.23.1

- Allow direct gallery navigation across intermediate slides using the keyboard, dot controls and wraparound arrows.

## 1.23.0

- Add a selectable AlphaSky Hero photo-and-text template to managed sliders, with ordered fallback media, shared language settings, swipe and keyboard navigation.

## 1.22.0

Translate a published homepage and bind its existing slider module in one confirmed operation. Install all three native multilingual packages and verify the public result.

## 1.21.1

- Verify translated visible text in each generated homepage section, including repeating slides and services. Preserve public page title placeholders and keep presentation values out of translation requests.

## 1.21.0

- Enable a requested website language and translate published pages, editable sections and repeaters through the native language plugins. Preserve existing translations, page layout, media and default language. Verify the rendered locale and translated text before confirming publication.
- Offer the native language switcher on generated website design pages.

## 1.20.1

- Verify cleanup after an IndexNow key rotation is rolled back, and return a failing process status for failed private-settings checks.

## 1.20.0

- Run registered CMS settings operations from the site owner's application and Copilot with actor permissions, explicit confirmation and retry receipts. Cover site languages, email tests and editable template text, device notifications, indexing, backups and site maintenance.
- Use write-only private connection fields for the current storage and mail configuration. Keep provider selection, admin UI language, Firebase credentials and custom executable code in the native settings screens.
- Publish the site media selector and safe image upload for setting fields. Align the site's locale choices and registered email template options with their native forms.

## 1.19.1

- Keep the same operation ID when retrying a Copilot prompt after a connection failure, including the first message in a new conversation. AlphaSky developer wallets can return the earlier receipt without a second AI call or charge.

## 1.19.0

- Provide native site settings and field definitions to Runure manual forms and AlphaSky Copilot, including localized choices, revisions, private editor links, and active theme options. Validate edits with the tenant schema and verify saved values.
- Add permission-checked settings reads, measured site statistics, confirmed draft pages, generated module descriptions and verified backup creation to Copilot. Discover dashboard navigation using the active CMS and the current administrator.
- Resolve the CLI PHP interpreter for dependency activation from PHP-FPM and recognize installed JSON language packs.

## 1.18.1

- Keep complete dictated Copilot drafts across pauses and microphone sessions. Report which footer contact fields are configured and verify published contact changes before reporting success.

## 1.18.0

- Share the active theme’s selectable page templates and current public page assignments with Copilot. Preserve the selected homepage template on later content edits.

## 1.17.1

- Preserve recorded filenames when restoring a catalog plugin whose historical migrations have identical contents.

## 1.17.0

- Send enabled site languages and image choices with Copilot requests, and install verified catalog dependencies before activating generated website pages.

## 1.16.1

- Fix the Installed Plugins page for packages that omit their optional description, author or version.

## 1.16.0

- Describe public Blade bindings and the active Theme Options field registry to the design generator. Supply option identifiers, field types and sections without transmitting source or saved values.

## 1.15.1

- Refresh Copilot credit from the site’s billing source on opening and after use. Show wallet estimates, loading and connection failures distinctly.
- Make plugin development request tracking available with server-side activation and provide localized empty and error states.

## 1.15.0

Share public theme inventory with the website workflow and send selected AI profile and reference documents from Copilot.

## 1.14.2

- Identify structural elements in published pages so redesigns can target actual page content.

## 1.14.1

- Apply generated presentation-only releases directly from the standalone CMS chat.

## 1.14.0

- Supply public Blade selector inventories to AlphaSky Copilot for original site redesigns.

## 1.11.0 — 2026-11-17

## 1.13.0

- Discover registered admin index and create screens, and the visual editor for the actual homepage, for contextual help.

## 1.12.1

- Share registered admin edit routes with the site assistant for navigation help.

## 1.12.0

- Include the website default and enabled content languages in design chat requests.

- Recover legacy v1 fields from installed native forms without rewriting customer JSON.
- Accept version 2 mobile module schemas alongside version 1; render metadata from installed generated forms for runtime and dependent choices.
- Validate nested choices, repeaters, matrix data, coordinates and write-only passwords before invoking native controllers/FormRequests.
- Round-trip repeaters using the native key/value representation; retain stale-write and idempotency checks.
- Support bounded, MIME-checked module uploads inside the tenant account, random filenames, temporary-file cleanup and failed-write media cleanup.
- Add controller/SQLite round-trip, value validation and upload security smoke tests.

## 1.10.0 — 2026-11-08

- Extend authenticated JSON settings actions with email rules/branding, registered template subjects/status, optimization, sitemap, tracking identifiers, API switches, permalink prefixes and official member/blog/language plugin settings.
- Require owner confirmation for access, tracking, URL and email-policy changes; install reviewed plugin dependencies before applying their settings.
- Preserve native sitemap/language/permalink cache and update events; validate partial updates against existing related values and reject malformed nested content and tracking identifiers.
- Publish protected-settings guidance without exposing credential values or accepting arbitrary setting keys.

# 1.9.0 — JSON website settings and backup execution

- Publish a tenant-owned settings catalog with native validation rules and a reviewed extension registry.
- Apply central JSON settings artifacts after dependency installation, with stale-value checks, confirmation for general/email changes and idempotent receipts.
- Create and verify database/media backups through the existing backup plugin; installation alone is never reported as backup completion.
- Exclude credentials and executable custom code from model-visible settings.

# 1.8.2 — Website email sender name

- Preserve a custom sender name; replace missing/placeholder names with the website title, application name, or domain for managed email.
- Save the resolved display name to editable email settings.

# 1.8.1 — Lazy managed SMTP resolution

- Resolve mailbox configuration only when constructing an outbound transport, so missing mailboxes never block site boot or configuration caching.

# 1.8.0 — Managed website email

- Opt-in managed SMTP discovery verifies an active, same-domain mailbox before sending.
- Fail clearly when no mailbox exists; keep credentials out of template JSON and stored settings.
- Enforce STARTTLS and certificate verification for managed SMTP.

# 1.7.0 — 2026-10-31

- Read app dashboard statistics from the CMS dashboard event and plugin widget registry, including live values, permission checks, visibility and ordering.
- Publish structured widget metadata from DashboardWidgetInstance; the app no longer maintains a fixed list of counters.

# 1.6.1 — 2026-10-31

- Allow editing generated homepages without a separate slug record; optional permalink creation keeps uniqueness checks.
- Read and preserve the CMS administrative email list format; show current owner/site defaults when settings have not been saved yet.

# 1.6.0 — 2026-10-31

- Publish managed homepages as separate navigation, slider, about, services, contact and footer shortcodes; migrate legacy instances while retaining attributes, sibling blocks and editor ordering.
- Add an explicit website-design layout that avoids duplicate theme navigation while preserving theme assets and hooks.
- Expose JSON-driven module catalogs and validated CRUD through installed tenant controllers, with stale-record checks, explicit delete confirmation and retry receipts.
- Add a tenant-only control panel service for page fields, shortcode ordering/content, general/theme settings and member listing. Uses optimistic versions, private page backups, validated structured fields and the real theme options. No public endpoint or credentials are added to the package.
- Verify rendered section revisions and expose editable generated content schemas to the hosting application.

## 1.5.1 — 2026-10-30

- Preserve UI publication markers during HTML purification so rendered media blocks can be verified without false failure.

## 1.5.0 — 2026-10-30

- Expose site UI Blocks and published page inventory to the central design planner.
- Append reviewed media/data blocks with content conflict detection, private backups, idempotent retries and public render verification.
- Add explicit public data block schemas and correctly encode map addresses.

# 1.4.0

- Install authenticated AlphaSky catalog dependencies before generated modules, including standalone plugin activation. Verify hashes, manifests, core compatibility, dependency order and active state; preserve existing plugins and stop ambiguous partial migrations.

# Changelog

## 1.3.7 — 2026-10-30

- Clear tenant compiled views and application content caches after publishing a generated module/homepage, before verifying the public result. A failed cache refresh prevents a success report.

## 1.3.6 — 2026-10-30

- Verify the actual rendered homepage revision and requested Google map/layout before reporting a design change as installed. Reject stale pages and missing maps.
- Request a fresh page after installation while retaining compatibility with historical design artifacts.
- Add regression checks for stale HTML, missing/foreign map frames, wrong layout and comment-only markers.

## 1.3.5 — 2026-10-29

- Read Copilot enablement and owner ID from cached configuration; enabling Copilot no longer enables production debugging.
- Managed sites use their server-held activation token and configured site identity for the plugin marketplace and Copilot. No token is exposed to browser storage.
- Preserve manual activation for sites without a managed connection.
- Regression coverage for managed marketplace identity and legacy activation.

## 1.3.4 — 2026-10-29

- Add an opt-in command for Runure-managed hourly package updates and show managed-update status in Settings.
- Serialize updates, preserve a previous Git reference, use fast-forward-only updates, and never delete untracked files. Report local changes and permissions accurately.
- Managed provisioning must preserve a clean public monorepo checkout; legacy non-Git copies require a verified migration before automatic updates.

## 1.3.3 — 2026-10-29

- Link the locally cached font stylesheet by default instead of embedding every font weight and Unicode subset in each HTML response. Preserve explicit inline rendering and provider fallback.


## 1.3.2 — 2026-10-29

- Update already active design modules without attempting to activate them again; keep migrations and asset publishing.


## 1.3.1 — 2026-10-29

- Create the plugin directory safely on fresh CMS sites before installing a design module.
- Preserve existing plugin files when backup or move fails, and mark failed install receipts for reconciliation.

# 1.3.0 — 2026-10-29

- Add a server-side website design client for central conversations, metered operation admission, immutable module packages and deployment reporting.
- Verify package hashes and archive paths, retain prior module files, and prevent blind replay of interrupted installation.
- Add homepage publication from generated shortcodes and validated logo/color updates. Credentials remain server-side; callers must verify site ownership before generation and again before installation.
- Include credential isolation, TLS and package validation tests. The hosting application supplies a trusted job broker and the central design API; this release does not expose an unauthenticated browser endpoint.

# Changelog

All notable changes to the monorepo are documented in this file.

## [1.2.0] - 2026-10-29

- Add a reusable Arabic/English guided website interview with branching questions for informational sites, catalogues, stores and appointments.
- Produce reviewable requirements and stages; preserve relevant answers when editing and discard obsolete dependent choices.
- Keep this guided interview independent of paid AI generation and installation.
- Test five complete interview branches and language consistency.

## [1.1.0] - 2026-10-29

- Add server-side, per-site activation/library connection using a private configuration token, with identity allowlists and secret-free activation results.
- Add website design plan ownership, dependency, revision and approval validation; edits invalidate approval.
- Document the shared-wallet reservation and authoritative usage settlement contract. This foundation does not expose a designer endpoint or enable generation, billing or urgent execution.
- Add regression checks for cross-site/owner approval, stale revisions, modified plans and connection credential isolation.

## [1.0.5] - 2026-10-24

- Add the customer capability-request UI and authenticated server proxy for plugin development requests.
- Use the configured Alphasky server URL for local/production integration.
- Protect the monorepo updater from discarding modified or untracked site files.
- Support optional individual/company account types; sites can require the field with `API_REQUIRE_ACCOUNT_TYPE=true` without breaking existing clients.
- Document the mandatory canonical-source, VERSION bump, commit and GitHub push workflow in AGENTS.md.

## [2.0.0] - 2026-05-24

### Breaking changes

- This release contains backward-incompatible updates across packages.
- Existing projects may require code and configuration updates.
- You must review [UPGRADE.md](UPGRADE.md) before updating.

### Upgrade impact warning

If you update directly to this version without applying the migration notes,
your project can fail at runtime or during deployment.

### Added

- Root-level upgrade policy and migration checklist.

## [1.x]

- Previous stable release line.
