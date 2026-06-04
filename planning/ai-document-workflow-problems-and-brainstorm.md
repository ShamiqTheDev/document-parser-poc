# AI document workflow: problems (concise) + brainstorm

*Living doc — trim or extend as decisions land.*

**Created:** 2026-05-14  
**See also:**
- [nexus-document-creator-context.md](./nexus-document-creator-context.md) — platform reality these problems exist within.
- [nexus-shortcodes-inventory.md](./nexus-shortcodes-inventory.md) — inventory of the live shortcode registry; grounds the "shortcode/dataref gap" problem.
- [implementation-plan.md](./implementation-plan.md) — current phased plan; this doc tracks structural issues that plan defers.

---

## Current problems (one line each)

- **Layout drift:** After `.docx`/PDF → JSON → PDF, **CSS/class tweaks** are needed so output matches the source document.
- **Edit surface:** Fixes require **hunting through very large JSON** files to adjust `className` and structure, which is slow and error-prone.
- **Conversion fidelity:** Automated mapping from Word layout to the **tree + CSS model** loses nuance (tables, spacing, fonts, breaks).
- **Human vs machine format:** JSON is **hard for CS** to edit; devs become a bottleneck for “small” visual fixes.
- **AI on wrong layer:** Models are asked to reason about **huge layout JSON** instead of **semantic fields** (names, dates, parties), which is noisy and expensive.
- **Repeatability:** Same document type **does not converge** to a stable template without manual normalization each time.
- **Shortcode / dataref gap:** Suggested `{{placeholders}}` do not **automatically align** with production shortcode registry, `dataref`, and JIT vs compile-time rules without extra mapping work.
- **Validation gap:** Hard to **assert** “PDF matches approved wording/layout” beyond eyeballing after each change.

---

## Brainstorm: more optimised, agent-powered directions

### A. Separate “meaning” from “layout” (biggest leverage)

- **Idea:** Treat **field detection and copy** (what is dynamic, exact strings) as **one artifact**, and **layout/presentation** as **another** (stylesheet, component library, or canonical blocks).
- **Agents:** specialise — **Extractor agent** (spans + labels + confidence), **Schema agent** (variable catalogue only), **optional Layout agent** only if you move to a block-based or HTML-first pipeline — instead of one agent editing 5k-line JSON.

### B. Change the conversion target (escape giant JSON for humans)

| Direction | Pros | Watch-outs |
|-----------|------|------------|
| **HTML/Markdown intermediate** with a **small set of layout components** | Humans edit familiar markup; CSS can live in **few shared files**, not per-node strings. | Need a **strict sanitizer** and a defined component whitelist for PDF pipeline. |
| **Block JSON** (e.g. `{ type: "paragraph", style: "body", runs: [...] }`) with **style tokens**, not raw classes | Shorter files; rename `style: "clause_title"` → map to CSS centrally. | One-time **token → CSS** table maintained by devs. |
| **Keep current JSON** but **generate it from** YAML/MD + build step | CS edits small files; build merges into Doc Creator shape. | Build tooling ownership. |

Third parties that often help here: **docx → HTML** (e.g. Mammoth-style semantic HTML), **layout-specific** APIs, or **LLM-unfriendly** deterministic converters so the **agent never sees** raw OOXML.

### C. Styling: make “fix drift” O(1) instead of O(n) in the file

- **Design system:** Map a **finite set of paragraph/table roles** to CSS classes in **one** `tokens.css` (or PHP constants); conversion only assigns **roles**, not ad-hoc classes.
- **Visual regression:** **Percy / Playwright PDF snapshots** (you already have Playwright in Nexus) on **fixture documents** so drift is a **diff**, not a CS complaint.
- **Don’t let AI invent class names:** Agents output **`semantic_block_type`** only; a **lookup table** emits `className` deterministically.

### D. Agent architecture (optimised for cost, quality, control)

- **Small context:** Send the model **paragraph text + structure summary** (headings list, table captions), not full JSON — reduces tokens and hallucinated structure.
- **Tool-first / structured outputs:** Force **JSON schema** for suggestions; **tools** for “search exact string in doc”, “list tables”, not free-form file edits.
- **Human-in-the-loop UI:** Accept/reject/adjust **spans** in a viewer; **server** applies replacements and regenerates downstream format — agents do not write final template files directly.
- **RAG over your own templates:** Retrieve **similar completed templates** or **shortcode definitions** so labels align with **existing** `dataref` patterns.
- **Multi-model routing:** Cheap model for classification / span proposals; stronger model only for **ambiguous** clauses or legal phrasing.

### E. Third-party building blocks (examples, not prescriptions)

- **Conversion:** DOCX→HTML semantics, or commercial **document layout** APIs if budget allows and legal/compliance accepts cloud processing.
- **Comparison:** Diff **text** and **rendered page images** between source export and generated PDF to **localise** where CSS/structure failed.
- **Forms / variables:** Dedicated **form schema** tools (JSON Schema, form builders) for CS-owned **variable dictionary** separate from layout tree.

### F. POC sequencing suggestion

1. **Freeze** “what good looks like” on **1–2 docs** with visual + text baselines.
2. **Define** semantic block types + CSS map (tiny); stop hand-editing long JSON for typography.
3. **Agent** only proposes **variables + evidence spans**; humans confirm; **code** emits either simplified intermediate or patches **style roles** only.
4. **Automate** PDF diff in CI before widening document types.

---

## Open decisions (fill in later)

- Intermediate format choice: ___  
- Who owns the style token table: ___  
- Where POC output feeds next (Doc Creator JSON vs new path): ___  
