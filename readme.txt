=== ARN Smart AI-Powered Site Utilities for Elementor ===
Contributors: arnsmart
Tags: elementor addons, elementor widgets, header footer builder, schema, ai
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 4.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

32 core Elementor widgets, header & footer builder, SEO, company data, booking and store tools, with optional AI media.

== Description ==

**ARN Smart AI-Powered Site Utilities for Elementor** brings 32 core Elementor widgets, a header and footer builder, reusable company data, SEO, WooCommerce tools and review-first AI media to one free plugin. Optional modules add widgets for the site you run. No Vendix Pro license or ARN account is required.

= Build pages and reusable site parts =

* **Elementor widgets:** headings, text, hero slider, buttons, feature blocks, counters, process timelines, pricing and plan comparison, testimonials, contact details, company information, forms, navigation and content displays. Module widgets appear while their feature is enabled.
* **Header & Footer Builder:** rows, columns, menus, logo, search, contact, account and cart elements, with display rules, sticky/transparent headers, a mobile panel and per-page choices.
* **17 Starter Sections:** insert a bundled Elementor section and edit its ordinary content in your page.
* **Company Data:** enter contact, business, legal and social details once; reuse them through widgets, shortcodes and Dynamic Tags.
* **Design System and icons:** shared colors and fonts, locally served Google fonts, 3,800 unique font-free icons, search and My Icons.

= Start with the right site structure =

Guided Setup chooses a site type, features, palette, font pair, company details and optional sample pages, menu, header and footer. Undo restores the setup's earlier settings and handles only its own demo content.

* **Listings and careers:** front-end listing forms, search, maps and basic listing pages.
* **Appointments and accommodation:** basic booking forms and availability, with the Free edition's resource and configuration limits.
* **Events and donations:** event tickets and an event list or calendar, plus a campaign donation form. Paid registrations and donations use your WooCommerce checkout.
* **Memberships and education:** basic membership sign-up and plan pages, a course catalog and instructors; a course can offer a free trial lesson through the appointment calendar.
* **Menu & Orders:** a basic product menu and a single QR code. Advanced service and restaurant operations belong to Pro.

= SEO and visibility =

Enable the Visibility Engine when you want metadata, canonicals, robots directives, social previews, connected JSON-LD Schema and an XML sitemap. Content analysis reads rendered Elementor, Gutenberg, Classic Editor and shortcode output. A warning highlights WordPress's search-visibility restriction. A supported active SEO plugin keeps ownership of public SEO output.

These tools help organize content and machine-readable information; they do not promise rankings, rich results or AI citations. Site-wide reporting and the advanced Pro discovery tools are separate Pro features.

= Practical WooCommerce tools =

Enable the tools you need with WooCommerce active:

* Physical, Virtual, Digital or Mixed Store Type, product identifiers and cost fields with a private profit margin.
* Quantity discount tiers, order limits, customer order changes and product questions.
* Shipping costs on the product page, cookie-free product-interest counts and country Pricing Zones with a visitor zone selector; payment stays in the store currency.
* Basic Store Extensions: mobile navigation, an age declaration, a local product video, simple badges and Portfolio status, stock bars, recent searches, a consent-loaded Google rating badge and three additional checkout fields.
* Basic Checkout Steps for the store's checkout; Pro adds its wider controls and workflows.

= AI media and agents under your control =

AI Media is optional and preview-first: suggest image names, titles, slugs and alt text, then review changes before applying them. Renames update supported content references and can be restored when their recorded state still matches. Automatic alt text for uploads is a separate opt-in.

Use **Settings → ARN Free AI** with WordPress AI (WordPress 7.0+) or a direct provider and your own encrypted API key. External services below explains the data and each provider. If ARN Smart WebPix Pro manages media AI, it takes over.

AI agents are off by default. On WordPress 6.9+ with the official MCP Adapter installed by the owner, the connected WordPress user can read the available abilities and bundled agent sections and create an unpublished draft page. Existing pages are not changed by this draft workflow; publishing stays with you.

= Site utilities and data =

Admin Notes, expiring Draft Preview Links, administrator-only Search & Replace with preview/undo, Disable Comments, a Quick Menu, a site banner, news widgets with read counts/corrections and browser Push Notifications are available as optional tools.

Deactivation keeps your settings and authored content. Updates come from WordPress.org without a license key. No ARN server is contacted; configured external features use their disclosed providers. Review the uninstall preference and the FAQ before permanently deleting the plugin.

= Themes and the Pro edition =

The plugin works on other WordPress themes too; it is developed and tested with the free [Vendix Theme](https://wordpress.org/themes/vendix/), where the full fit is provided. Pro adds broader templates, site-type controls, store operations, forms and reporting. [Compare Vendix editions](https://arnsmart.com/vendix/). Free remains usable on its own.

== Installation ==

1. In WordPress, go to **Plugins → Add New**, search for **ARN Smart AI-Powered Site Utilities for Elementor**, then install and activate it. You can also upload the ZIP under **Plugins → Add New → Upload Plugin**.
2. Make sure Elementor is installed and active.
3. Follow **ARN Utilities → Setup** (it opens once after activation), or open **ARN Utilities → Company Data** and enter your company details.
4. Open Elementor and find the widgets under **ARN Smart Site Utilities**.
5. Turn on AI Media, SEO & Visibility, WooCommerce Tools or Smart Features only when your site needs them.

== Frequently Asked Questions ==

= Do I need Vendix Pro or a license key? =

No. ARN Smart AI-Powered Site Utilities for Elementor is free, works on its own and has no license key or private updater; updates come from WordPress.org. Vendix Pro is optional and adds more widgets, Dynamic Content, store modules and priority support.

= Will it slow down my site? =

It is built to load only what you use. Optional modules stay inactive until you enable them, icon styles load by pack instead of the whole library, the news style sheet loads only while news widgets are on, and ARN Header Search loads no script unless live results are on.

= Does it work with page cache plugins? =

Yes. Draft preview links tell cache plugins not to keep them (DONOTCACHEPAGE and no-cache headers), and WooCommerce does the same for the cart, checkout and My Account. Home, shop, category, product and blog pages stay cacheable: on a cached page the header cart counts and the pricing zone prices correct themselves in the browser, without WooCommerce's cart fragments script. A server or CDN cache that ignores DONOTCACHEPAGE needs those pages excluded by hand.

= Does my server protect private files? =

Private uploads need a web-server rule that prevents direct downloads. On nginx, add the deny rule shown by the plugin to your site configuration. ARN Smart Site Utilities checks this itself: Tools → Site Health shows whether the folder opens from the web, and the plugin's pages show the rule with your site's real path when it does.

= Does it work on WordPress Multisite? =

Yes. Each site of a network keeps its own settings and its own uninstall choice, and the database-wide Search & Replace is limited to Super Admins. A Super Admin can share one ARN Free AI connection with chosen sites under Network Admin → Settings → ARN Free AI; those sites see it read-only and never see the API keys, and the other sites keep their own AI settings.

= What happens to my data when I delete the plugin? =

By default your settings and content are kept. With "Delete all Site Utilities data when the plugin is permanently uninstalled" on (ARN Utilities → Settings), Site Utilities settings, logs, analysis metadata, Header & Footer layouts and admin notes are removed, and so are form entries, push subscribers and keys, product questions, quantity tiers, order limits, read and product interest counts and correction notes, and the Listings data (reports and appeals, job applications with their résumés, favorites and the module's own listing details; the listings themselves are your content and stay), except the data that an installed ARN Smart Vendix uses too; on Multisite each site follows its own choice. The shared ARN Free AI settings, saved API keys and usage history of those sites are removed too, but only when no other installed ARN Free plugin (active or not) still uses them.

= Does it send data to external services or AI? =

Only when you turn on a feature that needs it, and never to an ARN server. AI Media talks only to the AI provider you set up with your own key; a Google font is downloaded once when you pick it; WooCommerce is downloaded from WordPress.org only when you click install in Guided Setup; push notifications go to your subscribers' browser push services; listing maps load map images from a tile server (OpenStreetMap by default), by default only after the visitor clicks "Show map"; a listings CSV import downloads the images its file names. AI is off by default and nothing is saved before you review it. Every service is listed under External services.

= How are the résumés of job applicants protected? =

Résumés sent with job applications (Smart Features → Listings, careers) are stored in wp-content/uploads/arnsmesu-private/, never in the Media Library, and open only through a checked download link: for administrators, editors, the candidate and, when you allow it, the author of the job. The folder blocks direct access on Apache (.htaccess) and IIS (web.config). Nginx does not read those files; add this rule to your server block so the folder can never be opened directly:

`location ^~ /wp-content/uploads/arnsmesu-private/ { deny all; }`

= Does it work with my theme? =

Yes. It runs on other WordPress themes too, including classic and block themes and Elementor's Full Width and Canvas templates. It is developed and tested with the free Vendix Theme, where every feature - header and footer places, site types and the shared design system - fits fully. Vendix Theme is also store and news ready (header search, account and cart, a plain checkout header, a news top bar, reading progress and related posts) and loads small stylesheets only where used.

= Does it replace my current SEO plugin? =

No. The Visibility Engine is off until you enable it and checks for another active SEO system before taking over public metadata, Schema or sitemap output. Next to another SEO plugin it can run as an analyzer only. Its content analysis checks headings, images and alt text, links and language, and the XML sitemap uses your chosen post types and taxonomies with exclusions, leaving out noindex, template and password-protected content.

= Which widgets are included? =

1. **ARN Advanced Heading** - Builds layered headings with upper text, main text, highlighted words, lower text, multiple layout presets, decorative lines, responsive alignment, optional CTA and load/scroll highlight animation.
2. **ARN Breadcrumbs** - Shows the automatic trail of the page (page hierarchy or the post's categories) in the Minimal or Rounded Trail layout; the BreadcrumbList schema follows the trail shown.
3. **ARN Business Hours** - Displays opening hours in structured rows, supports centralized company hours, open/closed presentation, responsive styling and an optional action button.
4. **ARN Button** - Creates flexible CTA buttons with icons, responsive sizing, solid/outline/gradient visual styles, hover motion and optional animated backgrounds.
5. **ARN Company Information** - Creates sortable company-data rows with selectable fields, custom labels, automatic links, icons and list, grid or inline layouts.
6. **ARN Contact Cards** - Branch and contact cards with phone, email, address, working hours, a directions link and a button, in the Branch Cards or Compact Rows layout.
7. **ARN Counter** - Animated or static numbers with prefix, suffix, decimals and a thousands separator, starting when they come into view.
8. **ARN CTA** - A call-to-action box with a badge, title, text and one or two buttons on a solid or gradient background.
9. **ARN FAQ** - Builds accessible accordion FAQs with multiple-open mode, open/close all control, URL hashes, keyboard navigation, configurable animation and optional FAQ Schema.
10. **ARN Feature Block** - Creates service, benefit, process and feature cards with icons or images, numbers, descriptions, links, buttons, multiple layouts, equal heights and responsive columns.
11. **ARN Get in Touch** - Displays address, phone, email, WhatsApp, map and social channels using centralized or custom values, with automatic links and detailed responsive styling.
12. **ARN Header Search** - Adds a compact website search field or search-icon presentation suitable for Elementor headers and other page areas. With "Live results" on, products, posts and pages appear under the field while the visitor types, with keyboard and screen reader support.
13. **ARN Header Tools** - Adds reusable account, wishlist and WooCommerce cart actions with optional cart count. It can be placed in any Elementor layout.
14. **ARN Hero Slider** - Full-width slides with desktop and mobile images, title, subtitle, description, up to three buttons, an overlay, autoplay, fade or slide transitions, arrows and dots.
15. **ARN Icon Heading** - Combines an icon or image with a title for compact service labels, feature headings and navigation-style content.
16. **ARN List Block** - Builds structured icon, image or numbered lists with titles, descriptions, links, bulk entry support, responsive layouts and precise marker alignment.
17. **ARN Logo Carousel** - An endless logo strip or a static grid with speed, pause on hover and focus, visible logo count and grayscale styles.
18. **ARN Navigation Menu** - Displays a selected WordPress menu or your own list of custom links, with Header and Inner menu types, 10 item styles, active page highlighting, border and line colors and thickness for normal, hover and active states, dropdown support, responsive collapse controls, mobile panel behavior and keyboard-friendly interaction.
19. **ARN Post / Content Grid** - The latest posts, pages or other content as Clean Cards or a Horizontal List, with excerpt, topic label, "Read more" text and an empty-state message.
20. **ARN Pricing Table** - Plans with price, currency, features, a featured plan badge and a button, in the Clean Split or Featured Plan design, with a monthly / yearly switch that shows each plan's yearly price.
21. **ARN Process / Timeline** - Steps as Horizontal Steps or a Vertical Timeline, with marker content and shape settings and a connecting line.
22. **ARN Responsive Image** - Uses separate desktop, tablet and mobile images with alt text, links, lazy/eager loading, fixed or natural visual slots, object fit, alignment, offsets, transforms and responsive visibility.
23. **ARN Site Logo** - Displays the centralized company logo, the WordPress custom logo or a custom image with responsive sizing and linking controls.
24. **ARN Smart Text Editor** - Adds rich text with an **Add Shortcode** selector so centralized company and legal values can be inserted directly into long-form content.
25. **ARN Team Members** - Team cards with photo, role, short text and email, LinkedIn and profile links, in the Classic Cards or Compact List layout.
26. **ARN Testimonials** - Customer quotes in a grid with name, role, photo, company logo, star rating and source link.
27. **ARN Announcement Bar** - A bar with text, an icon and a button, in the page or sticky at the top, with its own colors; a closed bar stays closed in the visitor's browser for the days you choose and comes back when its message changes.
28. **ARN Form** - A contact form with your own fields, a notification e-mail, a thank-you message or another address after sending, and built-in spam checks (a hidden field, a minimum time, a rate limit and repeated messages). Entries are kept under ARN Utilities → Forms, with whether the notification was sent.
29. **ARN Rating Badge** - A score and a review count in the Inline, Card, Pill or Platforms layout (WordPress.org, G2, Trustpilot, Google, Capterra or your own platform; you upload the logos), with stars filled to the score, numbers in the site's format and optional AggregateRating structured data.
30. **ARN Release Notes** - Versions with number, date, title and labeled items (New, Improved, Fixed, Removed, Security) in the Timeline, Cards or Compact layout, with the newest versions open, a label filter and a link to each version.
31. **ARN App Buttons** - App Store and Google Play buttons with the store marks, in a dark, light or outlined look, side by side or stacked; a store without a link gets no button.
32. **ARN Plan Comparison** - Plans side by side with one row per feature (included, unavailable or a value per plan), a featured plan, highlighted features and plan buttons; on phones a plan switcher, a horizontal scroll or one card per feature.
33. **ARN Section Header** (news widget) - The title bar of a news section in four styles, with a subtitle and a "More" link.
34. **ARN News Blocks** (news widget) - The latest posts, or the posts of chosen categories, in three newspaper layouts (lead beside a list, lead on top with a grid below, a grid of equal items), with an optional header and a link at the end.
35. **ARN News Ticker** (news widget) - A breaking news band with a label and the latest headlines scrolling in a loop, with a pause button; with reduced motion it shows one headline at a time with arrows.
36. **ARN Event Tickets** (events widget) - The ticket box of an event (the event the page shows or a chosen one): its date and venue, the ticket type with its price and the places left, a count field, the buyer's name and e-mail address and "Add to calendar". Registration is free, or paid through the WooCommerce checkout. The `[arnsmesu_event_tickets id="123"]` shortcode shows the same box.
37. **ARN Event List** (events widget) - The coming events as a paged list or a month calendar, from all categories or one, with an optional category, venue and month filter. The `[arnsmesu_events]` shortcode shows the same list (`view="month"` for the calendar).
38. **ARN Donation Form** (donations widget) - The donation form of your campaign: its progress (amount raised, donors, the goal bar and the end), the suggested amounts and, when the campaign allows it, an amount of the donor's choice, the donor's name and e-mail address and "Give anonymously"; the donation is paid through the WooCommerce checkout. The `[arnsmesu_donation_form]` shortcode shows the same form.

= Which company fields, shortcodes and Dynamic Tags are available? =

**Fields:** site name, company email and site URL; full and short company name, company logo, address, two phone numbers, WhatsApp number, working hours and map URL; legal company name, tax office and tax number, trade registry number, MERSIS or company registry ID and chamber registration number; Facebook, Instagram, LinkedIn, X, YouTube and TikTok.

**Common shortcodes**

* `[arnsmesu_site_name]` - Website name
* `[arnsmesu_site_mail]` - Company email
* `[arnsmesu_site_link]` - Website URL
* `[arnsmesu_company_name]` - Full company name
* `[arnsmesu_company_name_short]` - Short company name
* `[arnsmesu_company_logo]` - Company logo
* `[arnsmesu_company_address]` - Company address
* `[arnsmesu_company_phone]` - One or two linked phone numbers
* `[arnsmesu_company_whatsapp]` - Linked WhatsApp number
* `[arnsmesu_company_hours]` - Working hours
* `[arnsmesu_company_map]` - Map link
* `[arnsmesu_company_legal_name]` - Registered legal name
* `[arnsmesu_company_tax]` - Tax office and tax number
* `[arnsmesu_company_trade_registry]` - Trade registry number
* `[arnsmesu_company_mersis]` - MERSIS or company registry ID
* `[arnsmesu_company_chamber]` - Chamber registration number
* `[arnsmesu_company_social network="linkedin"]` - Selected social profile
* `[arnsmesu_current_date]` - Current date using the WordPress timezone and date format
* `[arnsmesu_company field="current_year"]` - Current year using the WordPress timezone

**Flexible shortcodes**

* `[arnsmesu_company_value field="company_name" fallback="Company"]` returns any supported field with an optional fallback.
* `[arnsmesu_company field="company_address" link="auto" multiline="yes"]` controls fallback, linking, label, multiline output and link target.
* `[arnsmesu_company_link type="whatsapp" label="Contact us"]` creates phone, email, WhatsApp, map, website or social links.

**Elementor Dynamic Tags:** Company Value for text controls, Company Dynamic Link for phone, email, WhatsApp, map, website and social URLs, and Company Logo for image and media controls, each with an optional fallback value.

= Will renaming a media file break the pages that use it? =

No. The media transaction updates supported WordPress and Elementor references, refreshes the Elementor styles of the pages that use the file and records the previous state, so you can review changes first and restore the original filename, title, slug and alt text at any time.

== Screenshots ==

1. **Elementor widgets** — the ARN Smart Site Utilities widget category in the Elementor editor, next to a page built with the hero slider and feature blocks.
2. **A page built with the free widgets** — a Header & Footer Builder header, hero slider, feature blocks, counters, testimonials, FAQ and call to action.
3. **Header & Footer Builder** — rows, columns and elements (contact item, social links, logo, menu, search, button) with display rules and a live desktop preview.
4. **Company Data** — company, contact, WhatsApp and working-hours details entered once, each with the shortcode that reuses it.
5. **SEO & Visibility Engine** — the page analysis box with its visibility readiness score and the search and social settings: focus phrase, supporting phrases, page intent and SEO title.
6. **Design System** — brand colors, body and heading fonts and weights for ARN widgets or the whole site, with a preview of the saved fonts.
7. **ARN Smart Icon Manager** — 3,800 unique font-free icons: the default set, the Interface Essentials pack and My Icons, with search.
8. **AI Media Intelligence** — the media list filtered to images with missing alt text, with editable filename, title, slug and alt fields, AI Preview and Apply.
9. **WooCommerce Tools** — store type control plus product identifiers and cost, order limits, quantity discounts, pricing zones and more.
10. **Guided Setup** — a step-by-step start (site type, plugins, features, look, company, apply): pick Business, News & Magazine or Online Store.

== External services ==

**Google Maps / Places API (New).** Store Extensions can show a Google rating badge (review cards are not included). This feature is off by default and requires the site owner's own restricted Maps JavaScript API / Places API (New) browser key, a Place ID and published Terms and Privacy pages. The browser key is public; restrict it to your website and the required APIs in Google Cloud. Google may charge the site owner for usage.

Google's JavaScript SDK is loaded only after the visitor clicks the widget's Load button. The visitor's browser then sends the API key, Place ID, requested fields, language and normal browser connection data (including IP address and referrer according to the browser's policy) to Google. WordPress does not fetch or permanently store Google rating or review content, and the plugin does not add this content to review structured data. Google and any supplied content-provider or review-author credits remain visible. The site owner must include Google's required disclosures in the site's Terms and Privacy pages.

- Terms: https://cloud.google.com/maps-platform/terms
- Privacy: https://policies.google.com/privacy
- Display and attribution policy: https://developers.google.com/maps/documentation/places/web-service/policies

**AI Media (ARN Free AI).** The plugin contacts no ARN server. AI runs only when an administrator asks for a suggestion in the Media Library or turns on automatic alt text for new images (off by default). On WordPress 7.0 and later it uses WordPress AI (the provider connected under Settings > Connectors) by default. A direct provider is used only when an administrator chooses one and enters their own API key (stored encrypted in the database) under Settings > ARN Free AI; requests then go to that provider only. On a multisite network a Super Admin can instead share one connection with chosen sites (Network Admin > Settings > ARN Free AI); requests from those sites then go to the connection set there.

Requests are sent only while Media Intelligence is enabled: when an administrator clicks AI Preview or Generate Selected Previews, or when automatic alt text (off by default) runs for a new upload. Sent data: the image (a copy of at most 4 MB, preferably a smaller WordPress size; SVG files are not sent) and its context: site name and tagline, file name and type, title, slug, current alt text, caption, a short description, the parent post title, the titles and short excerpts of up to three published posts that use the file, and the site language. "Test connection" (a fixed test prompt, no site content) and "Load models" (the provider's model list) also contact the chosen provider when clicked. Nothing is sent while AI is not set up or while ARN Smart WebPix (Pro) manages media AI.

- OpenAI: https://openai.com/policies/terms-of-use , https://openai.com/policies/privacy-policy
- Anthropic (Claude): https://www.anthropic.com/legal/commercial-terms , https://www.anthropic.com/legal/privacy
- Google Gemini: https://ai.google.dev/gemini-api/terms , https://policies.google.com/privacy
- DeepSeek: https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html , https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html
- Moonshot AI (Kimi): https://platform.kimi.ai/docs/agreement/userprivacy
- xAI (Grok): https://x.ai/legal/terms-of-service , https://x.ai/legal/privacy-policy
- Mistral AI: https://legal.mistral.ai/terms , https://legal.mistral.ai/terms/privacy-policy
- OpenAI-compatible endpoint: the address the administrator enters, under that service's own terms.

With WordPress AI, requests go through the provider connected in WordPress (Settings > Connectors) under that provider's terms.

ARN Free AI keeps its settings in the arn_free_ai_settings option and daily usage totals (no prompts, answers or keys) in the {prefix}arn_free_ai_usage table. On a multisite network a shared connection is kept in the arn_free_ai_network network option and its encryption key in the main site's arn_free_ai_network_vault_key option.

**Design System Google fonts.** Only when an administrator picks a Google font for body or headings under ARN Utilities > Design System and saves, the server downloads it once: the stylesheet from fonts.googleapis.com and its WOFF2 files from fonts.gstatic.com (Latin, Latin Extended and Arabic, the Design System's weights). Only the font family and weights are sent, no visitor or site data. The files are served from wp-content/uploads/arnsmesu-fonts, so visitors' browsers never connect to Google. The font list comes from Elementor.

- Google Fonts: https://developers.google.com/fonts/terms , https://policies.google.com/privacy

**Search & Replace.** Only when an administrator uses it: "Find old addresses" sends one HTTP HEAD request for a sample file to each of at most 5 earlier site addresses found in the database, to see whether they still answer (no site data is sent); after a run or an undo, the plugin requests the site's own home page once to detect a server or CDN page cache.

**Guided Setup.** Only when an administrator clicks "Install & activate" on the Plugins step of an online-store setup: WordPress's own plugin installer downloads WooCommerce from WordPress.org, as under Plugins → Add Plugin. No other setup step uses an external service, besides the demo image link below.

**Demo images of the setup wizard.** Only when an administrator types the address of a demo image pack on the Demo images screen of an installed demo and clicks Download, the site downloads that ZIP once from the address given (https only; private and local addresses refused, also after a redirect; at most 200 MB). Only the request for the file is sent. Without a pack the demo is installed with placeholders and nothing is downloaded.

- WordPress.org: https://wordpress.org/about/privacy/

**Web push notifications.** With Push Notifications on (Smart Features), your site itself sends each notification, encrypted, to the push service of the subscribed visitor's browser, with no account or third-party notification service. The browser, not this plugin, picks the service:

- Google Firebase Cloud Messaging (Chrome, Edge, Opera, Samsung Internet, Brave): https://fcm.googleapis.com — Terms: https://firebase.google.com/terms — Privacy: https://policies.google.com/privacy
- Mozilla Push Service (Firefox): https://updates.push.services.mozilla.com — Terms: https://www.mozilla.org/about/legal/terms/services/ — Privacy: https://www.mozilla.org/privacy/firefox/
- Apple Push Notification service (Safari, iPhone and iPad): https://web.push.apple.com — Privacy: https://www.apple.com/legal/privacy/
- Microsoft Windows Push Notification Services (older Edge): https://*.notify.windows.com — Privacy: https://privacy.microsoft.com/privacystatement

Requests are sent only when a notification goes out (a post published with "Send to subscribers when published" ticked, or a test), to the address the visitor's browser gave when subscribing. Each carries the notification (title, text, link, image address) encrypted for that browser only, a time to live, and a signed header with your site's public key and your site address or contact e-mail. The plugin sends no visitor IP address or other visitor personal data. Nothing is sent while the feature is off.

**Listing maps (OpenStreetMap).** With Listings on (Smart Features → Listings) and the map of a listing type turned on, listing maps and the location picker of the listing form show map images (tiles) from a tile server: OpenStreetMap's by default, or the tile address an administrator enters under Smart Features → Listings. With "Load the map after a click" on (the default) nothing is requested before the visitor clicks "Show map"; with it off, the tiles load when the map comes into view. The visitor's browser then requests the tiles of the area shown, which gives the tile server the visitor's IP address and browser user agent, as for any image. The plugin sends no other data and loads no map script from another site.

- OpenStreetMap tiles: https://tile.openstreetmap.org — Tile usage policy: https://operations.osmfoundation.org/policies/tiles/ — Terms: https://osmfoundation.org/wiki/Terms_of_Use — Privacy: https://osmfoundation.org/wiki/Privacy_Policy

**Listings CSV import.** Only when a user who may import listings (an administrator, or an editor who may publish others' listings of the type) runs an import (the Import screen of a listing type) whose file names images by a web address, the site downloads each of those images once from the server given, within the import's steps. The request asks for the file only and carries WordPress's usual user agent, which names the WordPress version and your site address; no visitor data is sent. Addresses on private or local networks are refused, and only JPEG, PNG, GIF and WebP images are kept.

The Header & Footer Builder, Admin Notes, Draft Preview Links, Social Sharing Preview, ARN Form, news reads and corrections, and the listings' search, posting, reports, careers pages and paid listings (through your own WooCommerce checkout) use no external service.

== Third-party libraries ==

The plugin bundles these open-source libraries to make QR codes on your server, with no QR code service. Only the QR code encoder is included, not the image renderers. Their namespaces are prefixed with ARNSMESU\Vendor so they cannot clash with another copy on your site; their code is otherwise unchanged, and each keeps its license file in its folder.

- BaconQrCode 2.0.8 by Ben Scholzen, BSD 2-Clause License (GPL-compatible): https://github.com/Bacon/BaconQrCode — includes/vendor/bacon-qr-code
- DASPRiD Enum 1.0.7 by Ben Scholzen, BSD 2-Clause License (GPL-compatible), required by BaconQrCode: https://github.com/DASPRiD/Enum — includes/vendor/dasprid-enum

The ticket scanner of the Events module (/ticket-gate/) reads QR codes in the browser of the door staff: with the browser's own barcode reader where there is one, otherwise with this bundled library in a Web Worker. It keeps its license file in its folder.

- jsQR 1.4.0 by Cosmo Wolfe, Apache License 2.0 (GPLv3-compatible): https://github.com/cozmo/jsQR — assets/js/vendor/jsqr

== Upgrade Notice ==

= 4.0.0 =

New site types, basic booking/menu/membership tools, Starter Sections and Checkout Steps. Review optional features and the private-storage protection result in Site Health before enabling uploads.

= 3.1.2 =

Security update: the plugin no longer uses the WordPress security keys. Draft preview links created before the update must be created again.

== Changelog ==

= 4.0.0 =

* Fixed: Classic and block checkout refuse a zero-total cart when Quantity Discounts or Pricing Zones reduce positive product prices to zero before coupons. Saving a discount tier or zone that can do this shows an administrator warning; genuine free products and store-owner coupons keep their existing behavior.

* Added: Site-type setup and basic listings, appointment/accommodation booking, events, donations, memberships, education and Menu & Orders, with the Free edition's limits and WooCommerce checkout where payment is offered.
* Added: Starter Sections, basic Store Extensions, Checkout Steps and reviewed page drafts through the shared Free AI abilities connection. Optional features stay under the site owner's control.
* Added: Private-file protection checks in Site Health and WordPress search-visibility warnings. Keep external-service consent and private-storage protection configured before using the related feature.
* Changed: Edition descriptions and widget inventory wording reflect the available core and module widgets.

= 3.1.2 =
* Changed: The product margin preview, the Quick Edit fields of Product Identifiers and the Quick Menu's new-tab links load their scripts through the WordPress script API instead of inline script tags.
* Changed: The currency zone cookie no longer uses the WordPress cookie path and domain settings; it is kept for the site's home path.
* Changed: ARN Free AI 1.0.8: on WordPress 7.0 and later WordPress AI is the default AI connection; your own provider key is optional. Saved provider keys are encrypted with a random key of this site and stay readable after the update. On a multisite network a Super Admin can share one AI connection with chosen sites (Network Admin → Settings → ARN Free AI).
* Fixed: Search & Replace finds protocol-less addresses (//old-site.example) and paths (/folder/) that are stored only in JSON form, as in Elementor data; before, the preview and the replacement skipped those rows.
* Security: Draft preview links, push click links, ARN Form address hashes and the product question form use a random key of this site instead of the WordPress security keys and salts. Draft preview links created before the update must be created again; clicks on push notifications sent before the update are not counted.
* Security: Every value in the plugin's database queries is passed through prepared statements.

Earlier versions: [changelog.txt](https://plugins.svn.wordpress.org/arn-smart-site-utilities-for-elementor/trunk/changelog.txt)
