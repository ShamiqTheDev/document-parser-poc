<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Nexus Template Engine</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script src="//unpkg.com/alpinejs" defer></script>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 1100px; margin: 0 auto; padding: 24px; color: #111; }
        h1 { font-size: 22px; margin: 0 0 16px; }
        h2 { font-size: 16px; margin: 24px 0 8px; color: #444; }
        section { border: 1px solid #ddd; border-radius: 6px; padding: 16px; margin-bottom: 16px; background: #fafafa; }
        section[disabled] { opacity: 0.45; pointer-events: none; }
        button { background: #2563eb; color: white; border: 0; padding: 8px 14px; border-radius: 4px; cursor: pointer; font-size: 14px; }
        button:disabled { background: #9ca3af; cursor: not-allowed; }
        button.secondary { background: #f3f4f6; color: #111; border: 1px solid #d1d5db; }
        button.danger { background: #dc2626; }
        input, select { padding: 6px 8px; border: 1px solid #d1d5db; border-radius: 4px; font-size: 14px; }
        .candidates { display: grid; gap: 8px; }
        .candidate { display: grid; grid-template-columns: 1fr 200px 100px 160px; gap: 8px; align-items: center; padding: 8px 12px; background: white; border: 1px solid #e5e7eb; border-radius: 4px; }
        .candidate[data-rejected="true"] { opacity: 0.4; text-decoration: line-through; }
        .candidate .text { font-family: monospace; font-size: 12px; }
        .candidate .label { font-weight: 600; }
        .candidate .badge { font-size: 11px; padding: 2px 6px; border-radius: 10px; }
        .badge-existing { background: #dcfce7; color: #15803d; }
        .badge-new { background: #fef3c7; color: #b45309; }
        .preview-pane { background: white; border: 1px solid #e5e7eb; padding: 16px; border-radius: 4px; min-height: 200px; }
        .preview-pane .t-h1 { font-size: 20px; font-weight: 700; }
        .preview-pane .t-body { margin: 6px 0; }
        .preview-pane .t-var--resolved { background: #eef7ee; padding: 1px 4px; border-radius: 3px; }
        .preview-pane .t-var--unresolved { background: #fdecec; color: #a00; padding: 1px 4px; border-radius: 3px; }
        .form-grid { display: grid; grid-template-columns: 200px 1fr; gap: 8px 12px; align-items: center; max-width: 600px; }
        .muted { color: #6b7280; font-size: 13px; }
        .row { display: flex; gap: 8px; align-items: center; }
    </style>
</head>
<body x-data="nexusTemplateEngine()">
<h1>Nexus Template Engine</h1>
<p class="muted">Upload .docx → review agent suggestions → emit reusable HTML template → fill form → preview + PDF.</p>

<!-- Stage 1: Upload -->
<section :disabled="stage > 1">
    <h2>1. Upload a .docx</h2>
    <form @submit.prevent="upload">
        <input type="file" accept=".docx" @change="file = $event.target.files[0]">
        <button type="submit" :disabled="!file">Upload &amp; extract</button>
        <span x-show="docId" class="muted">document_id: <span x-text="docId"></span></span>
    </form>
</section>

<!-- Stage 2: Run extractor -->
<section x-show="stage >= 2" :disabled="stage > 2">
    <h2>2. Run extractor agent</h2>
    <p class="muted">Calls Claude via Prism. Requires ANTHROPIC_API_KEY in .env. The agent makes lookup/propose tool calls; results land in the candidate list below.</p>
    <button @click="runExtract" :disabled="extracting">
        <span x-text="extracting ? 'Running…' : 'Run extraction'"></span>
    </button>
</section>

<!-- Stage 3: Review candidates -->
<section x-show="stage >= 3" :disabled="stage > 3">
    <h2>3. Review &amp; confirm candidates</h2>
    <template x-if="candidates.length === 0">
        <p class="muted">No candidates yet. Either run extraction or your fixture has no dynamic fields the agent found.</p>
    </template>
    <div class="candidates">
        <template x-for="(c, i) in candidates" :key="i">
            <div class="candidate" :data-rejected="c.rejected">
                <span class="text" x-text="'“' + c.text + '”'"></span>
                <input class="label" x-model="c.proposed_label">
                <span class="badge" :class="'badge-' + c.label_origin" x-text="c.label_origin"></span>
                <div class="row">
                    <button class="secondary" @click="c.rejected = !c.rejected" x-text="c.rejected ? 'Restore' : 'Reject'"></button>
                </div>
            </div>
        </template>
    </div>
    <div class="row" style="margin-top: 12px;">
        <button @click="confirm" :disabled="confirming || candidates.length === 0">
            <span x-text="confirming ? 'Saving…' : 'Confirm &amp; emit template'"></span>
        </button>
    </div>
</section>

<!-- Stage 4: Form fill + preview -->
<section x-show="stage >= 4">
    <h2>4. Fill form &amp; preview</h2>
    <p class="muted">JIT fields (subcontractor.name, project.getOrderNo, etc.) come from stub Resolvers; input/select fields below let you override values. Preview updates on every change.</p>

    <div class="form-grid" style="margin-bottom: 16px;">
        <template x-for="field in formFields" :key="field">
            <template x-if="!isJit(field)">
                <template x-if="true">
                    <div style="display: contents;">
                        <label x-text="field"></label>
                        <input x-model="formValues[field]" @input.debounce.300ms="renderPreview">
                    </div>
                </template>
            </template>
        </template>
    </div>

    <h2>Preview</h2>
    <div class="preview-pane" x-html="previewHtml"></div>

    <div class="row" style="margin-top: 12px;">
        <button @click="downloadPdf">Download PDF</button>
        <button class="secondary" @click="renderPreview">Refresh preview</button>
    </div>
</section>

<script>
function nexusTemplateEngine() {
    return {
        stage: 1,
        file: null,
        docId: null,
        extracting: false,
        candidates: [],
        confirming: false,
        templateId: null,
        formFields: [],
        formValues: {},
        previewHtml: '',

        csrf() {
            return document.querySelector('meta[name="csrf-token"]').content;
        },

        async upload() {
            const form = new FormData();
            form.append('document', this.file);
            const res = await fetch('/api/documents', {
                method: 'POST', body: form, headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();
            this.docId = data.id;
            this.stage = 2;
        },

        async runExtract() {
            this.extracting = true;
            try {
                await fetch(`/api/documents/${this.docId}/extract`, {
                    method: 'POST', headers: { 'Accept': 'application/json' }
                });
                const res = await fetch(`/api/documents/${this.docId}/candidates`);
                const data = await res.json();
                this.candidates = data.candidates.map(c => ({ ...c, rejected: false }));
                this.stage = 3;
            } finally {
                this.extracting = false;
            }
        },

        async confirm() {
            this.confirming = true;
            try {
                const variables = this.candidates
                    .filter(c => !c.rejected)
                    .map(c => ({
                        label: c.proposed_label,
                        text: c.text,
                        paragraph_id: c.paragraph_id,
                        span_start: c.span_start,
                        span_end: c.span_end,
                    }));
                await fetch(`/api/documents/${this.docId}/confirm`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ variables })
                });
                const emit = await fetch(`/api/documents/${this.docId}/emit`, {
                    method: 'POST', headers: { 'Accept': 'application/json' }
                });
                const emitData = await emit.json();
                this.templateId = emitData.template_id;

                const tpl = await (await fetch(`/api/templates/${this.templateId}`)).json();
                this.formFields = tpl.fields;
                this.formValues = Object.fromEntries(tpl.fields.map(f => [f, '']));

                this.stage = 4;
                this.renderPreview();
            } finally {
                this.confirming = false;
            }
        },

        isJit(field) {
            // Heuristic: JIT fields are typically derived from platform models;
            // CS doesn't fill them. Detection is best-effort in the demo —
            // server-side render decides authoritatively.
            return /^(order_ref|subcontractor_|project_|maincontractor_|tender_|date$|company_)/.test(field);
        },

        async renderPreview() {
            const res = await fetch(`/api/templates/${this.templateId}/preview`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ values: this.formValues })
            });
            const data = await res.json();
            this.previewHtml = data.html;
        },

        async downloadPdf() {
            const res = await fetch(`/api/templates/${this.templateId}/pdf`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf' },
                body: JSON.stringify({ values: this.formValues })
            });
            const blob = await res.blob();
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `template-${this.templateId}.pdf`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(() => URL.revokeObjectURL(url), 100);
        }
    };
}
</script>
</body>
</html>
