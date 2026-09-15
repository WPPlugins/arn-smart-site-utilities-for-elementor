=== ARN Smart Site Utilities for Elementor ===
Contributors: arnsmart
Tags: elementor addons, elementor widgets, seo, schema, dynamic tags
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build Elementor sites with 15 widgets, reusable company data, 3,800 focused icons, SEO tools and review-first AI media workflows.

== Description ==

**ARN Smart Site Utilities for Elementor** is the free website foundation of the Vendix ecosystem. It combines essential Elementor widgets with centralized business information and practical tools for search visibility, structured data, icons and media management.

Instead of installing a separate plugin for every small website requirement, Site Utilities provides one focused workspace for the features most Elementor websites need every day.

= ✨ Everything included in Free =

* **15 production-ready Elementor widgets** for headings, content, contact information, FAQs, navigation and responsive images.
* **Global Company Information** for website, company, contact, legal and social data.
* **Shortcodes and Elementor Dynamic Tags** that reuse saved information anywhere.
* **ARN Smart Icon Manager** with 3,800 unique, font-free icons across the Default Icons and Interface Essentials sets.
* **SEO & Visibility Engine** with metadata, social previews, Schema, XML sitemaps and content readiness analysis.
* **AEO, GEO, AIO and E-E-A-T foundations** for entities, concise answers, evidence, authorship and review information.
* **AI Media Intelligence** for review-first filename, title, slug and alt-text suggestions.
* **Responsive, RTL/LTR and accessibility-aware output** designed for real production websites.
* **Modular loading** so optional systems and large icon packs load only when required.
* **No license key and no private updater.** Free updates use the normal WordPress repository workflow.

= 🧩 15 Elementor widgets =

All widgets appear inside the **ARN Smart Site Utilities** category in Elementor.

1. **ARN Advanced Heading** — Builds layered headings with upper text, main text, highlighted words, lower text, multiple layout presets, decorative lines, responsive alignment, optional CTA and load/scroll highlight animation.
2. **ARN Business Hours** — Displays opening hours in structured rows, supports centralized company hours, open/closed presentation, responsive styling and an optional action button.
3. **ARN Button** — Creates flexible CTA buttons with icons, responsive sizing, solid/outline/gradient visual styles, hover motion and optional animated backgrounds.
4. **ARN Company Information** — Creates sortable company-data rows with selectable fields, custom labels, automatic links, icons and list, grid or inline layouts.
5. **ARN FAQ** — Builds accessible accordion FAQs with multiple-open mode, open/close all control, URL hashes, keyboard navigation, configurable animation and optional FAQ Schema.
6. **ARN Feature Block** — Creates service, benefit, process and feature cards with icons or images, numbers, descriptions, links, buttons, multiple layouts, equal heights and responsive columns.
7. **ARN Get in Touch** — Displays address, phone, email, WhatsApp, map and social channels using centralized or custom values, with automatic links and detailed responsive styling.
8. **ARN Icon Heading** — Combines an icon or image with a title for compact service labels, feature headings and navigation-style content.
9. **ARN List Block** — Builds structured icon, image or numbered lists with titles, descriptions, links, bulk entry support, responsive layouts and precise marker alignment.
10. **ARN Navigation Menu** — Displays a selected WordPress menu with dropdown support, responsive collapse controls, mobile panel behavior and keyboard-friendly interaction.
11. **ARN Header Search** — Adds a compact website search field or search-icon presentation suitable for Elementor headers and other page areas.
12. **ARN Header Tools** — Adds reusable account, wishlist and WooCommerce cart actions with optional cart count. It can be placed in any Elementor layout.
13. **ARN Responsive Image** — Uses separate desktop, tablet and mobile images with alt text, links, lazy/eager loading, fixed or natural visual slots, object fit, alignment, offsets, transforms and responsive visibility.
14. **ARN Site Logo** — Displays the centralized company logo, the WordPress custom logo or a custom image with responsive sizing and linking controls.
15. **ARN Smart Text Editor** — Adds rich text with an **Add Shortcode** selector so centralized company and legal values can be inserted directly into long-form content.

The four site widgets — **Navigation Menu, Header Search, Header Tools and Site Logo** — remain independent Elementor widgets. They can be used inside any theme or Elementor header/footer layout; they do not require a Vendix-owned Header/Footer Builder.

= 🏢 Global Company Information =

Enter important organization data once and reuse it across the entire website.

**Website details**

* Site name
* Site email
* Site URL

**Company and contact details**

* Full company name and short name
* Company logo
* Address
* Two phone numbers
* WhatsApp number
* Working hours
* Map URL

**Legal and registration details**

* Legal company name
* Tax office and tax number
* Trade registry number
* MERSIS or company registry ID
* Chamber registration number

**Official social channels**

* Facebook
* Instagram
* LinkedIn
* X
* YouTube
* TikTok

Changing a saved value updates every shortcode, Dynamic Tag and connected Site Utilities widget that uses it.

= 📄 Why the shortcode system matters =

Official information is often repeated in privacy policies, terms of use, distance-sales agreements, refund policies, contact pages, website footers and other formal documents. Manually writing the company name, address, tax number or registry number into every document creates unnecessary work and increases the risk of inconsistent information.

With Site Utilities, the information is entered once under **ARN Utilities → Company Data**. Shortcodes then place the current value inside any WordPress or Elementor content. When an address, phone number or legal detail changes, you update one field instead of editing the same information across dozens or hundreds of pages.

**Common shortcodes**

* `[arnsmesu_site_name]` — Website name
* `[arnsmesu_site_mail]` — Website email
* `[arnsmesu_site_link]` — Website URL
* `[arnsmesu_company_name]` — Full company name
* `[arnsmesu_company_name_short]` — Short company name
* `[arnsmesu_company_logo]` — Company logo
* `[arnsmesu_company_address]` — Company address
* `[arnsmesu_company_phone]` — One or two linked phone numbers
* `[arnsmesu_company_whatsapp]` — Linked WhatsApp number
* `[arnsmesu_company_hours]` — Working hours
* `[arnsmesu_company_map]` — Map link
* `[arnsmesu_company_legal_name]` — Registered legal name
* `[arnsmesu_company_tax]` — Tax office and tax number
* `[arnsmesu_company_trade_registry]` — Trade registry number
* `[arnsmesu_company_mersis]` — MERSIS or company registry ID
* `[arnsmesu_company_chamber]` — Chamber registration number
* `[arnsmesu_company_social network="linkedin"]` — Selected social profile
* `[arnsmesu_current_date]` — Current date using the WordPress timezone and date format
* `[arnsmesu_company field="current_year"]` — Current year using the WordPress timezone

**Flexible shortcodes**

* `[arnsmesu_company_value field="company_name" fallback="Company"]` returns any supported field with an optional fallback.
* `[arnsmesu_company field="company_address" link="auto" multiline="yes"]` controls fallback, linking, label, multiline output and link target.
* `[arnsmesu_company_link type="whatsapp" label="Contact us"]` creates phone, email, WhatsApp, map, website or social links.
* `[arnsmesu_answer_summary]` displays the concise answer saved for a page when the Visibility Engine is enabled.
* `[arnsmesu_sources]` displays the authoritative sources saved for a page so visible evidence can match structured citation data.

Example for an official document:

`[arnsmesu_company_legal_name], registered under [arnsmesu_company_trade_registry], operates from [arnsmesu_company_address]. Contact: [arnsmesu_company_phone].`

This sentence always uses the current information stored in Company Data.

= 🔄 Elementor Dynamic Tags =

Site Utilities registers a dedicated Elementor Dynamic Tags group with:

* **Company Value** for text controls.
* **Company Dynamic Link** for phone, email, WhatsApp, map, website and social URLs.
* **Company Logo** for image and media controls.
* Optional fallback values when a field has not been completed.

Dynamic Tags allow the same centralized information to be used in native Elementor widgets as well as Site Utilities widgets.

= 🎨 ARN Smart Icon Manager =

The Icon Manager provides a curated, font-free SVG-mask icon system that inherits the selected Elementor color and scales cleanly at any size.

* 3,800 unique available icons.
* 1,181 curated default icons.
* 2,994 Interface Essentials icons, including 375 also present in the curated defaults.
* Exactly two focused sets: **Default Icons** and **Interface Essentials**.
* Category search and icon search.
* Individual **My Icons** selection.
* Entire categories can be enabled when required.
* Large icon styles load by pack instead of loading the complete library on every page.
* Disabling a category removes it from new selections without breaking icons already saved in Elementor content.
* Native Elementor and Font Awesome libraries remain available.

The plugin itself uses only the approved black Elementor product icon and white WordPress administration icon. The larger catalog belongs to the user-facing Icon Manager feature.

= 📈 SEO & Visibility Engine =

The Visibility Engine is disabled until an administrator explicitly enables it. It can work as a complete visibility layer or keep only its analyzer available when another supported SEO plugin controls public metadata.

**Search and social metadata**

* Custom SEO title and meta description per page or post.
* Canonical URL and robots directives.
* Focus phrase, supporting phrases and search-intent planning fields.
* Open Graph metadata.
* X/Twitter card metadata.
* Default social image and per-page social overrides.
* Automatic suppression of duplicate public output when another SEO system is active.

**Rendered-content analysis**

* Elementor, Gutenberg, Classic Editor and shortcode-rendered content support.
* One resolved visible content source to prevent duplicate counting.
* Word, paragraph and sentence diagnostics.
* H1 and heading-hierarchy checks.
* Image and missing-alt checks.
* Internal and external link checks.
* Lists, tables, answer summaries, entities and topic detection.
* Page-level readiness score with actionable recommendations.

**AEO, GEO, AIO and E-E-A-T foundations**

* Primary entity name, description and aliases.
* Core topics and recognized expertise.
* Target audiences and areas served.
* Concise answer summaries.
* Named-entity mentions and supporting topics.
* Author and reviewer identity.
* First-hand experience and last-reviewed information.
* Authoritative source URLs.
* Optional Speakable data when a visible answer summary is present.

These tools improve content structure and machine understanding; they do not promise rankings or AI citations.

**Connected JSON-LD Schema**

* WebSite
* Organization, Corporation or LocalBusiness
* WebPage, AboutPage, ContactPage and CollectionPage
* Article and BlogPosting
* Service and Product
* BreadcrumbList
* FAQPage through the FAQ widget
* Connected publisher, author, reviewer, image, audience, entity and citation relationships

**Controlled XML sitemap**

* Select included post types and taxonomies.
* Exclude noindex content automatically.
* Optional author archives.
* Exclude specific content IDs.
* Configurable maximum URLs per sitemap part.
* Builder templates, password-protected items and unsuitable content are excluded.

= 🤖 AI Media Intelligence =

AI Media is optional and disabled by default. It follows a preview-first workflow so an administrator remains in control.

* Review the media library in a dedicated workspace.
* Filter all media, images with missing alt text, generic filenames or items previously changed by Site Utilities.
* Generate contextual filename, title, slug and alt-text suggestions.
* Preview every proposed value before applying it.
* Choose which fields are changed for each media item.
* Generate and apply selected items in batches.
* Preview controlled word replacements.
* Keep physical filename changes synchronized with WordPress metadata and stored content references.
* Record reversible media transactions.
* Restore the original filename, title, slug and alt text.
* Optionally prepare missing alt text for newly uploaded images.
* Skip decorative images and send low-confidence automatic suggestions to review.

Two AI engines are offered, and the site owner chooses which one to use:

* **WordPress AI** (default) — uses the provider connected under Settings → Connectors on WordPress 7.0+. No API key is requested or stored by this plugin for this option.
* **Vendix AI** — ARN Smart's built-in BYOK integration, for WordPress 6.5-6.9 sites or providers the core AI Client does not yet cover. Supported providers include OpenAI, Anthropic, Google Gemini, xAI, Mistral and DeepSeek, plus a user-configured compatible HTTPS endpoint. Keys remain server-side, are masked in settings and can be supplied through `wp-config.php` constants.

= ⚙️ Dashboard, settings and data lifecycle =

* Unified dashboard with installation health, version, widget count and active-module status.
* Quick links to Elementor pages, Company Data, AI Media and SEO settings.
* Separate administration pages for Company Data, Icon Manager, AI Media, SEO & Visibility and Settings.
* Optional modules remain inactive until enabled.
* Deactivation never deletes settings, authored content or company information.
* Permanent cleanup runs only when the administrator explicitly enables the uninstall option and then deletes the plugin.
* Cleanup is restricted to Site Utilities options and metadata; Vendix Pro data and Elementor templates are not removed.
* Multisite-aware uninstall handling.

= ⭐ Upgrade to ARN Smart Vendix Pro =

[ARN Smart Vendix](https://arnsmart.com/vendix/) is the professional Elementor framework for larger production websites. It includes the complete Free foundation and expands it with a much larger widget collection, global design controls, protected form workflows and professional site-building tools.

Vendix Pro adds advanced widgets for:

* Hero sections, image sliders, logo carousels and media showcases.
* Advanced tabs, section tabs, section sliders, marquees, content tickers and tables of contents.
* Counters, countdowns, progress bars and process timelines.
* Pricing cards, pricing tables, price boxes, plan comparisons and comparison tables.
* Modals, full-page content modals, hotspots, before/after images, split images and edge images.
* Testimonials, team members, contact cards, floating contact tools and CTA containers.
* Content grids, breadcrumbs, templates, info boxes, interactive image cards, shape dividers and icon menus.
* Global Design System controls and professional typography workflows.
* Form Guard with optional Cloudflare Turnstile and supported form integrations.
* ARN Smart license management, private Pro updates and priority support.

ARN Smart Vendix 2.x keeps **Navigation Menu, Header Search, Header Tools and Site Logo** as reusable standalone widgets but does not include the old Vendix-owned Header/Footer Builder. The redesigned Header/Footer system belongs to the future Vendix 3 architecture.

Site Utilities remains independently installable and usable without an ARN Smart Vendix Pro license.

Learn more: [Explore ARN Smart Vendix](https://arnsmart.com/vendix/)

= 🔗 Other ARN Smart Products =

ARN Smart develops focused WordPress products that can be used independently or together:

* **ARN Smart Image Optimizer / [ARN WebPix](https://arnsmart.com/webpix/)** — local image optimization in Free; advanced discovery, coverage, queues, delivery, and diagnostics in Pro.
* **ARN Smart Content Toolkit / [ARN Clonex](https://arnsmart.com/clonex/)** — controlled draft preparation in Free; structured duplication, datasets, bulk production, and builder-aware workflows in Pro.
* **ARN Smart URL Manager / [ARN Linkix](https://arnsmart.com/linkix/)** — short links, redirects, QR codes, and local analytics in Free; campaigns, advanced QR, analytics, and maintenance in Pro.
* **ARN Smart Visitor Intent / [ARN Smart Visioix](https://arnsmart.com/visioix/)** — visitor-intent capture, triggers, analytics, and contact actions in Free; connected visitor and website intelligence in Pro.

Explore all products at [ARN Smart](https://arnsmart.com/).

== Installation ==

1. Upload and activate **ARN Smart Site Utilities for Elementor**.
2. Make sure Elementor is active.
3. Open **ARN Utilities → Company Data** and enter the reusable organization details.
4. Open Elementor and find the widgets under **ARN Smart Site Utilities**.
5. Enable AI Media or SEO & Visibility only when the website needs those modules.

== Frequently Asked Questions ==

= Does the Free version require a license key? =

No. Site Utilities has no license gate and no private-update client.

= Can the four header widgets be used without a Vendix header template? =

Yes. Navigation Menu, Header Search, Header Tools and Site Logo are normal Elementor widgets. They can be placed in theme templates, Elementor templates, page content or any compatible layout.

= Why should company information use shortcodes or Dynamic Tags? =

They prevent the same legal, contact and organization information from being manually repeated across many pages. One update can refresh every connected location.

= Will changing a media filename break its existing use? =

The media transaction updates supported WordPress and Elementor references and records the previous state. Administrators can review changes first and restore the original state when necessary.

= Does the plugin replace my current SEO plugin automatically? =

No. The Visibility Engine is opt-in and checks for another active SEO system before taking ownership of public metadata, Schema or sitemap output.

= Are AI features automatic? =

No. AI Media is disabled by default, and it is designed around review-first suggestions. When enabled, it uses whichever AI engine the administrator selects: WordPress AI (a provider connected under Settings → Connectors) or Vendix AI (a directly configured provider, model and BYOK API key).

== Screenshots ==

1. **Site Utilities Dashboard** — Installation health, 15-widget status, quick actions and optional-module overview.
2. **Elementor Widget Collection** — The complete 15-widget ARN Smart Site Utilities category.
3. **Global Company Information** — Company, contact, legal and social data managed from one workspace.
4. **Shortcodes and Dynamic Tags** — Add Shortcode workflow, reusable legal-document values and Elementor Dynamic Tags.
5. **ARN Smart Icon Manager** — Default icons, My Icons, searchable categories and selective pack management.
6. **SEO & Visibility Engine** — Search metadata, rendered-content analysis and readiness scoring.
7. **Schema, Sitemap and AEO/GEO/AIO** — Structured data, controlled sitemap and entity/evidence settings.
8. **AI Media Intelligence** — Review-first filename, title, slug and alt-text suggestions with restore controls.
9. **Settings and Data Lifecycle** — Compatibility status, module ownership and explicit uninstall cleanup preference.
10. **ARN Smart Vendix Pro** — Expanded professional widget collection and Pro-only production modules.

== External services ==

AI Media is disabled by default. When an administrator enables it and explicitly requests a suggestion, the plugin sends media metadata, limited page context and, when supported, the selected image to an AI provider — either through WordPress's own AI Client (using whichever provider is connected under Settings → Connectors) or, if the administrator chooses Vendix AI instead, directly to a provider the administrator selects and supplies their own API key for. The administrator must review the selected provider's terms and privacy policy before enabling it.

Provider policies:

* OpenAI: https://openai.com/policies/privacy-policy/
* Anthropic: https://www.anthropic.com/legal/privacy
* Google: https://policies.google.com/privacy
* xAI: https://x.ai/legal/privacy-policy
* Mistral AI: https://mistral.ai/terms/#privacy-policy
* DeepSeek: https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html

== Upgrade Notice ==

= 1.0.0 =

Initial Free release of ARN Smart Site Utilities for Elementor with 15 Elementor widgets, centralized company data, Dynamic Tags, shortcodes, 3,800 focused icons, SEO and Visibility tools, review-first AI Media workflows, and a clear upgrade path to ARN Smart Vendix.

== Changelog ==

= 1.0.0 =

* Initial Free release of ARN Smart Site Utilities for Elementor.
