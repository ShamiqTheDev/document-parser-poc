# Nexus Document Creator — context for R&D / POC

Concise reference: how **Nexus** fits together, what **`document_service`** does, and how **`document-creator`** turns JSON into PDFs. Use this as living context for the AI-assisted markup POC; edit in place as the platform evolves.

**Sources:** `nexus/README.md`, `document_service/app/routes.php`, `document_service` domain/actions, `document-creator/README.md`, `document-creator/cli.php`, `document-creator/src/App/DocCreator/*.php`, sample JSON under `document-creator/orders/`.

**Created:** 2026-05-14  
**See also:**
- [implementation-plan.md](./implementation-plan.md) — phased build plan for the POC that consumes this context.
- [ai-document-workflow-problems-and-brainstorm.md](./ai-document-workflow-problems-and-brainstorm.md) — open problems and direction options this context informs.
- [nexus-shortcodes-inventory.md](./nexus-shortcodes-inventory.md) — concrete inventory + analysis of the live shortcode registry (expands §3 of this doc).

---

## 1. Nexus monorepo (before the two folders)

- **Nexus** = C-Link monorepo: PHP microservices (`account_service`, `project_service`, **`document_service`**), **`framework`** gateway, **`app.c-link`** legacy app, **`react-service`**, **`document-creator`**, Docker, Playwright, Postman, etc.
- **Data flow (high level):** React / framework → services → MySQL, S3, assets. **Document Creator JSON** is consumed when building PDFs; **`document_service`** owns document records, metadata, ownership, categories, signatories, tenders, etc. (per root README).
- **POC relevance:** Your analyser POC does not need to run the full stack; it needs to **align output concepts** (placeholders, labels, human review) with how real templates express dynamism (`{}` shortcodes, `dataref`, JIT vs compile-time).

---

## 2. `document_service` — what it is

| Aspect | Detail |
|--------|--------|
| **Role** | API for **document entities**: CRUD, types/subtypes, categories, children, owners, signatories/signers, tender links, document requests, instructions, provider folder mappings, certificate defaults. |
| **Stack** | PHP 8, Slim 4, Eloquent-style models, Phinx migrations (see `document_service/README.md`). |
| **Entry** | `public/index.php`; routes in `app/routes.php`. |

### Main route groups (v1)

- **`/v1/document`** — list/get/update/delete documents; types; folder/provider; search; children; categories; clone; tender attach/delete; constants; document requests; preq certificates; signatory/signer endpoints nested under document id where applicable.
- **`/v1/template`** — list templates, by user, types (`TemplateAction` + `TemplateRepository`).
- **`/v1/category`** — category CRUD, document ↔ category mapping, search, clone mapping.
- **`/v1/signatory`**, **`/v1/instruction`** — supporting flows.

### v2

- **`POST /v2/document`** — create document; extends v1 with same pattern but ensures `category` + `document_owner_mapping` when `owner_id` present (`DocumentAction` v2).

### Document create (JSON body, not file parser)

- **`POST /v1/document`** / **`POST /v2/document`**: expects JSON (`getData()`), **`owner_id` required**; optional **`category`**; **`meta`** array is **JSON-encoded** before persist.
- Returns `{ "id": <new id> }` on success.
- **Model (`Document`)** fields include `name`, `type`, `subtype`, `parent_id`, `status`, **`s3_key` / `s3_bucket`**, `meta`, etc. — i.e. **metadata + storage pointers**, not the full Doc Creator authoring story inside this one table summary.

### Upload helper (exists; not the whole “ingest .docx → JSON” pipeline)

- `getUploadedDocument()` reads PSR-7 upload key **`document`** (`DOCUMENT_UPLOAD_KEY`). Used where multipart uploads are wired; **does not by itself define the AI markup workflow.**

**Takeaway for POC:** `document_service` is the **platform’s document record + permissions + signing + taxonomy**. **Template JSON authoring** and **PDF composition** live primarily in **`document-creator`** (and consuming code in **app.c-link** / services), not in a single “upload Word → magic JSON” endpoint in `document_service`.

---

## 3. `document-creator` — what it is

| Aspect | Detail |
|--------|--------|
| **Role** | **Library + large corpus of JSON configs** that describe PDF layout/content for orders, tenders, numbered documents, etc. |
| **Local PDF build** | `php cli.php <path/to.json>` — requires valid JSON; outputs **`<filename>.pdf`** next to invocation (see `cli.php`). |
| **Access in app** | README: map user → document via **`document_owner_mapping`** (DB in main platform, not in this folder). |
| **Composer** | README notes vendor may need internal help until dockerized. |

### CLI pipeline (`cli.php`)

1. Read file → `json_decode` → must be **array**.
2. **`new CL\Pdf\Parser($json)->parse()`** → mPDF instance; **`output(..., 'F')`** writes PDF.

**Note:** `cli.php` **does not** run **`DocCreator`** — it only exercises the **PDF/HTML parser** on JSON that is **already fully resolved** (or static). In production, **`DocCreator`** runs against a hydrated **`App\Models\Document`** (content + meta + type; model lives in the consuming app layer, not necessarily as a standalone file in this package) to **resolve shortcodes** before a similar parse/render path.

So the **runtime contract for “a document” at PDF time** is: **JSON array** matching the parser’s expected shape (root document node with `header` / `footer` / `children` / `page` tree, etc.—see sample configs).

### JSON shape (conceptual)

- **Tree of nodes:** `name` (e.g. `document`, `page`, `view`, `text`, `table`, `row`, `column`), `props` (often `className` for CSS), **`children`** (nested structure or string leaves).
- **Inline markers in strings** (examples from real configs):
  - **`{b:TEXT}`**-style inline formatting tokens.
  - **Shortcodes in brackets** e.g. `"Order Number [{OrderReference}]"` — i.e. **`[...]`** as well as **`{...}`** patterns appear in content strings.
- **Styling:** HTML-like PDF pipeline loads CSS from `CL/Pdf/styles/*.css` (see `Parser::getParser()`).

### `DocCreator` (orchestration, not the CLI entry)

- Wraps a **`Document`** model with **`getContent()`** → JSON string (template definition).
- **`generate()`** pipeline (order matters):
  1. Optional **header/footer** parsing.
  2. If **`parseShortcodes`**: **`setShortcodes()`** then **`parseContent()`** (replaces shortcodes inside JSON recursively).
  3. **`parseHtml`**, **`parseFiles`**, **`parseScheduleOfAttendances`**, **`parseHiddenFields`** as options dictate.
- **`setShortcodes()`** merges, in order: **JIT** (`JitShortcode`), **Settings** (`SettingsShortcode`), optional **SOW** (`SowShortcode`), then **document-type** shortcodes via **`getDocument()->parseShortcodes()`** (tender vs order vs instruction document handlers).

### Shortcodes & “data refs”

- **`DocumentShortcode`**: builds a **mapping** from config; keys use **`{}`** wrapper (`SHORTCODE_WRAPPER`).
- **`dataref`**: string **`"source.key"`** → resolves **`$models[$source]`**, then **`$key` as method or `getData($key)`**; supports **`args.models`**, **`meta['values']`** overrides, custom types (`select`, `money`, etc.).
- **`JitShortcode`**: pulls JIT definitions from **`Shortcodes::getCodes($version)`** filtered by **`type == 'jit'`** and document subtype (`tender_template` vs `order_template`).
- **Compile-time vs JIT (conceptual):** **JIT shortcodes** depend on runtime models (project, tender, account, transaction, signatory, etc.). **Document/meta values** can override defaults. This matches the business distinction: **some values at “compile” / preview time, some at generation / instruction time.**

### Output of `generate()`

- Returns **`json_decode($this->parseContent(), true)`** — i.e. **JSON content with shortcodes resolved** ready for the HTML/PDF parser (not necessarily the same as the raw repo JSON on disk).

---

## 4. How this maps to your R&D POC

| Platform reality | POC implication |
|--------------------|-----------------|
| Production templates are **deep nested JSON + CSS + shortcode registry**, not flat `{{name}}` strings only. | POC can start with **simple placeholder text + variable list**; integration path is **mapping suggested fields → real shortcode keys / datarefs** with CS/dev review. |
| **`document_service`** stores **document rows**, S3 refs, **meta**, ownership. | POC might **not** call production APIs initially; when integrating, **meta** / content storage strategy must match platform conventions. |
| **Human-in-the-loop** is already implicit (manual JSON authoring today). | Your POC **formalises** suggestion → accept/reject → deterministic export, which **reduces** manual inconsistency **before** anyone hand-edits full `document-creator` JSON. |

---

## 5. Quick file pointers (Nexus)

| Path | Why open it |
|------|-------------|
| `nexus/README.md` | Monorepo map, “Document Creator JSON → document_service” sentence. |
| `nexus/document_service/app/routes.php` | All HTTP surfaces listed above. |
| `nexus/document_service/src/Application/Actions/Document/v1/DocumentAction.php` | Create/update/list behaviour, upload helper. |
| `nexus/document-creator/cli.php` | Minimal JSON → PDF path. |
| `nexus/document-creator/src/App/DocCreator/DocCreator.php` | Full **`generate()`** pipeline. |
| `nexus/document-creator/src/App/DocCreator/Shortcode/DocumentShortcode.php` | **`dataref`** resolution pattern. |
| `nexus/document-creator/src/App/DocCreator/Shortcode/JitShortcode.php` | JIT vs subtype filtering. |
| `nexus/document-creator/orders/**/*.json` | Real template size/shape examples. |

---

*Last reviewed: 2026-05-14 against local Nexus tree; amend when APIs or Doc Creator contracts change.*
