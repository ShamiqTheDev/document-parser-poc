<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Shortcode;
use App\Models\Template;
use App\Models\TemplateField;
use App\Models\TemplateVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Imports Nexus shortcodes + template field mappings into our SQLite DB.
 *
 * Reads the snapshots under planning/nexus-data/ (NOT live Nexus files).
 * Idempotent: re-running upserts by (key, source_version) for shortcodes
 * and (template, version) for template/version bindings.
 *
 * Phase B of planning/implementation-plan.md. See §13 of that doc and
 * planning/nexus-shortcodes-inventory.md for the source data structure.
 */
final class ImportShortcodes extends Command
{
    protected $signature = 'shortcodes:import
        {--shortcodes= : Path to shortcodes JSON (defaults to planning/nexus-data/shortcodes-1.0.json)}
        {--mapping= : Path to mapping JSON (defaults to planning/nexus-data/short-code-mapping.json)}
        {--source-version=1.0 : Source version tag stored on each shortcode row}';

    protected $description = 'Import Nexus shortcodes + template field mappings from local JSON snapshots';

    public function handle(): int
    {
        $shortcodesPath = $this->option('shortcodes') ?: base_path('planning/nexus-data/shortcodes-1.0.json');
        $mappingPath = $this->option('mapping') ?: base_path('planning/nexus-data/short-code-mapping.json');
        $version = (string) $this->option('source-version');

        if (! is_readable($shortcodesPath)) {
            $this->error("Shortcodes file not readable: {$shortcodesPath}");
            return self::FAILURE;
        }
        if (! is_readable($mappingPath)) {
            $this->error("Mapping file not readable: {$mappingPath}");
            return self::FAILURE;
        }

        $shortcodesJson = json_decode((string) file_get_contents($shortcodesPath), true, 512, JSON_THROW_ON_ERROR);
        $mappingJson = json_decode((string) file_get_contents($mappingPath), true, 512, JSON_THROW_ON_ERROR);

        $shortcodeCount = $this->importShortcodes($shortcodesJson, $version);
        [$templateCount, $versionCount, $fieldCount, $orphans] = $this->importMapping($mappingJson, $shortcodesJson);

        $this->info("Shortcodes imported/updated: {$shortcodeCount}");
        $this->info("Templates: {$templateCount}, Versions: {$versionCount}, Field bindings: {$fieldCount}");

        if ($orphans !== []) {
            $this->warn(sprintf(
                'Mapping referenced %d field keys not present in the shortcodes registry (first 5: %s)',
                count($orphans),
                implode(', ', array_slice($orphans, 0, 5))
            ));
        }

        return self::SUCCESS;
    }

    /**
     * @param array<string, array<string,mixed>> $shortcodes
     */
    private function importShortcodes(array $shortcodes, string $version): int
    {
        $inScope = Shortcode::IN_SCOPE_TYPES;
        $rows = [];
        $now = now();

        foreach ($shortcodes as $key => $entry) {
            $type = (string) ($entry['type'] ?? 'unknown');

            $rows[] = [
                'key' => (string) $key,
                'code' => (string) ($entry['code'] ?? ''),
                'label' => isset($entry['label']) ? (string) $entry['label'] : null,
                'type' => $type,
                'dataref' => isset($entry['dataref']) && $entry['dataref'] !== '' ? (string) $entry['dataref'] : null,
                'options' => isset($entry['options']) ? json_encode($entry['options'], JSON_THROW_ON_ERROR) : null,
                'args' => isset($entry['args']) ? json_encode($entry['args'], JSON_THROW_ON_ERROR) : null,
                'value' => isset($entry['value']) ? (string) $entry['value'] : null,
                'synonyms' => null, // seeded later (Phase C); not in Nexus source
                'source_version' => $version,
                'in_scope' => in_array($type, $inScope, true),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Chunked upsert for SQLite (avoids "too many SQL variables").
        $count = 0;
        foreach (array_chunk($rows, 200) as $chunk) {
            Shortcode::upsert(
                $chunk,
                ['key', 'source_version'],
                ['code', 'label', 'type', 'dataref', 'options', 'args', 'value', 'in_scope', 'updated_at'],
            );
            $count += count($chunk);
        }

        return $count;
    }

    /**
     * @param array<int, array<string,mixed>> $mapping
     * @param array<string, array<string,mixed>> $shortcodes
     * @return array{0:int,1:int,2:int,3:list<string>}
     */
    private function importMapping(array $mapping, array $shortcodes): array
    {
        $knownKeys = array_flip(array_keys($shortcodes));
        $orphans = [];
        $templateCount = 0;
        $versionCount = 0;
        $fieldCount = 0;

        DB::transaction(function () use (
            $mapping,
            $knownKeys,
            &$orphans,
            &$templateCount,
            &$versionCount,
            &$fieldCount,
        ): void {
            foreach ($mapping as $entry) {
                $templateNames = $entry['templates'] ?? [];
                $versions = $entry['versions'] ?? [];

                foreach ($templateNames as $name) {
                    $template = Template::firstOrCreate(['name' => (string) $name]);
                    $templateCount++;

                    foreach ($versions as $versionTag => $versionData) {
                        $version = TemplateVersion::updateOrCreate(
                            ['template_id' => $template->id, 'version' => (string) $versionTag],
                            [],
                        );
                        $versionCount++;

                        // Replace field bindings — versions are the unit of change.
                        TemplateField::where('template_version_id', $version->id)->delete();

                        $groups = $versionData['fields'] ?? [];
                        foreach ($groups as $groupIndex => $group) {
                            foreach ($group as $orderInGroup => $shortcodeKey) {
                                $key = (string) $shortcodeKey;
                                if (! isset($knownKeys[$key])) {
                                    $orphans[] = $key;
                                    continue;
                                }

                                TemplateField::create([
                                    'template_version_id' => $version->id,
                                    'shortcode_key' => $key,
                                    'group_index' => (int) $groupIndex,
                                    'order_in_group' => (int) $orderInGroup,
                                ]);
                                $fieldCount++;
                            }
                        }
                    }
                }
            }
        });

        return [$templateCount, $versionCount, $fieldCount, array_values(array_unique($orphans))];
    }
}
