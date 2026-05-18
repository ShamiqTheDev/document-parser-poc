<?php

declare(strict_types=1);

namespace App\Services\Resolver;

use App\Models\Shortcode;
use RuntimeException;

/**
 * The single call site for resolving a shortcode's value at render time.
 *
 * Parses `dataref` ("source.method") → dispatches to the registered Resolver.
 * Used by TemplateRenderer (Phase G); never called directly from controllers.
 *
 * @see planning/implementation-plan.md §14
 */
final class ShortcodeResolverService
{
    public function __construct(private readonly ResolverRegistry $registry) {}

    /**
     * Resolve a shortcode for the given context.
     *
     * Behaviour by type:
     *  - `jit`     : invoke the dataref's resolver
     *  - `settings`: return the configured constant `value`
     *  - other     : return `null` (caller substitutes form values)
     *
     * @return mixed
     */
    public function resolve(Shortcode $shortcode, ResolveContext $context): mixed
    {
        return match ($shortcode->type) {
            'jit' => $this->resolveJit($shortcode, $context),
            'settings' => $shortcode->value,
            default => null,
        };
    }

    private function resolveJit(Shortcode $shortcode, ResolveContext $context): mixed
    {
        $dataref = (string) $shortcode->dataref;

        if ($dataref === '') {
            // JIT constants like {br} → emit their `value` literally.
            return $shortcode->value;
        }

        [$source, $method] = $this->parseDataref($dataref);

        if (! $this->registry->has($source)) {
            throw new RuntimeException(
                "No resolver for source '{$source}' (shortcode key: {$shortcode->key})"
            );
        }

        $args = is_array($shortcode->args) ? $shortcode->args : [];

        return $this->registry->for($source)->resolve($method, $args, $context);
    }

    /**
     * @return array{0:string,1:string}
     */
    private function parseDataref(string $dataref): array
    {
        $parts = explode('.', $dataref, 2);
        if (count($parts) !== 2) {
            throw new RuntimeException("Malformed dataref: '{$dataref}' (expected 'source.method')");
        }
        return [$parts[0], $parts[1]];
    }
}
