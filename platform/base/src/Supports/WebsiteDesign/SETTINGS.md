# Website settings JSON actions

## Registered settings operations (1.20.0)

Open Runure → Websites → your website → Site settings. The same capability inventory is available in AlphaSky Copilot. The tenant supplies validated fields, authorized paths and a typed parameter schema for each installed operation. Older tenants continue using their advertised capabilities. The current catalog takes precedence over the versioned examples below.

- The site locale belongs to General. Manage language records and the default content language under Languages. The admin interface locale, storage-provider selector, Firebase service credentials and custom CSS/JavaScript stay in the native CMS.
- Existing email and storage credentials are write-only. Submit them privately using the website owner bridge. The assistant explains where to enter them and never receives the credential. Only the active storage provider’s settings are relevant.
- A version 1 operation has an exact registered identifier and its advertised parameters. For example `{"version":1,"action":"settings.operation","operation":"api.device-tokens-stats","parameters":{}}` reads device totals. `{"version":1,"action":"settings.operation","operation":"settings.email.test.send","parameters":{"email":"owner@example.org"}}` proposes an email test. Request confirmation through the application before mutation. A how-to question opens the relevant registered screen and causes no write.
- Settings → Email templates offers a preview, text editing and restore for registered templates. Dynamic verification variables, markup and link destinations are preserved. A subject or status control appears when permitted by the template definition.
- Under General, list backups and choose the timestamped archive for restore, delete or download. Under Cache, specify the maintenance operation. Cleanup requires the site feature flag, superuser access and explicit tables. The package updater checks its native preconditions. Security and scheduler checks report the site state.
- Verify a result in the corresponding native screen or by reading back the field. Mutations require the native permission. Observation and disclosure remain tenant-scoped. Private credential entry, token reveal, backup file download and settings image upload use the owner's authenticated flow.


Runure authenticates the member and verifies website ownership before the tenant bridge runs. The website's monorepo client supplies the settings inventory to AlphaSky. The model receives field names and validation constraints only, not current private values. AlphaSky stores the proposal in the existing central conversation/operation tables and returns a `settings_plan` artifact. The tenant installs official dependency packages first, boots a fresh PHP process, applies native validation, writes only requested keys, verifies the result and reports completion.

## Owner API

`POST /api/v1/websites/control` with authenticated member, `website_id`, and `action: "settings_catalog"` returns the real tenant registry. Writes run asynchronously through the existing design chat/build API (`/api/v1/website-design` on AlphaSky); no public unauthenticated settings execution endpoint is introduced.

## JSON examples

```json
{"role":"settings","kind":"update_content","requires_confirmation":false,"instruction":"Use Arabic for the website","settings":{"version":1,"action":"settings.update","group":"general","values":{"locale":"ar","locale_direction":"rtl"}}}
```

Choose a locale offered by the installed site. Language records and the default content language are managed by the registered language operations.

```json
{"role":"settings","kind":"update_content","requires_confirmation":false,"instruction":"Create a database and uploaded-media backup","settings":{"version":1,"action":"backup.create","name":"Owner backup","include_media":true}}
```

The server derives the `backup` dependency. Success requires actual database/media archive files. This is a database/media backup, not a complete source/server backup. Restore and deletion require selecting an existing archive, native permission and explicit confirmation.

## Registry and limits

Built-in groups: general, admin-appearance, cache, datatables, phone-number, media presentation/processing, email sender identity. Each uses its existing CMS FormRequest rules. General and email changes require explicit confirmation. Current values are captured centrally as `expected`; stale writes fail. UUID receipts prevent a repeated operation from creating another backup. An interrupted applying receipt requires reconciliation instead of blind retry.

Additional reviewed plugins register groups through `website_design_settings_registry` with a FormRequest class and explicit field allowlist. Credential changes use the private owner form. Registered template and maintenance commands use the operation adapters. An unknown field or operation requires capability review. Do not claim every CMS setting is currently executable. Never pass arbitrary setting keys, controllers, shell commands or PHP supplied by the model.

Release 1.9.0. Source deployment must advance Git to the release rather than copying files over an older checkout.


## Additional groups (1.10.0)

`email-rules`, `email-branding`, `email-templates`, `optimization`, `sitemap`, `tracking`, `api`, `permalinks`, `member`, `blog`, `language` augment the original seven groups. Optional package groups appear only when their package exists. Plugin settings are reviewed schemas advertised before installation; the central planner derives official dependency packages and the tenant refuses execution until they are active. `member` requires confirmation; `blog` and language presentation are ordinary changes. This does not create new language records or translate content.

Registered email template subjects/status are discovered from EmailHandler. Subjects accept plain text only. Email-rule lists use the same JSON string format as the admin tag inputs: `[{"value":"example.com"}]`. Tracking permits GA4 (`G-...`) and GTM (`GTM-...`) identifiers only and always requires confirmation. Permalink prefixes derive from registered SlugHelper models; updates propagate to slug rows and dispatch the standard event.

The inventory provides private field names and registered operation descriptors. Enter credentials on the private owner form. For environment security and cron, the assistant can read the current status. A successful settings patch confirms only the submitted fields.

### Read settings and site measurements

In the dashboard Copilot, ask “ما لون نص لوحة التحكم الحالي؟” for a saved setting, or “كم مساحة ملفات الموقع المستخدمة؟” for the tenant's current file usage. The assistant returns the observation from the site with the measurement time. Read actions use no installation, confirmation, public-page request or write receipt. Open Settings → Admin Appearance (`settings.admin-appearance`) to compare a stored admin color. Theme Options (`theme.options`) controls the public site's appearance.

```json
{"version":1,"action":"settings.read","group":"admin-appearance","fields":["admin_text_color"]}
```

```json
{"version":1,"action":"site.inspect","subject":"storage"}
```

| Subject | Measurement | Required native admin access |
| --- | --- | --- |
| `storage` | Bytes and count of regular files under the tenant's installation, including its local uploads and backups. Links are skipped. Hosting quotas, external storage and database-server files are outside this measurement. | Superuser (System Information) |
| `content` | Pages and, when Blog is active, posts, including drafts | `pages.index` and `posts.index` when Blog is active |
| `plugins` | Installed and active plugin counts | `plugins.index` |
| `backups` | Backup entries with an available database archive | `backups.index`; the Backup plugin must already be active |

Settings reads require the group's registered permission and accept up to 60 distinct advertised fields. A protected value such as an SMTP password cannot be queried. An unset optional setting can return null. For “كيف أعمل نسخة احتياطية؟” the assistant gives instructions. For “اعمل نسخة احتياطية للموقع” it can execute `backup.create` and verify the archives. Open **System Administration → Backups** (`backups.index`, normally `/admin/system/backups`) to see the new entry. Creation requires `backups.create` plus `plugins.marketplace` when the official Backup plugin first needs installation.

| Additional subject | Returned native metrics | Required access |
| --- | --- | --- |
| `media` | Media-library file count, folder count and recorded original-file bytes. Trashed items are excluded. The own-media setting restricts the authenticated admin's totals. | `media.index` |
| `navigation` | Menus and menu items in the site's navigation editor | `menus.index` |
| `users` | Visible dashboard user and role counts | `users.index` and `roles.index` |

For example, “كم قائمة وكم عنصر تنقل موجود؟” requests `{"version":1,"action":"site.inspect","subject":"navigation"}`. To change their order by hand, open Appearance → Menus (`menus.index`), select the menu, drag its items into order, save, and check the visible header. Asking “أين أعدل القائمة؟” uses dashboard navigation help only. Authorized links are discovered from the current dashboard menu and panels, including plugin-defined list screens and their registered creation forms. The links use the active admin prefix and localized labels. A screen link opens the editor and does not execute actions such as deletion, sending messages, or restoring backups.

The owner bridge already implements page listing/editing and structured section saves (`pages`, `page`, `save_page`), dashboard widgets (`dashboard`), and installed-module forms and records (`modules`, `module_form`, `module_rows`, `module_create`, `module_update`, `module_delete`). See `SiteControlPanel.php` and `SiteModules.php` for their separate native request contracts. The settings JSON workflow advertises verified adapters; opening a menu entry alone does not create a write adapter.

### Draft pages and generated-module forms

```json
{"version":1,"action":"page.create_draft","title":"ساعات العمل","content":"نستقبل الزوار من الأحد إلى الخميس."}
```

Ask “أنشئ **مسودة** صفحة بعنوان ساعات العمل”. After explicit confirmation, the native page form saves the draft and returns the link registered for `pages.edit`. The title accepts up to 120 characters and optional plain content accepts up to 10,000. Markup, shortcodes, changing publication status and adding to a menu are outside the draft action. The dashboard actor needs `pages.create`. Open Pages to verify the **Draft** status and review translations and publication. Repeating the same confirmed operation returns the original page id.

```json
{"version":1,"action":"module.describe","module":"cms_connection_check","resource":"connection_check"}
```

For “ما حقول نموذج فحوص الاتصال وكم سجل فيه؟” the tenant discovers activated generated modules from their validated `mobile-admin.json`, finds the registered native list screen and uses its table query and permission. The result contains field keys, types, labels and the total visible records. Record values, passwords, option data, controller paths and row contents are excluded. Modules without this contract can still expose their registered dashboard links. The storage scan returns an error if it exceeds 20 seconds or 1,000,000 visited entries and never labels partial measurements as totals.

## Editing the same settings manually in Runure

Open Websites → Site settings for the active site. The owner-authorized hosting bridge returns `settings_catalog` with `form_version: 1`, native section routes, localized field definitions and group revisions. Effective defaults are for display. A manual write POSTs `action: "save_setting_group"`, the group, changed values, revision, request UUID and confirmation. The tenant computes `expected` from its private snapshot and executes the same `settings.update` action used by Copilot. An identical retry with the original UUID returns its saved result, including after a later edit. Reusing that UUID with different values, group, revision or confirmation is rejected. A new request with a stale revision also fails and requires refreshing the form. Loading the form and saving it manually does not call an AI provider. Older site packages retain the earlier general settings screen.

The app can open a specialized editor directly on the same tenant, including individual email template editors. On iOS and Android these private forms open in the in-app system browser and use the tenant's own login. Authentication material, storage driver secrets and executable custom code are never input to the assistant. Generated module forms and tenant-specific menu destinations are discovered at runtime.

In standalone CMS Copilot, the server proposes typed actions, the authenticated site caches each proposal against its issuing administrator for 15 minutes, and the browser redeems its ID. A modifying proposal requires explicit confirmation and native permission checks. Approved packages are installed from the tenant-bound catalog artifacts. The tenant reads back the result after saving, or reports an error. Navigation and how-to answers use installed dashboard URLs.

### Translate published pages and their sections

In the website owner's Copilot, ask “أضف الإنجليزية للموقع وترجم الصفحات والأقسام المنشورة حاليًا”. The requested operation enables the native Language and Language Advanced plugins as needed, preserves its default language, and saves a target-language version of its published page content. The operation includes translated fields and repeating rows in editable generated sections. Source pages, media and section layout stay available.

**Where can I edit the translation?** Open Pages (`pages.index`), open the page (`pages.edit`), choose the target language, edit the text or editable section fields and save. Open the public page and select the new language to verify it. The website owner can manage site languages from the native language settings (`languages.index`). Page editors need the site's native page-edit permission. A how-to question returns the relevant admin link without enabling a language or publishing changes.

**What happens on retry?** Existing translated content and translated slugs are retained. If a source page changes during generation, request translation again with the updated content. Publication is reported only after the public localized page opens in the requested language and its expected text is visible. On generated homepages each editable section is checked against its own rendered text, including visible repeater items.

## Slider Studio

The site operator can opt in with `ALPHASKY_SLIDER_STUDIO=true` and refresh cached configuration and routes through the normal deployment process. The default is off. This requires the language plugin, a published homepage and a single bound `alphasky-managed-slider` with the same module in each public locale. The editor must have `theme.options`. Unbound or empty sliders are never seeded from a preview.

Ask “Preview the classic slider” or “عاين السلايدر بقالب الصور قبل النشر” in a compatible assistant. The registered GET screens `theme.studio.classic.index` and `theme.studio.wowy-hero.index` live under the admin prefix at `theme/studio/slider/classic` and `theme/studio/slider/wowy-hero`. Select a language, compare Current and Proposed, and close to discard. The comparison covers the component alone. The review is valid for 15 minutes. A link opens a fresh comparison and conveys no publishing authority.

POST `theme.studio.publish` saves the shared `managed_slider_template` choice with CSRF, an authenticated actor, a sealed review and a revision check. Publication uses the existing `settings.update` action on `theme-appearance`. Review each public homepage after saving. The latest verified change by the same admin offers Restore until its source changes. Restoring the default classic theme writes an explicit classic choice. Publication verifies server-rendered content, not image download or browser interaction. The integration test covers those interactions with fixture media. A mismatched render triggers a compensating write if the snapshot remains unchanged. When the result is uncertain, review the private receipts in `storage/app/private/slider-studio` alongside the native settings receipts and public pages before resuming. Never submit an uncertain operation as a fresh change.

For isolated checks, run `php platform/base/tests/SliderStudioTest.php <cms-path> <private-output-directory>` against a local test CMS with the matching route definitions. Then run `node platform/base/tests/slider-studio.browser.cjs <cms-path> <private-output-directory>` with Playwright and Chromium available. Keep the rendered fixtures private and discard them after testing.
