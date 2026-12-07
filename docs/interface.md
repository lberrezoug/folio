# Panel interface

How the panel looks and how its theme is built: a compiled Filament theme (Tailwind 4 + Vite).
Compilation happens in Docker, never on the host. The interface carries no business rule.

## Building the theme

- Source: `resources/css/filament/app/theme.css` (imports Filament's theme, Tailwind 4), wired through
  `->viteTheme()` in `AppPanelProvider`.
- Development, without Node on the host:
  `docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/app -w /app -e npm_config_cache=/tmp/.npm node:22.12.0-alpine sh -c "npm ci && npm run build"`
  (same command as in `README.md`), to rerun after any change to the theme or to the
  views and classes Filament uses. Output goes to `public/build` (ignored by git).
- Production: the `assets` stage of `docker/prod/Dockerfile` (Node only while the image is built).
- Tests: `withoutVite()` in `tests/TestCase.php`; the compiled CSS is not needed.

## What is in place

- **Palette**: blue `#2858B8` (the `primary` scale is written by hand in `AppPanelProvider`),
  blue-tinted greys (ink `#14233A`), and a dark mode. Statuses use Filament's colors.
- **Fonts**: the owner chooses the interface font in Settings > Appearance: Geist (default), Manrope,
  Onest or IBM Plex Sans. The same family is used for text and headings. The fonts are bundled from the `@fontsource` packages (OFL licence) and
  served by Folio (`LocalFontProvider`, CSP `font-src 'self'`), never from a third-party CDN.
  Tabular figures (`.fo-num`) are used for amounts.
- **Shapes and effects** (`theme.css`): glass effects (frosted header, menus, modals and
  notifications), soft shadows, large radii, buttons that press in, a halo on the active field.
  Animations are restrained and all motion is disabled by `prefers-reduced-motion`.
- **Navigation**: three groups, "Prospection", "Ventes et facturation" (sales and invoicing) and
  "Missions et documents" (missions and documents) in the French interface. Settings are no longer in
  the sidebar: a Settings page (`/app/parametres`, "Parametres" in the French interface) lists every
  settings screen as cards grouped by topic. It is reached from the user menu, right under "Profil"
  (Profile), and each settings screen has a link back to it. Icons: an own `folio-*` set in
  `resources/svg/folio` (1.7 stroke).
- **"Nouveau" (New) menu** (`App\Filament\Support\NewMenu`): create a prospect, opportunity, interaction,
  quote or invoice, each entry shown only if the user has the matching create permission
  (`canCreate()`); absent for the accountant.
- **Tables**: search, sort and filters kept in the session, pages of 25 rows.
- **Dashboard** (`App\Filament\Pages\Dashboard`, 1 column, then 2 from `lg`):
  - header with today's date and a greeting with the first name (first word of the user's name);
  - a thin banner if e-mail sending is not configured (owner);
  - `CeilingGauge`: collected revenue of the year, ceiling gauge with 80 % and 95 % marks,
    linear projection to December 31 (dotted), remaining amount under the ceiling, estimated IFU;
  - `TodoToday` ("to do today", `App\Support\DashboardTodo`): new inbound requests, reminders to
    approve, due or late opportunity actions, late invoices without a pending reminder,
    upcoming tax deadlines; at most 8 items, each source filtered by the user's permissions;
  - `MonthSummary`: collected this month, late invoices, pending quotes and signature rate
    (the last two hidden from the accountant);
  - `CollectionsByMonth`: CSS bars of collections (same source as the revenue ledger),
    with a table hidden for screen readers;
  - `PipelineByStage`: open stages, count and estimated amount, weighted total (owner).
  All calculations come from `DashboardMetrics` / `RevenueLedger` (brick/math); bar widths are display
  percentages only.
- **Accountant**: gauge, "to do" (late invoices and deadlines), month summary without quotes,
  collections; no pipeline, requests, reminders or sales actions.

## Branding

Source: Settings > Identity > Document appearance (`logo_path`), with an optional dark-mode version
(`logo_dark_path`, used in the application only), and a favicon. The favicon falls back to the logo when
none is set.

- Public routes `GET /brand/logo`, `GET /brand/logo-dark` and `GET /brand/favicon`
  (`BrandLogoController`, `routes/brand.php`), with no session or cookie: the login page displays
  them before authentication.
- Only the file named by the setting is served, and only if it is in `branding/` (a single segment)
  and is a PNG or JPG. No request parameter chooses a file. Otherwise 404.
- Caching: the URL carries `?v=<hash of the path>`. A replaced logo changes URL; a versioned URL is
  served `immutable` for one year, an unversioned URL `no-cache` with an ETag (304).
- Without a logo, the text "Folio" remains. When the logo doubles as the favicon, note that a JPG has no
  transparency and a wide logo is shrunk in the tab.
- A replaced or removed logo is deleted from the private disk.

## Phones and tablets

- **Floating tab bar** at the bottom (`App\Filament\Support\MobileTabs`, view `filament.mobile-tabs`,
  `LAYOUT_END` hook: absent from the login and MFA screens): Home, Requests (with the number of new
  requests), Invoices, New (same list as `NewMenu`, opening upward). Each tab depends on permissions:
  the accountant only has Home and Invoices. The New button of the top bar is hidden at these widths,
  and the page keeps a bottom margin so nothing is hidden. It applies below `lg` (64rem).
- **Tables stacked as cards** below 40rem: `stackedOnMobile()` for every table
  (`AppServiceProvider`), styled by the theme: one line per field (label on the left,
  value on the right), first column as the card title, actions at the bottom right.
- **"To do today"**: titles and details on two lines at most.

## PDF fonts

Documents (quotes, invoices, contracts) have their own fonts, independent of the interface: Settings >
Documents sets the text and heading fonts used by every PDF. See `docs/security.md` and
`resources/fonts/LICENCES.md` for the bundled fonts and their licences.

## Pitfall: frosted glass and minification

Lightning CSS (Tailwind 4) merges `backdrop-filter` and `-webkit-backdrop-filter` when the value is a
variable, and keeps only the last declaration. Always write the prefixed version **first**, otherwise
Chrome and Firefox get no blur (only Safari reads `-webkit-`). Check in
`public/build/assets/theme-*.css` after a change.

## Accessibility

Labels, accessible names, landmarks and contrast are checked automatically. A manual audit with a keyboard
and a screen reader is still to be done: reports are welcome (see `CONTRIBUTING.md`).
