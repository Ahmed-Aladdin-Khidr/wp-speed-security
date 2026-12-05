# Bloom & Root demo site: design, UX and SEO spec

Status: reviewed design spec (5 Dec 2026), ready for the front-end developer. No PHP changed yet. Owner decisions: section 10. Build order: section 12.
Scope: everything lives in `plugin/bloom-demo-content/` (PHP + vanilla JS + CSS in `assets/`, no build step, no CDN, no third-party plugin, no external service). Works on InfinityFree (PHP 8.3, FTP deploy of `plugin/` only).
Honesty rule: Bloom & Root is fictional. The footer note stays on every page, the contact page and schema say so too, and no real address, phone or email is ever shown.

---

## 0. What exists today (audited on http://localhost:8088)

- Theme: Twenty Twenty-Five, no child theme. Pages seeded by `Bloom_Demo::seed()`: home (cover + 3 category cards + bench image), plants (6 cards), workshops (3 cards), about (2 columns), contact (hours, placeholder email/phone, `location.webp`), journal (posts page) + 3 posts.
- One `<h1>` per page already (cover h1 on home, post-title elsewhere).
- `Bloom_Seo`: home title override, description from excerpt or content, OG/Twitter with one global image (`assets/og-image.jpg`), canonical only on non-singular (core prints it on singular).
- Gaps: cards have no links; card image alt = title only; no form; no JSON-LD; generic descriptions cut from content; same OG image everywhere; no breadcrumbs; contact page has no form; plant/workshop prices are plain text.

Speed & Security Toolkit facts that affect this spec (checked in `plugin/speed-security-toolkit/includes/`, toolkit active locally):
- No page cache in the toolkit. The nonce risk is a host or browser cache serving stale HTML (InfinityFree), so the token is fetched fresh anyway (Decision Q4).
- REST: only `/wp/v2/users*` is removed for logged-out visitors (`block_user_enum`). `/wp-json/` returns 200, so the `bloom/v1` namespace needs no allow-list. Never name a route `users`.
- Security headers: nosniff, `X-Frame-Options: SAMEORIGIN`, Referrer-Policy, Permissions-Policy, HSTS on https. No CSP, so inline JSON-LD and an inline config script are fine. Responses from our REST routes must send a correct `Content-Type: application/json` (nosniff).
- `defer_scripts` (off by default, a demo switch) adds `defer` to every script with a `src` except jQuery. `contact.js` must work deferred in both states: register it with `array( 'in_footer' => true, 'strategy' => 'defer' )`, pass config with `wp_add_inline_script( ..., 'before' )` (never `'after'`: it would run before the deferred file), no jQuery, no `document.write`, init immediately (the DOM is parsed when a deferred/footer script runs).
- `lcp_image_priority` already makes the first content image eager + `fetchpriority="high"`; do not add a second one by hand.
- `<html lang>` is `en-US` today; Decision Q6 changes it.

Implementation pattern: keep page content as block markup (seeded), add a version-3 migration (`bloom_demo_version` = 3) that re-writes page content, plus a front-end stylesheet `assets/bloom.css` and script `assets/contact.js` enqueued only where needed. Contact form is rendered by a shortcode `[bloom_contact]` placed in a `wp:shortcode` block on the Contact page.

---

## 1. Design tokens

Defined as CSS custom properties on `:root` in `assets/bloom.css`. Not mapped into theme.json (cut: editor parity is not needed for a seeded demo).

### Colour

| Token | Hex | Use | Contrast |
|---|---|---|---|
| `--br-ink` | `#1F2A22` | body text, headings | 14.9:1 on `--br-paper` |
| `--br-ink-soft` | `#4A5A4E` | secondary text, captions | 7.0:1 on paper |
| `--br-paper` | `#FBFAF6` | page background | - |
| `--br-sand` | `#F1EDE3` | section bands, card bg | ink 13.6:1 |
| `--br-leaf` | `#2F6B3F` | primary buttons, links | 6.2:1 on paper; white on leaf 6.5:1 |
| `--br-leaf-dark` | `#22502E` | button hover/active | white 9.2:1 |
| `--br-moss` | `#DCE8D5` | tags, success bg | ink 12:1 |
| `--br-clay` | `#B4532A` | accent (price, "new" badge) | 4.9:1 on paper (text >= 16px bold only) |
| `--br-error` | `#B42318` | error text, error border | 6.0:1 on paper |
| `--br-error-bg` | `#FDECEA` | error summary bg | - |
| `--br-focus` | `#1A73E8` | focus ring (2px solid + 2px offset) | 3:1 against all bgs |
| `--br-line` | `#D9D4C7` | borders, separators | non-text |

Links: `--br-leaf`, underlined (thickness 1px, offset 3px); hover = `--br-leaf-dark`, thicker underline. Never colour-only.

### Type
Use the theme's bundled fonts only (no downloads): TT5's **Manrope** for body/UI and **Literata** (TT5 ships it in `assets/fonts/literata`) for h1-h2. If Literata is not bundled in the installed TT5 version, fall back to Manrope everywhere (developer: check `wp-content/themes/twentytwentyfive/assets/fonts/`).

| Token | Size (clamp) | Line-height | Weight |
|---|---|---|---|
| `--br-fs-display` (h1) | `clamp(2.25rem, 1.6rem + 3vw, 3.75rem)` | 1.1 | 600 |
| `--br-fs-h2` | `clamp(1.75rem, 1.4rem + 1.5vw, 2.5rem)` | 1.2 | 600 |
| `--br-fs-h3` | `1.25rem` | 1.3 | 600 |
| `--br-fs-body` | `1.0625rem` (17px) | 1.6 | 400 |
| `--br-fs-small` | `0.9375rem` | 1.5 | 400 |
| `--br-fs-label` | `0.9375rem` | 1.4 | 600 |

Measure: body paragraphs max 68ch.

### Space, radius, shadow
- Spacing scale (8px base): `--br-s1 .5rem, --br-s2 1rem, --br-s3 1.5rem, --br-s4 2rem, --br-s5 3rem, --br-s6 4.5rem, --br-s7 6rem`.
- Section vertical padding: `--br-s6` desktop, `--br-s5` mobile.
- Radius: `--br-r-sm 6px` (inputs, buttons), `--br-r-md 12px` (cards), `--br-r-pill 999px` (tags, badges).
- Shadow: `--br-shadow: 0 1px 2px rgba(31,42,34,.06), 0 4px 16px rgba(31,42,34,.06)`; card hover raises to `0 8px 24px rgba(31,42,34,.10)`; respect `prefers-reduced-motion` (no transform transitions).
- Breakpoints: 600px (2 columns), 960px (3 columns / side-by-side form), content width 1200px wide, 720px text.

---

## 2. Component list

| # | Component | Markup basis | Notes |
|---|---|---|---|
| C1 | Header | TT5 header part (unchanged) + CSS | Site title left, nav right, "Book a workshop" button as last nav item (class `br-nav-cta`). Mobile: TT5 overlay menu; ensure 44px tap targets. Current page link `aria-current="page"` (core) styled with underline. |
| C2 | Hero | `wp:cover` | Overlay dim 50 (was 40) for text contrast >= 4.5:1; h1 + lead + 2 buttons (primary + outline). Min-height 520 desktop / 420 mobile. Image eager + high priority via the toolkit's LCP switch; verify it is not lazy with the switch off too. |
| C3 | Section heading | `wp:group` + h2 + optional lead p | Eyebrow text (small caps, `--br-leaf`) optional. |
| C4 | Product card | `wp:group` class `br-card` | 1:1 image (rounded top), h3 (linked where a target exists), 1-line text, price row (`--br-clay` bold) + tag ("Easy care", "Pet safe?" no - only true facts we write). Whole card not clickable; the h3 link is. |
| C5 | Workshop card | `br-card br-card--event` | Image, h3, meta list (day/time, duration, seats, price) with icons as inline SVG `aria-hidden`, primary button "Book this workshop" -> `/contact/?type=booking&workshop=<slug>#enquiry`. |
| C6 | Button | `wp:button` | Primary (leaf bg, white), Outline (leaf border/text), Ghost on cover (white border). Height 48px, padding 0 24px, radius sm. Disabled + loading variants (C11). |
| C7 | Feature strip / USPs | 3-4 columns, icon + h3 + p | "Local nurseries", "24h city delivery", "Care card with every plant", "Small-group workshops". |
| C8 | ~~Testimonial~~ | - | Cut (Decision Q7). No reviews, quotes, ratings or review schema anywhere. |
| C9 | CTA band | `wp:group` bg `--br-moss` | h2 + p + button. Used at bottom of home, plants, about. |
| C10 | Breadcrumbs | PHP render on all non-home pages, above h1 | `<nav aria-label="Breadcrumb"><ol>`; last item `aria-current="page"`, not a link. Same data feeds BreadcrumbList JSON-LD. |
| C11 | Form controls | plugin HTML | Label above input, hint text below label, error below input. Input 48px height, 1px `--br-line` border, focus ring. Required marked with "(required)" text, not only `*`. |
| C12 | Segmented choice | two radio buttons styled as tabs | "Book a workshop" / "Send a message" (radio group in a `fieldset` with `legend`). Keyboard: arrow keys (native radio). |
| C13 | Alert / status | `div role="status"` (success) / `role="alert"` (errors) | Icon + title + body + action. |
| C14 | Error summary | top of form, `role="alert"`, `tabindex="-1"`, focused on failed submit | Lists each error as an anchor link to the field. |
| C15 | Post card (journal) | core query loop | Featured image 3:2, category tag, h2 (h3 inside archive?) title linked, date, excerpt 25 words, "Read more" with visually-hidden post title. |
| C16 | Post meta + related | single post | Date, category, reading time; "More from the journal" (2 related posts, same query-loop pattern) and a CTA to workshops. |
| C17 | Info list (contact) | `dl` | Hours, area, email (`hello@bloomandroot.example`, reserved `.example` domain, shown as text not `mailto:`). No phone row at all (honesty rule). |
| C18 | Footer | existing v2 footer | Keep columns + fictional-business note. Add "Privacy" link (C19) and "Sitemap" link (`/wp-sitemap.xml`). Text contrast on footer bg must pass. |
| C19 | Privacy note page | new page `privacy` | Short: what the form stores, retention (deleted after 90 days, see 5.6), that the site is a demo. Linked from the form. |

---

## 3. Page wireframes

Legend: `[img]` image, `(btn)` button, `{ }` component id. Mobile = single column, same order unless stated.

### 3.1 Home `/`
```
+--------------------------------------------------------------+
| Bloom & Root            Plants Workshops Journal About Contact (Book a workshop) |
+--------------------------------------------------------------+
| {C2} [botany-flowers.webp, dim 50]                           |
|   H1  Plants that make a room breathe                        |
|   Small plant studio. We pot, deliver and teach you how      |
|   to keep them alive.                                        |
|   (See the plants)  (Book a workshop)                        |
+--------------------------------------------------------------+
| {C7} Local nurseries | 24h city delivery | Care card | Small groups |
+--------------------------------------------------------------+
| {C3} H2 Shop by plant type                       See all ->  |
| {C4}[anthuriums]   {C4}[cactus]       {C4}[sunflowers]       |
|  Anthuriums         Cacti & succ.      Seasonal stems        |
|  From €18        From €9         From €14           |
+--------------------------------------------------------------+
| band --br-sand                                               |
| [grid-flower-1]  | H2 Workshops at the potting bench         |
|                  | 2 lines + next 2 workshops (title, day)   |
|                  | (Book a workshop)  (All workshops)        |
+--------------------------------------------------------------+
| H2 From the journal   {C15} x3 (latest posts)                |
+--------------------------------------------------------------+
| {C9} H2 Not sure what fits your room? Send us a message.     |
|      (Send a message -> /contact/?type=message#enquiry)      |
+--------------------------------------------------------------+
| footer {C18} ... "Bloom & Root is a fictional business..."   |
```

### 3.2 Plants `/plants/`
```
breadcrumb {C10}: Home / Plants
H1 Plants   (page title block)
Lead: Grown by local nurseries, checked in the studio, delivered in the city within 24 hours.
H2 Indoor favourites       -> 3x {C4} Anthuriums, Cacti & succulents, Seasonal stems
H2 Garden & balcony        -> 3x {C4} Hibiscus, Delphinium, Bellflower
Each card: [img 1:1] H3 name, 1 line care, light/water icons + text, price
{C9} H2 Learn to keep them thriving -> (See workshops)
```
Each card's alt text describes the photo, e.g. "Red anthurium flowers with glossy green leaves".

### 3.3 Workshops `/workshops/`
```
Home / Workshops
H1 Workshops
Lead: Small groups (max 8), real soil, no experience needed. Tools and soil included.
3x {C5}
 [grid-flower-2]  H3 Repotting basics
   Saturdays 10:00 · 90 min · max 8 seats · €35
   Pick a pot, learn roots, drainage and soil mixes.
   (Book this workshop)
 [flower-meadow-square] H3 Balcony meadow  · Sundays 11:00 · 2 h · max 10 · €40
 [botany-flowers-closeup] H3 Plant doctor hour · Thursdays 17:00 · 60 min · max 6 · Free
H2 What to expect   (3-item list: arrive 10 min early, bring nothing, take your plant home)
H2 Questions        <details> FAQ x4 (cancel policy, kids, accessibility, gift)
{C9} Private group? (Send a message)
```
Workshop data is defined once in PHP (`Bloom_Workshops::all()`: slug, title, weekday, time, duration_min, seats_max, price_eur, image, summary) and used by the cards, the booking `<select>`, server validation and Event JSON-LD. Dates: "next occurrence" computed from weekday (see 7.3).

### 3.4 About `/about/`
```
Home / About
H1 About Bloom & Root
2 cols: story text (2 short paragraphs) | [malibu-plantlife] alt "Shelves of potted plants in the studio"
H2 How we work   {C7} 3 items: fewer plants/more care, care card, delivery bike
(No people section: Decision Q2. `man-in-hat.webp` is not used.)
{C9} Come and get your hands dirty (Book a workshop)
```

### 3.5 Contact `/contact/`  (anchor `#enquiry` on the form section)
```
Home / Contact
H1 Contact & bookings
Lead: Book a workshop seat or ask us anything. We reply within one working day.
+-------------------------------+------------------------------+
| FORM CARD {C11-C14} (7/12)    | ASIDE (5/12)                 |
|                               | H2 Visit the studio          |
|                               | {C17} Hours Tue-Sat 10-18    |
|                               |   hello@bloomandroot.example |
|                               |   Area: city centre (demo)   |
|                               | [location.webp] alt "Map     |
|                               |   illustration of the studio |
|                               |   area"                      |
|                               | Note: "This is a demo site.  |
|                               |   Messages are stored for    |
|                               |   the demo and never answered|
|                               |   as a real business."       |
+-------------------------------+------------------------------+
Mobile: form first, aside after.
```
Form detail in section 4.

### 3.6 Journal `/journal/`
```
Home / Journal
H1 Journal
Lead: Short, practical plant care notes from the studio.
Grid {C15} 3 cols / 1 col mobile
Pagination (core) if > 9 posts
```
H1 must come from the page title (posts page: TT5 `home.html` template shows no title by default; add a heading block via the template or render through `the_title` of the posts page; verify exactly one h1).

### 3.7 Single post `/<post-slug>/`
```
Home / Journal / Five plants that forgive a missed watering
[category tag] H1 title
Date · 2 min read
[featured image 16:9, alt descriptive]
Body (720px measure) - expand each post to 4-6 short paragraphs with one H2 inside
Box: "Want hands-on help?" -> Plant doctor hour (link)
H2 More from the journal (2 {C15})
```

### 3.8 404
TT5 404 kept; add body line + links to Plants, Workshops, Contact. `noindex` (core already).

---

## 4. Contact flow

### 4.1 Structure
```
<section id="enquiry" aria-labelledby="enquiry-title">
 H2 (visually hidden ok) "Send an enquiry"
 [Error summary C14 - hidden until needed]
 fieldset: legend "What would you like to do?"
   (o) Book a workshop   ( ) Send a message      {C12}
 --- Booking fields (shown when booking) ---
 Workshop (required)    <select> Repotting basics - Sat 10:00 - €35 ...
 Date (required)        <select> next 6 valid dates for the chosen workshop
                        (server computed for ALL workshops and printed in the
                         inline config; JS swaps the options on workshop change;
                         no-JS: one <select> with optgroups per workshop,
                         labelled "Repotting basics - Sat 12 Dec")
 Seats (required)       <input type=number min=1 max=4 value=1>
                        hint: "Up to 4 per booking. €35 per seat, pay at the studio." live total "Total: €70"
 --- Shared ---
 Name (required)        autocomplete=name
 Email (required)       type=email autocomplete=email
 Phone (booking only, OPTIONAL)  type=tel autocomplete=tel, hint "Only if you want a call about changes"
 --- Message fields ---
 Subject (required)     text input, max 120
 Message (required)     textarea 10..2000 chars, live counter "0 / 2000"
 Notes (booking, optional) textarea max 1000, hint "Allergies, access needs, gift booking..."
 [ ] I understand this is a demo site and my details are stored for the demo. (required) link Privacy
 honeypot: <div class="br-hp" aria-hidden="true"><label>Website<input name="br_website" tabindex="-1" autocomplete="off"></label></div>
 hidden: action, br_token (server-rendered, replaced on load by GET /bloom/v1/token), type
 (Send booking request) / (Send message)   - label follows type
</section>
```
Pre-selection from query: `?type=booking&workshop=repotting-basics` selects the tab and workshop. Hidden groups use the `hidden` attribute and their inputs are `disabled` so they are not submitted or validated.

Works without JS: normal POST to `admin-post.php` (action `bloom_enquiry`), server validates, redirects back (PRG) to `/contact/?enquiry=sent&ref=BR-...#enquiry` or re-renders with errors from a short-lived transient keyed by a token in the redirect (`?enquiry=error&t=...`). With JS: `fetch` POST (form-encoded, `credentials: 'same-origin'`) to REST `bloom/v1/enquiry` returning JSON; same validator function. If REST fails with a non-JSON response (host blocking `/wp-json/`), JS falls back to a normal form submit to `admin-post.php`.

### 4.2 Validation rules (client = server; server is the source of truth)

| Field | Rule | Error copy |
|---|---|---|
| type | `booking` or `message` | "Choose booking or message." |
| workshop | one of known slugs | "Choose a workshop." |
| date | Y-m-d, in the valid list for that workshop, >= tomorrow, <= 90 days | "Choose one of the listed dates." |
| seats | int 1..4 | "Choose between 1 and 4 seats." |
| name | 2..80 chars after trim | "Enter your name." |
| email | `is_email()` / type=email | "Enter an email address like name@example.com." |
| phone (optional) | empty, or 7..20 chars of `[0-9 +()-]` | "Enter a phone number, digits and + only." |
| subject | 3..120 | "Add a short subject." |
| message | 10..2000 | "Your message needs at least 10 characters." / "Keep it under 2000 characters." |
| notes | 0..1000 | "Keep notes under 1000 characters." |
| consent | checked | "Please tick the box to continue." |

Client: validate on submit, then on `blur`/`input` for fields that already showed an error (no errors while first typing). Field error: `aria-invalid="true"`, `aria-describedby` = hint id + error id, red border + icon + text.

### 4.3 Spam protection (no external services)
1. Token (Decision Q4): `br_token` = `{issued_unix}.{hmac}` where hmac = `hash_hmac('sha256', 'bloom_enquiry|' . $issued, wp_salt('nonce'))`, compared with `hash_equals`. One token covers both "nonce" and time check (no separate `br_ts`, no `wp_create_nonce`, which for logged-out users is the same for every visitor anyway). Rendered into the HTML for the no-JS path and fetched fresh by JS on form load from `GET /wp-json/bloom/v1/token` (send `nocache_headers()`). JS fetches again on S5 and before a retry if the token is older than 1 h.
2. Honeypot `br_website` non-empty -> pretend success (return a fake ref, store nothing) to not tip off bots.
3. Time check from the token: reject if < 3 s or > 2 h old (S5).
4. Rate limit: per IP hash (`wp_hash(ip)`, IP never stored raw) transient counter, max 5 submissions / 10 min and 20 / day -> HTTP 429 with copy below.
5. Content limits: max lengths above, reject > 2 links in message, strip tags.

### 4.4 States and copy

| State | Trigger | UI | Copy |
|---|---|---|---|
| S0 Idle | page load | Booking tab selected by default (or from query) | Button: "Send booking request" / "Send message" |
| S1 Field error (client) | submit with invalid fields | Error summary focused, field errors inline, nothing sent | Summary title: "There are {n} problems with your form" (1: "There is 1 problem with your form"), list of links |
| S2 Submitting | valid submit | Button disabled, `aria-busy="true"` on form, spinner + label change, inputs `readonly`; double submit blocked | Button: "Sending..."; live region (polite): "Sending your request" |
| S3 Success | 200 | Form replaced by success panel, focus moves to its heading (`tabindex=-1`) | Booking: H2 "Request received" · "Thanks, {first name}. We've saved your booking request for **{workshop}** on **{Sat 12 Dec 2026, 10:00}**, **{2} seats** (total {€70}, pay at the studio)." · "Your reference: **BR-26-0042**" · "This is a demo site, so nobody will call you. In a real studio you'd get a confirmation email within one working day." · links (Book another) (Back to workshops). Message: H2 "Message sent" · "Thanks, {first name}. Reference **BR-26-0043**. Subject: {subject}." same demo note · (Send another message) |
| S4 Server validation error | 422 | Same as S1 with server messages mapped to fields | as S1 |
| S5 Expired / bad nonce | 403 | Alert (C13 error), keep all values, refresh token automatically | "This page was open for a while, so the form expired. We've refreshed it; please press send again." |
| S6 Rate limited | 429 | Alert, keep values, no countdown | "Too many messages from this connection. Please wait a few minutes and try again." |
| S7 Network/server error | fetch fails / 5xx / timeout 15 s | Alert with (Try again) button that resubmits same data; values kept | Title "We couldn't send your form" · "Check your connection and try again. Nothing was lost." · (Try again) |

Reference format: `BR-YY-NNNN` = `BR-` + 2-digit year + post ID zero-padded to 4 (race-free; set after `wp_insert_post`).

---

## 5. Enquiries data model and admin

### 5.1 Decision: custom post type `bloom_enquiry` (not a custom table)
Reasons: no schema migrations on FTP-only hosting (no WP-CLI to run upgrades); free admin list table, trash, capabilities, revisions-free storage; `wp_count_posts` for badges; exports with core tools; easy cleanup on uninstall. Volume is tiny (demo), so meta queries are fine. A custom table would only win at thousands of rows/day or heavy reporting.

- `register_post_type('bloom_enquiry', public=false, show_ui=true, show_in_menu=false (own menu), supports=['title'], capability_type='post', map_meta_cap=true, capabilities create_posts => 'do_not_allow')` -> no "Add new".
- Custom post statuses: `br_new`, `br_progress`, `br_done` (`register_post_status`, `show_in_admin_status_list=true`, `show_in_admin_all_list=true`, `public=false`, `protected=true`, labels "New", "In progress", "Done"). Trash = core. Core's edit-screen status dropdown ignores custom statuses, so the detail screen uses its own status `<select>` in a meta box saved on `save_post_bloom_enquiry` (nonce + `edit_post` cap).
- Seen flag (Decision Q5): `_br_seen` = 1 set when an admin opens the detail screen. Status is never changed by opening.
- post_title: `BR-26-0042 · Booking · Repotting basics` / `BR-26-0043 · Message · {subject}`.
- post_content: message or notes (plain text, `sanitize_textarea_field`).
- Meta (all prefixed `_br_`, so hidden from custom fields box): `_br_type` (booking|message), `_br_ref`, `_br_name`, `_br_email`, `_br_phone`, `_br_subject`, `_br_workshop` (slug), `_br_date` (Y-m-d), `_br_seats` (int), `_br_total_eur` (int), `_br_seen` (0/1), `_br_ip_hash`, `_br_notes_internal` (admin notes). Not stored: raw IP, user agent, referrer (data minimisation).
- No seat inventory: a booking is a request the studio confirms. Max 4 seats per request.
- Retention (Decision Q8): daily WP-Cron (scheduled on activation AND re-scheduled on `init` if missing, because FTP deploys skip activation) force-deletes enquiries older than 90 days, any status incl. trash. WP-Cron on InfinityFree runs on visits only; fine. `uninstall.php` removes posts, meta, options and the cron hook.

### 5.2 Admin menu
Top-level "Enquiries" (dashicons-email-alt, position 26), capability `edit_posts` (view) / `manage_options` (settings). Badge: `Enquiries <span class="awaiting-mod count-N"><span class="pending-count">N</span></span>` where N = enquiries with `_br_seen` = 0 (not trashed); hidden when 0. Count cached in a transient, cleared on insert / seen / trash.
Submenus: All enquiries · Settings. (Type is a list filter, not separate submenus.)

### 5.3 List screen (`edit.php?post_type=bloom_enquiry`, customised)
```
Enquiries
All (12) | New (3) | In progress (2) | Done (7) | Trash (1)
[Type: All v] [Month v] (Filter)      [Search]
Bulk actions: Mark in progress / Mark done / Move to Trash (add the first two via `bulk_actions-edit-bloom_enquiry` + `handle_bulk_actions-edit-bloom_enquiry`)
-------------------------------------------------------------------
[ ] Ref        Type     From              Summary                  Workshop date   Status   Received
[ ] BR-26-0042 Booking  Lena K. lena@...  Repotting basics, 2 seats Sat 12 Dec     ● New    2 h ago
[ ] BR-26-0043 Message  Omar S.           "Leaves turning yellow"   -               In prog. Yesterday
```
- Columns sortable: Ref, Received, Workshop date. Status shown as pill (new = clay, progress = amber, done = moss) with text.
- Row actions: View · Mark done · Trash. Unseen rows bold plus visually-hidden "Unseen" text. Search also covers `_br_ref`, `_br_name`, `_br_email` via the `posts_search` filter (`$wpdb->esc_like`).
- No CSV export (cut).

### 5.4 Detail screen (post edit screen with custom meta boxes, editor removed)
```
BR-26-0042 · Booking                      [Status: New v] (Update)
+---------------------------------+  +------------------------+
| Details                         |  | Actions                |
| Name     Lena K.                |  | Reply by email (mailto)|
| Email    lena@example.com (copy)|  | Mark done              |
| Phone    ...                    |  | Move to Trash          |
| Workshop Repotting basics       |  +------------------------+
| Date     Sat 12 Dec 2026, 10:00 |  | Meta                   |
| Seats    2 (€70)             |  | Received 5 Dec 14:02   |
| Notes    ...                    |  | Source /contact/       |
+---------------------------------+  +------------------------+
| Internal notes (textarea, saved as _br_notes_internal)       |
+--------------------------------------------------------------+
```
Opening an item sets `_br_seen` = 1 (badge drops) but does NOT change status (Decision Q5). All output escaped (`esc_html`, `esc_attr`, `esc_url`). Reply link: `mailto:` with subject `Re: {ref}`, built with `rawurlencode`.

Endpoints: `GET /wp-json/bloom/v1/token` and `POST /wp-json/bloom/v1/enquiry` (both `permission_callback => '__return_true'`; token, honeypot, rate limit and validation checked inside; return `WP_REST_Response` 200/422/403/429). No dates endpoint (dates ship in the inline config). No-JS fallback: `admin_post_nopriv_bloom_enquiry` + `admin_post_bloom_enquiry`. The toolkit does not touch these routes (section 0); test with it active anyway (section 12).

### 5.5 Settings (Enquiries > Settings)
- Notify by email (Decision Q1): checkbox, default OFF, + recipient (default `admin_email`). The Enquiries screen and badge are the main tracking tool.
- Email via `wp_mail`, subject `[Bloom & Root demo] New booking BR-26-0042`, plain-text body with fields + admin link. `Reply-To` = visitor email (sanitized, no header injection: reject CR/LF). Note: InfinityFree limits/blocks PHP mail; failure must never break the submission (log to enquiry meta `_br_mail_failed`).
- Visitor confirmation email: OFF and not offered (avoid sending mail to arbitrary addresses from a demo; spam-abuse vector).
- Retention fixed at 90 days (shown as text, not a setting).

---

## 6. SEO

### 6.1 Titles and descriptions
Stored per page in post meta `_br_seo_title` / `_br_seo_desc` (seeded), used by `document_title_parts` and the meta description; fallbacks as today. Title pattern: `{Title} | Bloom & Root (demo)`; home keeps the plugin-demo title. Titles <= 60 chars, descriptions 120-155.

| Page | Title | Meta description | Schema | OG image |
|---|---|---|---|---|
| Home | Speed & Security Toolkit for WordPress: live demo | (existing DESC) | WebSite + Organization/`Store` (fictional) | `assets/og-image.jpg` |
| Plants | Indoor & balcony plants \| Bloom & Root (demo) | Anthuriums, cacti, seasonal stems and garden plants, checked in the studio and delivered across the city in 24 hours. Demo shop. | WebPage + BreadcrumbList (no Product/ItemList: no real offers) | category-anthuriums.webp |
| Workshops | Plant workshops for beginners \| Bloom & Root (demo) | Small-group repotting, balcony meadow and plant doctor workshops. No experience needed, tools and soil included. Book a seat online. | BreadcrumbList + Event x3 (next date each) | grid-flower-2.webp |
| About | About our small plant studio \| Bloom & Root (demo) | From market stall to plant studio: fewer plants, more care, a care card for every room and a delivery bike. | WebPage + BreadcrumbList | malibu-plantlife.webp |
| Contact | Contact & workshop booking \| Bloom & Root (demo) | Book a workshop seat or send us a question. Open Tuesday to Saturday, 10:00 to 18:00. Replies within one working day. | ContactPage + BreadcrumbList | location.webp |
| Journal | Plant care journal \| Bloom & Root (demo) | Short, practical plant care notes: watering, light, flowering and planting for bees. | CollectionPage/Blog + BreadcrumbList | botany-flowers-closeup.webp |
| Post: Five plants... | Five plants that forgive a missed watering \| Bloom & Root | Travel a lot or forget to water? Start with cacti, snake plants, ZZ plants, ponytail palms and jade. Here is when to water them. | BlogPosting + BreadcrumbList | featured (category-cactus.webp) |
| Post: Why your anthurium... | Why your anthurium stopped flowering \| Bloom & Root | It is usually light. Where to move your anthurium, how to feed it and how dry the soil should get between waterings. | BlogPosting + BreadcrumbList | category-anthuriums.webp |
| Post: Planting a balcony for bees | Planting a balcony for bees \| Bloom & Root | Pick flowers that open spring to autumn, skip double petals and give bees pollen they can reach. A simple balcony plan. | BlogPosting + BreadcrumbList | flower-meadow-square.webp |
| Privacy | Privacy \| Bloom & Root (demo) | What the demo contact form stores and when it is deleted. | WebPage | default |

OG image rule (Decision Q3): home keeps `assets/og-image.jpg`. Every other row's image is a static 1200x627 JPG at `assets/og/{name}.jpg` (e.g. `assets/og/category-anthuriums.jpg`), generated once from the TT5 bundled image and committed (quality 80, < 120 KB each). Privacy and unlisted URLs use `assets/og-image.jpg`. Output `og:image:alt` describing that image, width 1200, height 627, `og:image:type image/jpeg`. Generate on macOS: `sips -s format jpeg -s formatOptions 80 --resampleWidth 1200 IN.webp --out tmp.jpg && sips -c 627 1200 tmp.jpg --out assets/og/NAME.jpg` (centre crop; check each by eye; if the source is under 1200px wide, upscale is acceptable for OG).

Also: `og:type=article` + `article:published_time`/`modified_time` on posts; `twitter:card summary_large_image`.

### 6.2 JSON-LD (one `<script type="application/ld+json">` with `@graph`, printed in `wp_head`)
- Organization node `#studio`: `@type: ["Store","LocalBusiness"]`, name "Bloom & Root (fictional demo)", `description` starting "Fictional plant studio used as a demo site for the Speed & Security Toolkit WordPress plugin. Not a real business.", url, logo/image, `openingHoursSpecification` Tu-Sa 10:00-18:00, `email` hello@bloomandroot.example. NO street address, geo or telephone (do not invent a findable place). Note: without address Google won't show local rich results - that's intended.
- WebSite `#website`: name, url, publisher `#studio`, `inLanguage`.
- WebPage per page with `breadcrumb` ref and `isPartOf #website`.
- BreadcrumbList: from the same data as C10.
- Event per workshop: name, description, `startDate` (next occurrence ISO 8601 with site timezone offset), `endDate`, `eventStatus EventScheduled`, `eventAttendanceMode OfflineEventAttendanceMode`, `location` = Place {name "Bloom & Root studio (fictional)"} (address omitted -> Event rich results may not validate; acceptable, documented), `organizer #studio`, `offers` {price, priceCurrency EUR, availability InStock, url contact booking link, validFrom}, image, `maximumAttendeeCapacity`. Event schema is the one rich-result type here that depends on fake-ish data (future dates for a fictional studio); it is kept because the description and location name say "fictional".
- BlogPosting: headline, description, image, datePublished, dateModified, author {Organization #studio} (no fake person), publisher #studio, mainEntityOfPage, `wordCount`.
- Output with `wp_json_encode(..., JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)`.

### 6.3 Other SEO items
- Canonical: core on singular; ours elsewhere (keep). Strip tracking params. Paginated journal: self-canonical.
- One h1 per page (check list above); headings in order h1 > h2 > h3, card titles h3 under a section h2 (plants page needs the two h2s added).
- Alt text: every content image has a descriptive alt (write per image, table in implementation); decorative images (cover background, icons) `alt=""` / `aria-hidden`.
- Internal links: cards link to their section/booking; posts link to a relevant workshop/plant section; home links to latest posts; footer sitemap link.
- Sitemap: core `wp-sitemap.xml`; exclude `bloom_enquiry` (non-public so already excluded) and users provider (`wp_sitemaps_add_provider` filter remove 'users').
- robots.txt via `robots_txt` filter: `Disallow: /wp-admin/` + `Allow: /wp-admin/admin-ajax.php` + `Sitemap: {home}/wp-sitemap.xml`. Local/non-live host: `noindex` via `wp_robots` so the localhost copy is never indexed. Contact success URLs (`?enquiry=`) get `noindex`.
- Feed links stay. Language (Decision Q6): en-GB. FTP-only host cannot install a language pack, so the plugin filters `locale` to `en_GB` on the front end only (`! is_admin()`); English strings need no .mo file. Result: `<html lang="en-GB">`, `og:locale en_GB`, JSON-LD `inLanguage en-GB`. Copy uses British spelling, dates "Sat 12 Dec 2026, 10:00", prices "€35".
- Performance (the plugin's own story): hero image not lazy + `fetchpriority=high`; all other images `loading=lazy` + width/height; `bloom.css` < 12 KB, `contact.js` < 10 KB, enqueued only on contact; no web fonts beyond theme's.

---

## 7. Implementation notes

1. Files: `bloom-demo-content.php` (bootstrap, keep seeding) + split into `includes/class-bloom-seo.php`, `includes/class-bloom-workshops.php`, `includes/class-bloom-enquiries.php` (CPT, REST, validation), `includes/class-bloom-admin.php`, `assets/bloom.css`, `assets/contact.js`, `assets/admin.css`.
2. Migration v3 re-seeds page content only if the page was not edited by a human (compare stored hash `_br_seed_hash` with current content) - prevents overwriting manual edits.
3. Dates: use `wp_timezone()`; next valid dates skip public holidays? No - keep simple: next 6 matching weekdays starting tomorrow.
4. Everything escaped on output, sanitized on input, capability + nonce on every admin action.
5. Strings wrapped in `__()` with text domain `bloom-demo` (no translations shipped).

---

## 8. Accessibility checklist (WCAG 2.2 AA)
- [ ] Text contrast >= 4.5:1 (large >= 3:1), UI borders/focus >= 3:1; cover text checked against the brightest image area.
- [ ] Visible focus ring on every interactive element (`:focus-visible`), never removed.
- [ ] Skip link "Skip to content" (TT5 has it; verify target works).
- [ ] Tap targets >= 44x44 (2.5.8 minimum 24, aim 44).
- [ ] One h1, logical heading order, landmarks: header, nav (labelled), main, footer, breadcrumb nav labelled.
- [ ] All form fields have `<label for>`; hints and errors linked via `aria-describedby`; `aria-invalid` on error; required stated in text; `autocomplete` tokens set.
- [ ] Booking/message switch is a fieldset/legend radio group; hidden groups use `hidden` + `disabled`.
- [ ] Error summary focused on failed submit; success heading focused; status messages via `role="status"`/`aria-live` (4.1.3).
- [ ] No time limits that lose data (expired token keeps values); rate-limit message announced once.
- [ ] Images: meaningful alt or empty alt for decorative; no text in images except OG.
- [ ] Works at 320px width and 200% zoom without horizontal scroll (1.4.10).
- [ ] `prefers-reduced-motion` respected; no motion required.
- [ ] Links distinguishable without colour (underline).
- [ ] Form fully usable without JavaScript.
- [ ] Admin screens: status pills have text, not colour only; bulk actions keyboard reachable (core).

---

## 9. Acceptance criteria (reviewer can test)

Visual / UX
1. At 375px, 768px and 1280px no page has horizontal scroll; cards are 1 / 2 / 3 columns.
2. Every page shows the fictional-business note in the footer.
3. Workshop "Book this workshop" opens Contact with Booking selected and that workshop preselected.
4. Lighthouse (mobile, local): Accessibility >= 95, SEO = 100, Best practices >= 95, Performance not lower than before this change by more than 3 points.
5. axe DevTools: 0 serious/critical issues on all 10 URLs.

Contact form
6. Empty submit: error summary appears with one link per error, focus is on it, nothing is stored.
7. Invalid email "abc": inline "Enter an email address like name@example.com."; fixing it clears the error on blur.
8. Valid booking: button shows "Sending...", then success panel with workshop, date, seats, total and a `BR-YY-NNNN` reference; the same reference is in wp-admin.
9. Valid message: success panel with subject and reference.
10. With JS disabled both flows work (PRG; refresh after success does not create a duplicate).
11. Filling the honeypot (devtools) shows success but stores nothing.
12. Submitting within 3 s of load (scripted) is rejected; 6 submissions within 10 min from one IP -> 6th gets the rate-limit message.
13. Tampered nonce -> expired-form message, values kept, resend works.
14. Network offline in devtools -> error alert with "Try again"; values kept; retry after going online succeeds once.
15. Server rejects seats above the limit and unknown workshop slugs even if the client is bypassed (curl).

Admin
16. "Enquiries" menu shows a badge equal to the number of New items; hidden at 0.
17. List filters by status, type and month; search finds by name, email and reference.
18. Detail view shows all fields escaped (submit `<script>` as name -> shown as text).
19. Status change and bulk "Mark done" update counts and badge.
20. Notifications default OFF. Turned on, a `wp_mail` is attempted; the local container has no mailer, so it fails, `_br_mail_failed` is set and the submission still returns success.
21. No "Add new" button; subscribers cannot see the menu.

SEO
22. Each of the 10 URLs has a unique `<title>` and meta description matching section 6.1.
23. Rich Results Test / Schema validator: JSON-LD parses on every page; BlogPosting on posts, Event x3 on workshops, BreadcrumbList on all non-home pages; Store node says "fictional".
24. Exactly one `<h1>` per page (`curl | grep -c '<h1'` = 1).
25. Every `<img>` in main content has an alt attribute; content images have non-empty alt.
26. `/robots.txt` lists the sitemap; `/wp-sitemap.xml` lists pages and posts, no users, no enquiries; localhost has `noindex`, live host does not.
27. OG tags on each page show the page's own title, description and image (check with a share debugger after deploy).

---

## 10. Decisions (owner, 5 Dec 2026)

| # | Decision | Where applied |
|---|---|---|
| Q1 | Email notification setting kept, **default OFF**. The wp-admin Enquiries screen with its badge is the main way to track enquiries. Mail failure never blocks a submission. No visitor confirmation email. | 5.5 |
| Q2 | **No fictional team members** (no people, no names, no `man-in-hat.webp`). | 3.4 |
| Q3 | OG images: **static 1200x627 JPGs in `assets/og/`**, generated once from bundled TT5 images; home keeps `assets/og-image.jpg`. | 6.1 |
| Q4 | Nonce vs cache: **fresh token fetched over REST on form load** (`GET /bloom/v1/token`); no cache exclusions. | 4.3, 5.4 |
| Q5 | Opening an enquiry **does not change status**; it sets `_br_seen` so the badge count drops. Status changes are explicit. | 5.1-5.4 |
| Q6 | **en-GB** (`locale` filter on the front end, British copy, "€35", "Sat 12 Dec 2026, 10:00"). | 6.3 |
| Q7 | **No testimonials** or reviews of any kind. | C8 |
| Q8 | **Retention 90 days**, fixed, via daily cron. | 5.1, C19 |
| - | **Honesty**: footer fictional-demo note on every page, demo note beside the form and in the success panel, "fictional" in Organization/Event schema. No address, phone, map pin, reviews or people. Email only on the reserved `.example` domain. | 0, C17, 4.4, 6.2 |

---

## 11. Review notes (design review, 5 Dec 2026)

Checked against the running site (all 6 pages 200, one `<h1>` each, `lang="en-US"`, `/wp-json/` 200, `/wp-json/wp/v2/users` 404 with the toolkit active), `bloom-demo-content.php` and the toolkit source.

Changed, and why:
1. **Toolkit compatibility made concrete** (new block in section 0). The spec assumed a toolkit page cache and REST lockdown that do not exist; the real risks are `defer_scripts` (inline `'after'` config would run before the deferred file) and the users-route removal. Removed the "whitelist bloom/v1" step.
2. **Token simplified** (4.3): one HMAC token = nonce + time check, fetched fresh over REST (Q4). `wp_create_nonce` for logged-out users is shared by all visitors, so it added nothing.
3. **Seat inventory cut** (4.1, 4.2, S8, 5.1, Event offers). A small studio takes booking *requests*; live seat counts need locking, add a dates endpoint and a fully-booked state, and are fake precision for a demo. Max 4 seats per request.
4. **Dates endpoint cut**: 3 workshops x 6 dates ship in the inline config; no-JS uses one `<select>` with optgroups instead of a free date input that needs weekday validation.
5. **Phone optional, not stored data we don't need**: no UA, raw IP, source URL (data minimisation; privacy page stays short).
6. **Admin trimmed**: no CSV export, no Bookings/Messages submenus, no workshop filter, no "Mark new" bulk action. Added what core does *not* give for custom statuses (status meta box, bulk handlers, search on meta) so the developer is not surprised.
7. **Badge = unseen**, not `br_new` (Q5), so status stays honest and the badge still drops.
8. **Cut gold-plating**: theme.json token mapping, plant filter chips, copy-reference button, rate-limit countdown, testimonials, team, ItemList/AboutPage schema.
9. **Honesty fixes**: removed the "Demo phone number" row; email shown as text, not a mailto that goes nowhere.
10. **OG** pinned to 1200x627 to match the existing image and the hard-coded `og:image:height` in `Bloom_Seo::meta()`; added a reproducible `sips` command.
11. **Cron on FTP hosting**: activation hooks don't run on FTP deploy, so schedule on `init` if missing. Same for the v3 migration: run it from `init` when `bloom_demo_version < 3`, not only on activation.
12. **en-GB without a language pack**: `locale` filter, front end only.

Not changed (deliberately): tokens, type scale, wireframes, validation copy, states S1-S7, JSON-LD shape, accessibility checklist and acceptance criteria (except removed features).

Remaining risks:
- InfinityFree may block or throttle `/wp-json/` or `admin-post.php` for some requests (its anti-bot JS cookie challenge). JS falls back to the no-JS POST; verify on the live host after deploy.
- `wp_mail` on InfinityFree is unreliable; that is why notifications default off.
- Event rich results will not validate without an address; accepted.
- The `locale` filter also changes date/number formats from core functions on the front end; check footer/journal dates after the switch.

---

## 12. Implementation checklist (front-end developer, in order)

Setup for every step: `cd /Users/zimozi/Repos/wp-speed-security && docker compose up -d`; `WP="docker compose run --rm cli wp"`; site `http://localhost:8088`. Keep Speed & Security Toolkit **active** throughout (`$WP plugin list` shows both active). Headless checks: `npx playwright` or Chrome `--headless --dump-dom`; a11y: `npx @axe-core/cli http://localhost:8088/contact/`.

1. **Split files, no behaviour change.** Move `Bloom_Seo` to `includes/class-bloom-seo.php`, require from the main file. Test: `php -l` each file (`$WP eval 'echo 1;'` shows no fatal); all 6 URLs still 200 and `curl -s URL | grep -c '<h1'` = 1.
2. **en-GB.** `locale` filter on front end. Test: `curl -s localhost:8088/ | grep -o '<html[^>]*>'` shows `lang="en-GB"`; wp-admin still loads.
3. **`assets/bloom.css`** with tokens (section 1), cards, buttons, focus ring, footer contrast. Enqueue on front end. Test: file < 12 KB (`wc -c`); `curl -s / | grep bloom.css`; screenshots at 375/768/1280 show no horizontal scroll.
4. **`Bloom_Workshops::all()` + next-6-dates helper** (`wp_timezone()`). Test: `$WP eval 'print_r(Bloom_Workshops::dates("repotting-basics"));'` prints 6 Saturdays starting after today.
5. **v3 content migration** (runs on `init` when `bloom_demo_version < 3`, skips pages whose `_br_seed_hash` no longer matches): new page copy, plant h2 sections, workshop cards with booking links, about without people, contact with `[bloom_contact]`, privacy page, descriptive alts, € prices, no phone. Test: `$WP option get bloom_demo_version` = 3; `$WP post list --post_type=page --fields=post_name`; re-running does not duplicate pages; `curl -s /workshops/ | grep -c 'type=booking&amp;workshop='` = 3.
6. **Breadcrumbs (C10).** Test: every non-home page has `nav aria-label="Breadcrumb"` with the last item `aria-current="page"`.
7. **CPT `bloom_enquiry` + statuses + `_br_seen`.** Test: `$WP post-type get bloom_enquiry --field=public` = empty/false; `/wp-sitemap.xml` has no enquiries and no users provider.
8. **Validator + storage** (one PHP function used by REST and admin-post). Test: `$WP eval` calling the validator with an empty array returns all required-field errors; with a valid booking returns no errors.
9. **Token + REST routes.** Test:
   `curl -si localhost:8088/wp-json/bloom/v1/token` -> 200, `Cache-Control: no-cache...`, JSON `{token}`;
   POST valid booking with that token after `sleep 4` -> 200 + `ref` `BR-26-NNNN`;
   immediately (< 3 s) -> 403; tampered token -> 403; seats=9 or workshop=nope -> 422 with field errors; honeypot filled -> 200 and `$WP post list --post_type=bloom_enquiry --post_status=any --format=count` unchanged; 6th POST in 10 min -> 429.
10. **No-JS form** (`[bloom_contact]` + `admin-post.php` + PRG + error transient). Test with curl `-L` and `--form-string` fields: success redirects to `?enquiry=sent&ref=...#enquiry` (page has `noindex`); reloading that URL creates no new post; invalid submit re-renders errors with values kept.
11. **`assets/contact.js`** (vanilla, < 10 KB, `strategy => defer`, config via `wp_add_inline_script(..., 'before')`): tab switch with `hidden`+`disabled`, query preselect, date swap, live total, counter, error summary, states S1-S7, REST-failure fallback to normal submit. Test headless: open `/contact/?type=booking&workshop=repotting-basics`, assert booking radio + workshop selected; empty submit focuses the summary; valid submit shows "Request received" with a ref that exists in wp-admin; offline (route abort) shows "Try again" and keeps values.
12. **Admin**: menu + unseen badge, list columns, filters, meta search, bulk Mark in progress/done, detail meta boxes (status select, internal notes, mailto), seen on open, settings (notify default off). Test: create 2 enquiries -> badge 2; open one -> badge 1, status still New; bulk Mark done updates the status counts; name `<script>alert(1)</script>` shows as text; log in as a subscriber (`$WP user create sub sub@example.com --role=subscriber`, test password from the project seed) -> no Enquiries menu; no "Add New".
13. **Retention cron.** Test: `$WP cron event list | grep bloom`; backdate one enquiry (`$WP post update ID --post_date="2026-08-01 10:00:00"`), `$WP cron event run bloom_enquiry_cleanup` -> it is gone, newer ones remain.
14. **Toolkit compatibility (must pass before merge).** With the toolkit active and **every** switch on, including `defer_scripts` (toggle in Tools > Speed & Security, or `$WP option` on its settings option): `curl -sI /contact/` shows the 4 security headers; `curl -s /contact/ | grep contact.js` shows `defer` once (not `defer defer`) and the inline config before it; headless valid booking + message both succeed; `/wp-json/wp/v2/users` still 404 logged out; `/wp-json/bloom/v1/token` 200. Repeat with `defer_scripts` off. Repeat with the toolkit deactivated (`$WP plugin deactivate speed-security-toolkit`, then reactivate).
15. **SEO**: per-page titles/descriptions (meta), OG JPGs in `assets/og/` (`file assets/og/*.jpg` all 1200x627, each < 120 KB), `og:locale`, JSON-LD `@graph`, robots.txt, local `noindex`. Test: unique `<title>` across the 10 URLs (`for u in ...; do curl -s $u | grep -o '<title>[^<]*'; done | sort | uniq -d` empty); extract JSON-LD and `python3 -m json.tool` parses; `curl -s /robots.txt` lists the sitemap; local pages have `noindex`.
16. **Journal + single post** (C15, C16, posts page h1, related posts). Test: `/journal/` has one h1; each post shows date, reading time, 2 related links.
17. **Final pass**: axe 0 serious/critical on all 10 URLs; Lighthouse mobile thresholds in section 9; 320px and 200% zoom; keyboard-only booking; footer fictional note on every URL (`grep -c fictional`). Then hand to the reviewer with the acceptance list (section 9).
