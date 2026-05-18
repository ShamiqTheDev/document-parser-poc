<?php

declare(strict_types=1);

namespace App\Services\Template;

use App\Models\Shortcode;
use App\Models\Template;
use App\Services\Resolver\ResolveContext;
use App\Services\Resolver\ShortcodeResolverService;

/**
 * Phase G: takes a stored Template + user-filled form values + resolver
 * outputs (for JIT) and produces the final HTML.
 *
 * Substitution rules:
 *   1. JIT shortcodes resolve via ShortcodeResolverService.
 *   2. Non-JIT shortcodes (input, select, date, money, text) use the value
 *      from $values[<key>] if present; otherwise leave a visible
 *      "unresolved" marker in the HTML so previews don't silently render
 *      empty.
 *   3. Tokens come in two forms — the Nexus `{CamelCase}` and the
 *      fallback `{{snake_case}}`. Both are matched.
 *
 * The output preserves the `<span class="t-var">` wrapper so the preview UI
 * can highlight any unresolved tokens that remain.
 */
final class TemplateRenderer
{
    public function __construct(private readonly ShortcodeResolverService $resolverService) {}

    /**
     * @param array<string,mixed> $values  form values keyed by shortcode key.
     */
    public function render(Template $template, array $values, ResolveContext $context): string
    {
        $html = (string) $template->html_content;

        // 1) Substitute JIT shortcodes by code lookup.
        $html = preg_replace_callback(
            '/<span class="t-var">(\{[A-Za-z0-9_]+\})<\/span>/',
            function (array $m) use ($values, $context) {
                $code = $m[1];
                $shortcode = Shortcode::query()
                    ->where('code', $code)
                    ->where('in_scope', true)
                    ->orderByDesc('id')
                    ->first();

                if ($shortcode === null) {
                    return $this->unresolved($code);
                }

                // Form-supplied value wins for input/select/etc. types.
                if (array_key_exists($shortcode->key, $values) && $values[$shortcode->key] !== null && $values[$shortcode->key] !== '') {
                    return $this->resolved((string) $values[$shortcode->key]);
                }

                if ($shortcode->type === 'jit') {
                    $value = $this->resolverService->resolve($shortcode, $context);
                    return $value !== null ? $this->resolved((string) $value) : $this->unresolved($code);
                }

                return $this->unresolved($code);
            },
            $html
        ) ?? $html;

        // 2) Substitute fallback {{snake_case}} tokens (labels not in dictionary).
        $html = preg_replace_callback(
            '/<span class="t-var">\{\{([a-z][a-z0-9_]*)\}\}<\/span>/',
            function (array $m) use ($values) {
                $key = $m[1];
                if (array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '') {
                    return $this->resolved((string) $values[$key]);
                }
                return $this->unresolved('{{' . $key . '}}');
            },
            $html
        ) ?? $html;

        return $html;
    }

    private function resolved(string $value): string
    {
        return '<span class="t-var t-var--resolved">' . e($value) . '</span>';
    }

    private function unresolved(string $token): string
    {
        return '<span class="t-var t-var--unresolved" title="unresolved">' . e($token) . '</span>';
    }
}
