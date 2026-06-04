# Nexus Template Engine

Agent-assisted document markup for C-Link: upload a customer `.docx`, review AI-proposed dynamic fields, emit a reusable HTML template with shortcodes inlined, fill a form, and render a live PDF preview.

Repository: [construction-link/nexus-template-engine](https://github.com/construction-link/nexus-template-engine)

See [`planning/implementation-plan.md`](planning/implementation-plan.md) for the full design. The doc explains the pipeline, agent contracts, resolver framework, and the shortcode importer.

## Stack

- Laravel 13 + PHP 8.3 (Blade + Alpine.js for UI)
- SQLite (default) for `shortcodes`, `templates`, `template_versions`, `template_fields`
- [PHPWord](https://github.com/PHPOffice/PHPWord) for `.docx` extraction
- [Prism PHP](https://prismphp.com) for the Claude/Anthropic agent (multi-tool)
- [Spatie/Browsershot](https://github.com/spatie/browsershot) for HTML → PDF (optional; a stub renderer is used by default)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan shortcodes:import     # ingests planning/nexus-data/*.json (≈1,379 shortcodes)
```

Add `ANTHROPIC_API_KEY` to `.env` to enable the Extractor agent (Phase C). Without it, agent calls fail; everything else (importer, validator, reconciler, emitter, renderer, PDF) works fine.

### Optional: real Chromium-backed PDF

The default `PDF_RENDERER=stub` returns a placeholder PDF — great for tests but not the real deliverable. To get production fidelity:

```bash
npm install puppeteer
```

Then in `.env`:

```env
PDF_RENDERER=browsershot
# Optional if your binaries aren't on PATH:
PDF_NODE_BINARY=/usr/bin/node
PDF_CHROME_PATH=/usr/bin/chromium
```

## Run the demo

```bash
php artisan serve
```

Open <http://127.0.0.1:8000> and walk through:

1. Upload `tests/Fixtures/sample-subcontract-order.docx` (or your own .docx).
2. Click **Run extraction** — the agent proposes candidates.
3. Accept / reject / rename labels.
4. Click **Confirm & emit template** — produces the reusable HTML template.
5. Fill the form widgets; preview updates live.
6. Click **Download PDF**.

## Tests

```bash
php artisan test
```

The suite covers all phases A–I end-to-end against a fixture. The full `php artisan test` run uses a stub PDF renderer and `Prism::fake`; no real API keys or Chromium are required.

## Architecture cheat-sheet

| Folder | Role |
|--------|------|
| `app/Services/DocumentExtractor.php`              | Phase A — `.docx` → paragraphs + HTML scaffold |
| `app/Services/AI/ExtractorAgent.php`              | Phase C — per-chunk Prism + tool calls |
| `app/Services/AI/Tools/ExtractorToolFactory.php`  | Phase C — `lookup_shortcode`, `propose_new_shortcode`, `get_paragraph` |
| `app/Services/AI/SpanValidator.php`               | Phase D — offset + overlap + label-shape validation |
| `app/Services/AI/ShortcodeReconciler.php`         | Phase D — Levenshtein-based merge proposals |
| `app/Services/Template/TemplateEmitter.php`       | Phase E — emit reusable HTML template |
| `app/Services/Template/TemplateRenderer.php`      | Phase G — render template + form values + JIT |
| `app/Services/Resolver/*`                         | Phase F — Resolver interface + stub implementations |
| `app/Services/Pdf/*`                              | Phase H — Browsershot + stub PDF renderers |
| `app/Console/Commands/ImportShortcodes.php`       | Phase B — Nexus → DB importer |
| `planning/`                                       | Design docs (read these first) |

## API surface

| Method | Path | Phase |
|--------|------|-------|
| `POST`   | `/api/documents`                     | A |
| `POST`   | `/api/documents/{id}/extract`        | C |
| `GET`    | `/api/documents/{id}/candidates`     | D |
| `POST`   | `/api/documents/{id}/confirm`        | D |
| `GET`    | `/api/documents/{id}/confirmed`      | D |
| `POST`   | `/api/documents/{id}/emit`           | E |
| `GET`    | `/api/templates/{id}`                | E |
| `POST`   | `/api/templates/{id}/preview`        | G |
| `POST`   | `/api/templates/{id}/pdf`            | H |

---

Built atop Laravel 13 for the C-Link / Nexus document-creator stack. See [Laravel docs](https://laravel.com/docs).
