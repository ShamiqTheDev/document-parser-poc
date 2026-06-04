# Implementation Plan: Agent-Assisted Document Markup (POC)

This document is the canonical implementation plan for the **nexus-template-engine** repository. It describes an **agent-pipeline architecture** that takes a customer `.docx`, produces a reusable system-embedded HTML template with shortcodes inlined, and renders a live PDF preview with user inputs + JIT shortcodes resolved.

**Repository baseline:** Laravel 13 (`laravel/framework` ^13.8), PHP ^8.3, fresh skeleton (Vite, Blade welcome view). Document upload, PHPWord integration, AI routes, shortcode storage, and PDF rendering are **not yet implemented** — this plan describes what to build.

**Created:** 2026-05-14  
**Revised:** 2026-05-15 — v2.0 (agent-pipeline architecture; supersedes v1 single-LLM design that was not accepted)  
**Revised:** 2026-05-16 — v2.1 (incorporates shortcodes inventory: Nexus type taxonomy, scoped seed strategy, enriched dictionary entry shape)  
**Revised:** 2026-05-16 — v3.0 (full upload → reusable HTML template → form → live PDF preview loop; adds shortcode importer, resolver framework, HTML template store, Browsershot preview)  
**Revised:** 2026-05-16 — v3.1 (locks tech: Blade + Alpine.js, Prism PHP, SQLite; Nexus is source-dataset only — no runtime integration; importer reads from `planning/nexus-data/`)  
**See also:**
- [nexus-document-creator-context.md](./nexus-document-creator-context.md) — platform reality the POC must eventually integrate with.
- [nexus-shortcodes-inventory.md](./nexus-shortcodes-inventory.md) — concrete inventory of the live shortcode registry; informs the dictionary-seed strategy in §6.
- [ai-document-workflow-problems-and-brainstorm.md](./ai-document-workflow-problems-and-brainstorm.md) — problems this plan attacks + parked design tensions.

---

## What changed vs prior versions

| v1 (not accepted) | v2 (markup only) | v3 (this doc) | Why |
|-------------------|------------------|---------------|-----|
| Single Claude call | Agent pipeline of typed stages | **Same pipeline + HTML template store + form UI + PDF preview** | CTO direction: full loop, not just markup. |
| Output = flat marked-up text | Output = flat marked-up text + variable list | **Output = reusable HTML template (system-embedded) + form UI + live PDF preview** | Real value is the previewable artifact, not the markup. |
| n/a — no shortcode storage | Read shortcodes from `config/label_dictionary.php` seed | **Full shortcode importer + DB-backed `shortcodes` / `templates` / `template_versions` tables** | 1,392 shortcodes (see inventory) can't live in a config file; importer keeps Laravel app in sync with Nexus source. |
| n/a — no resolver | n/a — no resolver | **Resolver interface + stub implementations** for JIT shortcode resolution | ~260 JIT shortcodes call PHP methods on Nexus models; POC ships stubs, production swaps to real impl or proxy. |
| n/a — no preview | n/a — no preview | **HTML templates rendered to PDF via Browsershot (Chromium)** | Brainstorm §B "change the conversion target" — HTML is human-editable; Browsershot beats mPDF on fidelity. |

---

## 1. Objective

Deliver a proof of concept that proves the full loop:

1. CS uploads a customer `.docx`.
2. Agent pipeline reviews candidate dynamic fields with CS — accept / reject / rename / manual select, guided by the shared shortcode dictionary.
3. System emits a **reusable HTML template** with the original document's structure + formatting preserved, and shortcode tokens (`{ShortcodeCode}` / `{{snake_case}}`) embedded inline at confirmed variable positions.
4. Template is **stored in the system** and reusable: the form UI is generated from the template's required fields (per Nexus type taxonomy).
5. User fills the form; JIT shortcodes resolve via the Resolver interface (stubs in POC); a **live HTML/PDF preview** renders with all shortcodes replaced by their resolved values.
6. PDF is downloadable; formatting and structure match the original document **except at dynamic field positions**.

Success = the full workflow works on 1–2 fixture documents, with the reusable template surviving multiple form-fill sessions and preview cycles.

---

## 2. Problems this plan attacks

From [ai-document-workflow-problems-and-brainstorm.md](./ai-document-workflow-problems-and-brainstorm.md). Each row maps a stated problem to the design choice that addresses it.

| Problem | Design choice |
|---------|---------------|
| AI on wrong layer (huge layout JSON) | Per-paragraph extraction + tool-use agent; agent never sees layout JSON. |
| Repeatability (no convergent template) | DB-backed shortcode dictionary imported from Nexus; new entries gated through Reconciler. |
| Shortcode / dataref gap | Importer ingests live Nexus shortcodes; dictionary is the same data, not a parallel one. |
| Validation gap | Frozen fixture baselines + automated text + variable-set + render diff. |
| Edit surface (huge JSON) | **Templates stored as HTML, not nested JSON** — human-editable in any text editor or future WYSIWYG. |
| Layout drift (docx → JSON → PDF) | **Browsershot renders HTML directly; no intermediate JSON parser to drift against.** Word-style → CSS-class mapping is a small, single source of truth. |
| Human vs machine format | CS interacts with highlighted spans + form widgets; never edits HTML or JSON directly in POC. |

**Parked (out of POC scope):** WYSIWYG template editor, conversion fidelity for complex tables/headers/footers/tracked-changes, real Nexus model implementations behind the Resolver interface. These are addressed after the POC proves the loop end-to-end.

---

## 3. Scope (POC boundaries)

| In scope | Out of scope |
|----------|--------------|
| `.docx` upload + PHPWord extraction | `.doc`, PDF, Google Docs |
| Per-paragraph agent extraction | Cross-document corpus learning |
| **Shortcode importer** from Nexus source files | Real-time sync with Nexus (importer is one-shot/manual) |
| **DB-backed `shortcodes` + `templates` + `template_versions` tables** | Cross-tenant template sharing |
| Accept / reject / rename / manual select | Collaborative editing |
| **HTML template emission** with shortcodes inlined | WYSIWYG template editor |
| **Reusable template store** (template id, versioning) | Template marketplace / publishing |
| **Form UI auto-generated from template field list** | Custom form layout designer |
| **Resolver interface + stub implementations** | Real Nexus model implementations |
| **Live preview** (HTML) + PDF export via Browsershot | Print-quality typesetting (justification, hyphenation tuning) |
| Text + variable-set + render diff against baseline | Pixel-perfect docx ↔ PDF fidelity |
| Nexus shortcode types: `input`, `select`, `date`, `money`, `text`, `jit` | `select_multilabel`, `hidden`, `pdf`, `filemanager`, `editor`, `select_witness`, `reference`, `settings` |

**Fixtures:** 1–2 representative `.docx` files committed under `tests/fixtures/` with sibling `.expected.json` (variable list) and `.expected.html` (template) baselines.

**Why those shortcode types are out of scope:** `select_multilabel` emits conditional paragraphs, not values (see [shortcodes inventory §4.2](./nexus-shortcodes-inventory.md)). `hidden` never appears as user-visible text. `pdf`/`filemanager` are attachments. `editor` is rich-text. `select_witness` is signatory-flow specific. `reference` and `settings` are template-internal.

---

## 4. Design Principles

1. **Human-in-the-loop** — agents propose, deterministic PHP commits, CS confirms.
2. **Small agent context** — each agent invocation sees the minimum it needs (paragraph chunk + doc summary), never the whole document.
3. **Tool-first** — agents emit tool calls against a typed surface; no free-form JSON for control flow.
4. **Server-built outputs** — final HTML template, resolved HTML, and PDF are always assembled in PHP; agents never produce the deliverable directly.
5. **HTML as the intermediate, not JSON** — templates are human-editable text, CSS lives in shared stylesheets, and the same HTML drives preview + PDF (brainstorm §B).
6. **Multi-model routing** — Haiku for bulk classification, Sonnet for ambiguous spans; escalation only when first-pass confidence is below threshold.
7. **Dictionary as source of truth** — imported from Nexus, not invented; new labels are explicit additions, not silent inventions.
8. **Resolver behind an interface** — JIT lookups are stubbed for POC; same interface accepts a real or proxy implementation later without touching call sites.

---

## 5. Target Architecture — Full Pipeline

```
[CS]
  │ uploads .docx
  ▼
┌─────────────────────────────────────────────────────────────┐
│ Stage 1 (PHP):    Extract                                    │
│   PHPWord → paragraphs[{ id, index, text, word_style }]      │
│   + structural HTML scaffold (headings, paragraphs, tables)  │
├─────────────────────────────────────────────────────────────┤
│ Stage 2 (Agent):  Extractor (Haiku, per-chunk)               │
│   Tools: lookup_shortcode, propose_new_shortcode, get_para   │
│   Out:   suggestion_candidates[{ para_id, span, key, type }] │
├─────────────────────────────────────────────────────────────┤
│ Stage 3 (PHP):    Validate spans + dedupe                    │
├─────────────────────────────────────────────────────────────┤
│ Stage 4 (PHP / opt. Agent): Reconciler                       │
├─────────────────────────────────────────────────────────────┤
│ Stage 5 (UI):     Accept / reject / rename / manual select   │
├─────────────────────────────────────────────────────────────┤
│ Stage 6 (PHP):    Emit reusable HTML template                │
│   - replace confirmed spans with shortcode tokens inline     │
│   - persist Template + TemplateVersion + fields[]            │
│   - emit baseline diff vs fixture .expected.html             │
├─────────────────────────────────────────────────────────────┤
│ Stage 7 (UI):     Form auto-generated from template fields   │
│   - one widget per Nexus type (input / select / date / …)    │
│   - JIT fields read-only, sourced via Resolver               │
├─────────────────────────────────────────────────────────────┤
│ Stage 8 (PHP):    Render                                     │
│   - HTML template + form values + Resolver-resolved JIT      │
│   - → final HTML (live preview)                              │
├─────────────────────────────────────────────────────────────┤
│ Stage 9 (Browsershot/Chromium): PDF                          │
│   - final HTML → PDF (downloadable)                          │
├─────────────────────────────────────────────────────────────┤
│ Stage 10 (PHP):   Validator                                  │
│   - diff vs frozen .expected baselines                       │
│   - text + variable-set + (lightweight) render diff          │
└─────────────────────────────────────────────────────────────┘
```

**Where AI helps vs deterministic logic**

| Concern | Agent | Deterministic (PHP) |
|---------|-------|---------------------|
| Identify candidate spans | ✓ Extractor | |
| Propose shortcode from dictionary | ✓ via tool | |
| Tool schemas, label casing | | **Enforce in PHP + tool schema** |
| Span existence + offset correctness | | **Enforce in PHP** |
| HTML template emission | | **Always PHP** |
| Form rendering, JIT resolution | | **PHP via Resolver interface** |
| PDF rendering | | **Browsershot** |
| Diff vs baseline | | **PHP** |

### Per-agent contracts

**Extractor (Haiku 4.5)**
- *Input:* `{ chunk: paragraph[], doc_outline: { headings, doc_type_hint }, dictionary_summary: shortcode[] }`
- *Tools:* `lookup_shortcode(concept)`, `propose_new_shortcode(snake_case, rationale, type)`, `get_paragraph(id)`
- *Output:* tool calls only; PHP collects results into candidate list
- *Type constraint:* `input` | `select` | `date` | `money` | `text` | `jit`. Tool schema enforces enum.

**Reconciler (PHP first; Sonnet escalation for ambiguous merges)**
- *Input:* candidate list + dictionary
- *Output:* merge proposals `{ new_key → existing_key, confidence }`

**Validator (PHP)**
- *Input:* emitted HTML template + filled-form HTML + baselines
- *Output:* `{ text_diff, variable_set_diff, html_structure_diff, pass: bool }`

---

## 6. Technical Stack

| Layer | Choice | Notes |
|-------|--------|-------|
| Backend | Laravel 13 API + Blade/Livewire | matches fresh skeleton |
| Document parsing | `phpoffice/phpword` | extract text + Word style names per paragraph; basic HTML scaffold |
| AI | **Prism PHP** (`echolabsdev/prism`) | Laravel-native multi-provider LLM client with first-class Anthropic + tool-use support; PHP tool classes auto-generate JSON schemas. Replaces "raw HTTP + manual schema" of earlier versions. |
| Storage | **SQLite** (`database/database.sqlite`) via Eloquent for `shortcodes`, `templates`, `template_versions`, `template_fields`; `storage/app/uploads` for raw .docx | Sufficient for POC scale and single-dev iteration; production upgrade path to MySQL/Postgres is one config change. |
| Frontend | **Blade + Alpine.js** | Server-rendered Blade for layout/forms; Alpine.js for span interactions (accept/reject popovers, drag-select, live preview pane refresh). No Vite-React toolchain. |
| PDF rendering | **Browsershot** (`spatie/browsershot`) + Chromium | best HTML→PDF fidelity; Chromium available via Puppeteer install; document install in README |
| Template format | **HTML** (stored in `templates.html_content`) | human-editable; shortcodes inlined as `{ShortcodeCode}` tokens |
| Stylesheet | `resources/css/template.css` — small palette of paragraph/heading/table roles | brainstorm §C; agent never invents class names |
| Dictionary source | **DB-backed via importer** (`php artisan shortcodes:import`) | replaces v2.1's `config/label_dictionary.php`; see §13 |
| Resolver | `App\Services\Resolver\*` — one class per source (`ProjectResolver`, `SubcontractorResolver`, …) | stub impls for POC; see §14 |

---

## 7. Implementation Phases

### Phase A — Baselines + ingestion (≈2 days)
1. Fixture `.docx` + `.expected.json` (variables) + `.expected.html` (template) under `tests/fixtures/`.
2. `DocumentExtractor` (PHPWord): paragraphs + Word style names + structural HTML scaffold.
3. `POST /api/documents` upload endpoint.
4. PHPUnit: extract → snapshot text + structure.

### Phase B — Shortcode importer + DB schema (≈2 days)
1. SQLite migrations: `shortcodes`, `templates`, `template_versions`, `template_fields`.
2. Eloquent models with relationships.
3. `php artisan shortcodes:import` — reads local copies at `planning/nexus-data/shortcodes-1.0.json` + `planning/nexus-data/short-code-mapping.json` → SQLite. Idempotent. See §13.
4. Tests: import → assert counts (≥1,392 shortcodes, ≥82 templates) + spot-check rows.

### Phase C — Extractor agent + tool surface (≈3 days)
1. Install Prism PHP; configure Anthropic provider in `config/prism.php` with `ANTHROPIC_API_KEY` from `.env`.
2. `App\Services\AI\ExtractorAgent` — per-chunk orchestration using Prism's tool-use API.
3. Tool classes under `App\Services\AI\Tools\`: `LookupShortcodeTool`, `ProposeNewShortcodeTool`, `GetParagraphTool` (read from SQLite). Tool schemas auto-derived by Prism from PHP types.
4. `POST /api/documents/{id}/extract` returns candidate list.
5. Stub mode for tests (Prism's `fake()` helper).

### Phase D — Validate + Reconciler + Review UI (≈4 days)
1. `SpanValidator` + `ShortcodeReconciler` (PHP, Levenshtein + synonyms).
2. Blade view + Alpine.js: highlighted spans with click-to-accept/reject/rename popover; drag-to-select for manual fields; dictionary-status badge per span (`known` / `new` / `merge?`).
3. Session state via Laravel session driver.

### Phase E — Reusable HTML template emission (≈3 days)
1. `TemplateEmitter` (PHP): replace confirmed spans with `{ShortcodeCode}` tokens in the HTML scaffold; preserve structure + style classes.
2. Persist `Template` + `TemplateVersion` + `template_fields` rows.
3. `GET /api/templates/{id}` returns stored template + field list.
4. `BaselineValidator`: text + variable-set + HTML-structure diff against `.expected.html`.

### Phase F — Resolver framework (≈2 days)
1. `Resolver` interface + `ResolverRegistry`.
2. Stub implementations: `ProjectResolver`, `SubcontractorResolver`, `AccountResolver`, `TenderResolver`, `UtilResolver`. Each returns fixture data from `tests/fixtures/resolver_data.json`.
3. `ShortcodeResolverService` — given a shortcode + context, dispatches to the right resolver. See §14.

### Phase G — Form UI + render (≈3 days)
1. Blade form auto-generated from `template_fields`: one partial per Nexus type, Alpine.js for state.
2. JIT fields rendered read-only with resolved values + a "refresh" affordance.
3. `TemplateRenderer` (PHP): HTML template + form values + resolver outputs → final HTML.
4. Live HTML preview pane (iframe) refreshes on form change via Alpine `x-on:change` → fetch render endpoint.

### Phase H — PDF preview (≈2 days)
1. `PdfRenderer` (Browsershot wrapper) — final HTML → PDF.
2. `GET /templates/{id}/pdf?values=…` returns PDF.
3. README: Chromium install steps.
4. Lightweight render diff (text extracted from PDF vs expected) in Validator.

### Phase I — Demo, harden, document (≈2 days)
1. End-to-end on both fixtures.
2. Update brainstorm doc's open-decisions list.
3. Demo script for CTO review.

**Total: ~23 working days** (~4.5 weeks). Each phase ships independently and is demoable.

---

## 8. Data Shapes

**Shortcode (DB row, mirrors Nexus structure)**

```php
// shortcodes table
[
  'key' => 'order_value',
  'code' => '{OrderPrice}',
  'label' => 'What is the Order Value?',
  'type' => 'money',
  'dataref' => 'transaction.order_price',
  'options' => null,                   // JSON
  'args' => null,                      // JSON
  'value' => null,
  'synonyms' => ['order value', 'contract sum', 'order price'],  // JSON
  'source_version' => '1.0',
]
```

**Template (DB row)**

```php
[
  'id' => 'tpl_01HX…',
  'name' => 'Subcontract Order – Boom Construction',
  'origin_docx' => 'uploads/abc.docx',
  'html_content' => '<section class="t-doc">…<p>Project: {OrderReference} …</p>…</section>',
  'created_by' => '…',
]
```

**TemplateVersion + template_fields**

Each version pins which shortcode keys are bound to this template, in display order. Mirrors `short_code_mapping.json` semantics; see [shortcodes inventory §2](./nexus-shortcodes-inventory.md).

**Resolver interface**

```php
interface Resolver {
    public function source(): string;                                // e.g. 'project'
    public function resolve(string $method, array $args, ResolveContext $ctx): mixed;
}

final class ResolveContext {
    public function __construct(
        public readonly string $documentId,
        public readonly array $modelIds,    // [project_id, subcontractor_id, …]
        public readonly array $meta,        // document.meta overrides
    ) {}
}
```

**Final POC artifacts**

- `templates.{id}.html_content` — the reusable HTML template with shortcodes inlined.
- `template_fields[]` — ordered list of `{ key, type, label }` that drives the form UI.
- `GET /templates/{id}/preview` — final HTML (with values + resolved JIT).
- `GET /templates/{id}/pdf` — final PDF.

---

## 9. Relationship to Nexus

**Nexus is a source-data reference, not a runtime dependency.** This POC does not call `document_service`, `document-creator`, or any Nexus service at any point — extraction, storage, resolution, rendering, and preview all happen inside this Laravel app. The intent is that the new system eventually **owns** this data outright; Nexus data is migrated in later, not federated to.

Concrete implications:

1. **Shortcode source = local copy.** The importer reads from `planning/nexus-data/shortcodes-1.0.json` + `planning/nexus-data/short-code-mapping.json` (committed snapshots), not from Nexus filesystem or APIs. Re-snapshot on demand if Nexus evolves.
2. **Resolver implementations are native PHP only.** POC ships stubs returning fixture data; production replaces stubs with real Laravel-side implementations backed by data transferred from Nexus into our own SQLite/MySQL. **No HTTP-proxy-to-Nexus path is planned.**
3. **Template hand-off is one-way (into our system).** Existing Nexus Doc Creator JSON templates can be converted to our HTML format as a separate migration project; the reverse is not in scope.

Risk: if the Nexus source files evolve (`1.1.json`, new types, schema changes), the local snapshot must be refreshed and the importer re-run. The type taxonomy enum in agent tool schemas must be reviewed at the same time.

---

## 10. Risks & Mitigation

| Risk | Mitigation |
|------|------------|
| Per-chunk extraction misses cross-paragraph entities | Doc outline summary in chunk context; Reconciler dedupes; manual select. |
| Hallucinated spans | PHP validator rejects spans whose offsets don't match source paragraph. |
| Overlapping spans | Higher-confidence + longer wins; reject ties for user resolution. |
| docx → HTML structural loss (tables, lists, headers/footers) | Start with PHPWord HTML writer; escalate to Pandoc/Mammoth bridge if fidelity insufficient. Both fixtures should be chosen to stress this. |
| Browsershot/Chromium not available in CI | Provide Docker dev image; CI runs a stub renderer that returns the HTML, with full Browsershot path exercised in manual phase. |
| Resolver stub returns unrealistic data → preview looks fake | Fixture data file (`resolver_data.json`) committed with plausible values per source; reviewed alongside fixtures. |
| Shortcode importer drift from Nexus | Importer is idempotent and version-tagged; re-runs detect deltas; tests assert counts per source version. |
| Cost runaway from per-chunk calls | Haiku default; Sonnet escalation only on low confidence; cap calls per document. |
| Reusable template needs schema migration mid-POC | Migrations versioned; `templates.schema_version` column; POC writes a single version. |

---

## 11. Success Criteria

- CS completes upload → review → confirm → **stored template → form fill → live preview → PDF download** end-to-end on both fixtures without dev intervention.
- ≥ 80% of confirmed shortcodes resolve against the imported dictionary (not `new`).
- `BaselineValidator` passes text + variable-set + HTML-structure diff on both fixtures.
- Final PDF formatting is "same structure as original except at dynamic fields" — manually verified against the source `.docx` on both fixtures.
- Reusable template handles ≥ 3 distinct form-fill sessions without regenerating.
- Total Claude API spend per fixture markup pass under target (set after Phase C telemetry).

---

## 12. AI-Agent-Friendly Repository Conventions

| Artifact | Purpose |
|----------|---------|
| `planning/implementation-plan.md` | **This file** — roadmap, agent architecture, phases. |
| `planning/nexus-document-creator-context.md` | Platform reality the POC integrates with. |
| `planning/nexus-shortcodes-inventory.md` | Shortcode registry inventory + analysis. |
| `planning/ai-document-workflow-problems-and-brainstorm.md` | Problems + parked design tensions. |
| `app/Models/{Shortcode,Template,TemplateVersion,TemplateField}.php` | DB-backed shortcode + template entities. |
| `app/Services/AI/` | Agent orchestration; one class per stage. |
| `app/Services/AI/Tools/` | One class per agent tool; defines schema + handler. |
| `app/Services/Resolver/` | Resolver interface + per-source implementations (stubs for POC). |
| `app/Services/Template/` | TemplateEmitter, TemplateRenderer, PdfRenderer. |
| `app/Console/Commands/ImportShortcodes.php` | Shortcode importer command. |
| `tests/fixtures/` | Sample `.docx` + `.expected.json` + `.expected.html` baselines + `resolver_data.json`. |
| `planning/nexus-data/` | Committed snapshots of Nexus source files (`shortcodes-1.0.json`, `short-code-mapping.json`). Read by the importer; refreshed manually. |
| `resources/views/` + `resources/js/` | Blade templates and Alpine.js components. No build step beyond Vite for asset bundling. |
| `config/prism.php` | Prism PHP config; Anthropic provider with model + API key from `.env`. |

**Hints for coding agents:**
- Tool schemas are the API contract — add a test for any new shape.
- Prompts live in dedicated classes alongside their agent — never inline in controllers.
- Resolver implementations must not call other Resolvers directly; cross-source composition goes through `ShortcodeResolverService`.
- Never commit secrets; `ANTHROPIC_API_KEY` in `.env`, mirrored in `.env.example`.

---

## 13. Shortcode Importer

**Command:** `php artisan shortcodes:import [--version=1.0]`

**Source:** Local committed snapshots:
- `planning/nexus-data/shortcodes-1.0.json` (≈420 KB, 1,392 entries)
- `planning/nexus-data/short-code-mapping.json` (≈154 KB, 82 templates)

These are point-in-time copies of the Nexus source files (see [Nexus context doc §3](./nexus-document-creator-context.md) for origin). The importer **does not** read from Nexus at runtime — refresh the snapshots manually when Nexus changes.

**Behaviour:**
1. Parses both files; cross-validates that every mapping field reference exists in the shortcode registry.
2. Upserts rows into `shortcodes` keyed by `(key, source_version)`.
3. Upserts `templates` (e.g. `cjos_minor_subcontract_order`) and `template_versions` (1.0, 1.1, 1.3).
4. Upserts `template_fields` rows for each (template, version, field), preserving the nested group order from the mapping.
5. Filters out out-of-scope types (§3) with a `--strict` flag; default keeps them stored but flagged `in_scope=false`.
6. Idempotent: re-running with the same source is a no-op; running with a newer source emits a diff report.

**Why DB, not config:** 1,392 entries are too many to maintain as PHP arrays, and templates are write-modified at runtime (e.g. when CS creates a template from a docx). Eloquent gives indexing, search, and per-row versioning.

**Tests:** import the real Nexus fixture → assert counts (≥1,392 shortcodes, ≥82 templates), spot-check `order_value` and `subcontractor_name` rows.

---

## 14. Resolver Architecture

JIT shortcodes carry a `dataref` like `subcontractor.getPhone` or `util.getDateByFormat`. These resolve to PHP methods on Nexus model classes today. In this Laravel app, resolution goes through a clean interface:

```php
interface Resolver {
    public function source(): string;
    public function resolve(string $method, array $args, ResolveContext $ctx): mixed;
}
```

**POC implementations (stubs):**

| Source | Stub returns |
|--------|--------------|
| `project` | Fixture project record (name, address, reference, getOrderNo, …) |
| `subcontractor` | Fixture subcontractor record |
| `account` | Fixture main-contractor account |
| `tender` | Fixture tender record |
| `util` | Real implementations for `getDateByFormat` etc. (pure functions, no model dep) |

All stubs read from `tests/fixtures/resolver_data.json`. Reviewed alongside `.docx` fixtures so preview values look plausible.

**Production swap path (out of POC scope):**
- Replace each stub with a native implementation hitting a local Eloquent model (Project, Subcontractor, Account, …) populated by migrating data from Nexus into this system. Same interface; no call-site changes.
- **HTTP proxy to Nexus is explicitly not planned** — see §9. We will own the data outright.

**ShortcodeResolverService** is the only call site: it parses `subcontractor.getPhone` → `(source='subcontractor', method='getPhone')`, dispatches to the registered Resolver, returns the value. Callers (template renderer, form UI) never see resolver classes directly.

---

## 15. HTML Template & PDF Preview

**Why HTML:** brainstorm §B "change the conversion target." JSON templates are unreadable to humans; HTML is editable in any text editor and trivially diffable. CSS lives in one shared stylesheet, not per-node strings.

**Template format:**

```html
<section class="t-doc">
  <h1 class="t-h1">{PackageName}</h1>
  <p class="t-body">Order Reference: <span class="t-var">{OrderReference}</span></p>
  <p class="t-body">Project: <span class="t-var">{ProjectDescription}</span></p>
  <table class="t-table">
    <tr><th>Order Value</th><td><span class="t-var">{OrderPrice}</span></td></tr>
  </table>
</section>
```

Shortcode tokens are wrapped in `<span class="t-var">` so the preview can highlight unresolved values visually. CSS class palette is a small fixed set (`t-doc`, `t-h1`, `t-body`, `t-table`, `t-var`, …) — agent never invents classes.

**Storage:** `templates.html_content` (TEXT column); `template_fields` rows define which shortcodes are present and in what order. Versioning via `template_versions` so a template can evolve without breaking past form submissions.

**Form UI:** generated from `template_fields`. One Blade partial per Nexus type, wired with Alpine.js:
- `input` → text input
- `select` → dropdown bound to the shortcode's `options[]`
- `date` → date picker (respects `args.format` for display)
- `money` → currency input
- `text` → textarea
- `jit` → read-only, value fetched via Resolver

**Render pipeline:**

```
template HTML  +  form values  +  Resolver outputs (for jit)
    │
    ▼
TemplateRenderer (PHP): substitute every {ShortcodeCode} with its resolved value
    │
    ├── → live preview (HTML rendered in iframe)
    └── → Browsershot (Chromium) → PDF
```

**Preview affordances:**
- Live HTML preview pane updates on every form change.
- "Preview PDF" button triggers Browsershot; result inlined in iframe + downloadable.
- Unresolved shortcodes (resolver returned `null`, or form field empty) are highlighted in the preview, not silently rendered as empty.

**Browsershot note:** requires Node + Chromium; document install in README. CI uses a stub renderer; full PDF render is exercised in the manual phase (Phase I).

---

## 16. Mindset

Speed of learning over completeness. Build the smallest **full loop** — upload → markup → reusable HTML template → form → PDF preview — that proves the agent workflow and the storage/render architecture. Every phase ships a demo-able artifact. If a stage fails its baseline, fix or scope-cut — do not pile on more agents.

---

*Document version: 3.1 — created 2026-05-14, revised 2026-05-15 (v2.0), 2026-05-16 (v2.1, v3.0, v3.1). Supersedes v1 (single-LLM) and v2 (markup-only). Aligned with brainstorm doc, Nexus context, and shortcodes inventory.*
