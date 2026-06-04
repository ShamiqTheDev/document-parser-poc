# Nexus Shortcodes — Inventory & Analysis

Inventory of the live Nexus shortcode registry, surfaced for the POC's label-dictionary seeding and agent-extraction design. Read alongside the Nexus context doc and the implementation plan.

**Created:** 2026-05-15  
**Source files reviewed:**
- `nexus/app.c-link/app/config/doc_creator/shortcodes/1.0.json` — flat shortcode registry (≈420 KB)
- `nexus/app.c-link/app/config/doc_creator/short_code_mapping.json` — template → version → fields mapping (≈154 KB)

**See also:**
- [nexus-document-creator-context.md](./nexus-document-creator-context.md) — high-level platform context this expands.
- [implementation-plan.md](./implementation-plan.md) — POC plan that consumes these findings.
- [ai-document-workflow-problems-and-brainstorm.md](./ai-document-workflow-problems-and-brainstorm.md) — open design tensions.

---

## 1. Headline numbers

| Metric | Value |
|--------|-------|
| Total shortcode entries | **1,392** |
| Templates in mapping | **82** (each with one or more versions) |
| Shortcodes with a `dataref` (JIT autofill from platform models) | **260** (~19%) |
| Shortcodes with no `dataref` (user-input fields) | **1,132** (~81%) |

Roughly 3× the "few hundred" estimate the v2 plan started from. Still well inside MySQL + PHP cosine territory for similarity matching — no vector DB needed — but the POC dictionary seed must be **selective, not exhaustive**.

---

## 2. File structures

### `shortcodes/1.0.json`

Flat object keyed by **snake_case ID**. Example entry:

```json
"subcontractor_name": {
  "code": "{SubContractorName}",
  "dataref": "subcontractor.name",
  "type": "jit"
}
```

Fields seen across entries:

| Field | Notes |
|-------|-------|
| `code` | CamelCase wrapper token used in template content (`{...}`). **Not unique** — see §4.1. |
| `dataref` | `model.method_or_property` for JIT; empty string for input/select types. |
| `type` | One of 16 distinct values — see §3. |
| `label` | Human-readable prompt shown to CS when filling input/select fields (e.g. "What is the Order Value?"). **Strongest signal for matching against Word doc text** — see §5. |
| `options` | Array of allowed values for `select` types; objects with `selectLabel` / `showLabel` for `select_multilabel`. |
| `args` | Optional formatting arguments on some JIT types (date format, address separator, models to load). |
| `value` | Default value for `settings` type, or constant string for JIT primitives like `{br}` → `<br/>`. |

### `short_code_mapping.json`

Array of template-binding entries:

```json
{
  "templates": ["cjos_minor_subcontract_order"],
  "versions": {
    "1.3": {
      "fields": [
        ["signature_main_contractor", "signature_subcontractor"],
        ["cj_what_is_order", "subcontract_works"],
        ["order_value", "discount_applied", "works_start", "completion_date", "required_notice_period", "retention"]
      ]
    },
    "1.1": { ... },
    "1.0": { ... }
  }
}
```

The inner `fields` arrays are **nested** — likely form sections / page groupings rendered by the Doc Creator authoring UI. Each leaf ID matches a key in `shortcodes/1.0.json`.

---

## 3. Type taxonomy

The shortcode registry uses 16 distinct `type` values:

| Type | Count | Description |
|------|-------|-------------|
| `input` | 442 | Free-text field, user fills in. |
| `select` | 377 | Dropdown with fixed `options[]`. |
| `jit` | 124 | Autofill from a platform model (`subcontractor.name`, `project.getAddress`, …). |
| `hidden` | 107 | Internal/computed; not rendered as user-visible text. |
| `date` | 79 | Date picker. |
| `select_multilabel` | 75 | Choosing an option emits a different (often longer) text snippet — conditional content, not a value. |
| `text` | 59 | Multi-line text input. |
| `select_edit` | 43 | Select with editable fallback. |
| `pdf` | 41 | PDF attachment placeholder. |
| `editor` | 10 | Rich-text editor block. |
| `money` | 7 | Currency input. |
| `settings` | 6 | Document-level constant (e.g. clause numbers). |
| `select_witness` | 4 | Signatory-witness selector. |
| `reference` | 2 | Cross-reference to another shortcode. |
| `select_input` | 1 | Hybrid select + input. |
| `filemanager` | 2 | File-manager attachment. |

**Implication for the POC:** the Extractor agent must classify spans into this taxonomy (not into ad-hoc labels like `entity`), because the type determines downstream UI affordances when CS confirms a variable — date picker vs option list vs money input vs free text.

---

## 4. Gotchas

### 4.1. `code` is not a unique identifier

Two distinct shortcode IDs can share the same template token:

```json
"order_ref": {
  "code": "{OrderReference}",
  "dataref": "project.getOrderNo",
  "type": "jit"
}
"cj_what_is_order": {
  "code": "{OrderReference}",
  "type": "input"
}
```

Same `{OrderReference}` wrapper, two different fill strategies — disambiguated by which template the document belongs to (via `short_code_mapping.json`).

**Consequence:** key the POC dictionary by the **snake_case ID**, never by the CamelCase code. Without template context, the CamelCase code is genuinely ambiguous.

### 4.2. `select_multilabel` is hard to reverse-extract

A `select_multilabel` option emits an entire pre-canned paragraph, not a value. Example:

```json
"package_execution_plan": {
  "options": [
    { "selectLabel": "Yes …", "showLabel": "Please refer to the Package Execution Plan which defines the scope and methodology relating to this package." },
    { "selectLabel": "No …",  "showLabel": "Not Applicable." }
  ]
}
```

If a Word doc contains "Please refer to the Package Execution Plan…", the *correct* extraction is "this is option 1 of `package_execution_plan`," not "this is a variable named X." Different problem class entirely.

**POC stance:** explicitly out of scope; document as a known limitation.

### 4.3. `hidden` types don't appear in user-visible text

107 entries are template-internal — computed values or scaffolding. Filter these out of the dictionary seed; they shouldn't be candidates for extraction from Word docs.

### 4.4. Templates are versioned

Each template (`boom_construction_bespoke_order`, etc.) has multiple versions (`1.0`, `1.1`, `1.3`, …) with different field sets. The POC must **pin a specific (template, version)** pair when seeding; don't try to be version-agnostic.

### 4.5. JIT shortcodes may carry args

```json
"date": {
  "code": "{Date}",
  "dataref": "util.getDateByFormat",
  "args": { "format": "l d F Y" },
  "type": "jit"
}
```

A single dataref method can serve multiple shortcodes with different `args`. The POC's `platform_mapping` output should consider this — emitting just the dataref without the args drops information needed to actually render the value.

---

## 5. The `label` field is the strongest matching signal

On `input`, `select`, `select_multilabel`, `select_edit`, `money`, `date`, `text` types, the registry carries a human-readable prompt:

```json
"order_value": {
  "label": "What is the Order Value?",
  "code": "{OrderPrice}",
  "type": "money",
  "dataref": "transaction.order_price"
}
```

This natural-language phrasing is what the Doc Creator UI shows CS today when they manually fill the form. **It is also exactly what an LLM needs to match against Word doc text** ("the order value shall be …", "Order Price: £…").

**Plan implication:** the POC dictionary entry must include the `label` field, and the Extractor agent's `lookup_label` tool should match against this — not just against the snake_case key or hand-curated synonyms.

---

## 6. Implications for the implementation plan

Concrete edits to [implementation-plan.md](./implementation-plan.md):

1. **§3 Scope** — add explicit non-goals: `select_multilabel`, `hidden`, `pdf`, `filemanager`, `editor`, `signatory` / `select_witness` types are out of scope for v1.
2. **§5 Extractor agent** — the `type` field on candidates is constrained to the Nexus taxonomy (`input`, `select`, `date`, `money`, `jit`, `text`, …), not ad-hoc values like `entity`.
3. **§6 Technical Stack — dictionary seed strategy** — do **not** seed all 1,392 entries. Pick one fixture template (e.g. `cjos_minor_subcontract_order v1.3`, ~20–30 fields) plus the ~10 most-recurring JIT shortcodes (project / subcontractor / account / tender basics). Total seed: ~30–40 entries for v1.
4. **§8 Data Shapes — dictionary entry shape** — must include `code`, `label`, `synonyms`, `type` (Nexus taxonomy), `dataref`, `options`, `args`, `template`, `version`, `source`. The plan's earlier sketch was too thin.

Proposed enriched dictionary entry:

```php
'order_value' => [
    'code'      => '{OrderPrice}',
    'label'     => 'What is the Order Value?',
    'synonyms'  => ['order value', 'contract sum', 'order price'],
    'type'      => 'money',
    'dataref'   => 'transaction.order_price',
    'options'   => null,
    'args'      => null,
    'template'  => 'cjos_minor_subcontract_order',
    'version'   => '1.3',
    'source'    => 'nexus shortcodes/1.0.json',
],
```

---

## 7. Open questions

- **Form-section grouping.** The mapping file's nested `fields` arrays look like authoring-UI page groupings. The POC produces flat output; a follow-on step would need to bucket extracted fields back into these groupings before handing off to Doc Creator. **Worth confirming with the team** that flat POC output is acceptable for hand-off.
- **Cross-template label reuse.** Many shortcodes (`order_value`, `subcontract_works`, etc.) appear in multiple templates. When CS extracts from a doc whose template family is unknown, do we bind labels to a specific template, or treat the dictionary as global-with-template-hints? Lean: global dictionary, template hint surfaces in UI only.
- **`reference` type (2 entries).** Resolves to another shortcode by reference. Edge case; inspect both entries before deciding scope.
- **Version selection.** For the chosen fixture template, which version do we seed against? Default: latest version available in the mapping.

---

*Analysis performed 2026-05-15 against `nexus/app.c-link/app/config/doc_creator/` snapshot.*
