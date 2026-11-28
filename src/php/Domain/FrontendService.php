<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use VeraTag\Kirby\Infrastructure\Database;
use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\PrivateStorage;
use VeraTag\Kirby\Infrastructure\SettingsRepository;

final readonly class FrontendService
{
    /** A language is only usable when each of these texts exists for it; placements may bind further slots. */
    private const array REQUIRED_SLOTS = ['disclosure_acronym', 'disclosure_label', 'disclosure_message'];

    public function __construct(private Database $database, private SettingsRepository $settings, private PrivateStorage $storage)
    {
    }

    public function inject(string $html, string $url, string $siteOrigin, string $siteLanguage, string $acceptLanguage): string
    {
        if (stripos($html, '</head>') === false || stripos($html, '</body>') === false || str_contains($html, 'id="disclosure-data"')) {
            return $html;
        }
        $languageSettings = $this->settings->value('visitorLanguage');
        if (!$languageSettings instanceof \stdClass || ($languageSettings->hasBeenSynced ?? false) !== true) {
            return $html;
        }
        $fallback = JsonBoundary::string($languageSettings, 'fallbackLanguageBcp47');
        $mode = JsonBoundary::string($languageSettings, 'preferredMode');
        if (!in_array($mode, ['visitor_preferred','server_preferred'], true)) {
            throw new PluginFailure('veratag_language_mode_invalid', 'Unknown disclosure language mode.', 500);
        }
        $preferred = $mode === 'server_preferred' ? [$siteLanguage] : $this->browserLanguages($acceptLanguage);
        $candidate = $this->normalizeUrl($url);
        $path = parse_url($url, PHP_URL_PATH);
        if ($path === false) {
            throw new PluginFailure('veratag_current_url_invalid', 'Current page URL is invalid.', 500);
        }
        // A URL without a path, such as the home page of a site at the domain root, addresses "/".
        $lookup = array_unique([$candidate,$this->normalizeUrl($path ?? '/')]);
        $db = $this->database->pdo();
        $records = [];
        $scripts = [];
        $query = $db->query('SELECT p.page_url,c.json_value FROM content_items c JOIN pages p ON p.id=c.page_id ORDER BY c.id');
        foreach ($query->fetchAll() as $row) {
            if (!is_array($row) || !is_string($row['page_url'] ?? null) || !is_string($row['json_value'] ?? null)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid stored page content.', 500);
            }
            // A malformed individual saved disclosure cannot suppress valid siblings.
            try {
                if (!in_array($this->normalizeUrl($row['page_url']), $lookup, true)) {
                    continue;
                }
                $item = JsonBoundary::object(JsonBoundary::decode($row['json_value']), 'stored disclosure');
                if (($item->shouldBeDisclosed ?? null) !== true || !is_string($item->configurationRef ?? null)) {
                    continue;
                }
                $configuration = $this->dictionary('configurations', $item->configurationRef);
                if ($configuration === null) {
                    continue;
                }
                $slots = JsonBoundary::object($configuration->slots ?? null, 'configuration.slots');
            // A valid fallback translation is mandatory even when the visitor's preferred language exists.
                if ($this->selectUsableLanguage($slots, $fallback) === null) {
                    continue;
                }
                $selectedLanguage = null;
                $selectedSlots = [];
                foreach (array_unique([...$preferred,$fallback]) as $language) {
                    $selected = $this->selectUsableLanguage($slots, $language);
                    if ($selected !== null) {
                        $selectedLanguage = $selected;
                        $selectedSlots = $this->resolveLanguageSlots($slots, $selected);
                        break;
                    }
                }
                if ($selectedLanguage === null) {
                    continue;
                }
                if (!is_string($item->disclosureType ?? null) || trim($item->disclosureType) === '') {
                    continue;
                }
                $placements = [];
                foreach (JsonBoundary::list($configuration, 'placementRefs') as $reference) {
                    if (!is_string($reference)) {
                        throw new PluginFailure('veratag_placement_reference_invalid', 'Placement reference must be a string.', 500);
                    }
                    $placement = $this->dictionary('placements', $reference);
                    if ($placement === null) {
                        continue;
                    }
                    if (!($placement->rawParams ?? null) instanceof \stdClass || !($placement->slotBindings ?? null) instanceof \stdClass || !($placement->schema ?? null) instanceof \stdClass) {
                        continue;
                    }
                    // A fresh decoded object is owned by this placement and may safely be populated.
                    $params = $placement->rawParams;
                    $bindings = $placement->slotBindings;
                    $resolved = $this->applyBindings($params, $bindings, $selectedSlots);
                    if (!$resolved) {
                        continue;
                    }
                    $schema = $placement->schema;
                    $placements[] = [
                    'placementName' => JsonBoundary::string($placement, 'name'),
                    'placementConfigSchema' => [
                        'schemaName' => JsonBoundary::string($schema, 'schemaName'),
                        'schemaVersion' => JsonBoundary::string($schema, 'schemaVersion'),
                    ],
                    'params' => $params,
                    ];
                    $render = $placement->renderScript ?? null;
                    if ($render instanceof \stdClass && is_string($render->fileName ?? null) && is_string($render->scriptReleaseVersion ?? null) && trim($render->fileName) !== '' && trim($render->scriptReleaseVersion) !== '') {
                        $scripts[$render->fileName] = $render->scriptReleaseVersion;
                    }
                }
                if ($placements === []) {
                    continue;
                }
                $records[] = [
                'contentIdentification' => [
                    'contentId' => JsonBoundary::string($item, 'contentId'),
                    'contentType' => JsonBoundary::string($item, 'contentType'),
                    'contentHtmlTag' => JsonBoundary::string($item, 'contentHtmlTag'),
                ],
                'disclosure' => [
                    'type' => JsonBoundary::string($item, 'disclosureType'),
                    'disclosureInformation' => [
                        'disclosureAcronym' => $selectedSlots['disclosure_acronym'],
                        'disclosureLabel' => $selectedSlots['disclosure_label'],
                        'disclosureGeneralMessage' => $selectedSlots['disclosure_message'],
                        'disclosureLanguage' => $selectedLanguage,
                    ],
                    'disclosurePlacements' => $placements,
                ],
                ];
            } catch (PluginFailure $error) {
                error_log('vera[tag] skipped an invalid stored disclosure: ' . $error->getMessage());
                continue;
            }
        }
        if ($records === []) {
            return $html;
        }
        $data = ['site' => $siteOrigin,'page' => $url,'contentRecords' => $records];
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
        $head = '<script type="application/json" id="disclosure-data">' . $json . '</script>';
        $position = stripos($html, '</head>');
        if ($position === false) {
            throw new PluginFailure('veratag_head_missing', 'HTML document has no head close tag.', 500);
        }
        $html = substr_replace($html, $head . "\n", $position, 0);
        $footer = '';
        $db = $this->database->pdo();
        foreach ($scripts as $file => $version) {
            $status = $db->prepare('SELECT cached_version,last_fetch_ok FROM render_script_fetch_statuses WHERE file_name=:file');
            $status->execute(['file' => $file]);
            $cached = $status->fetch();
            if (!is_array($cached) || $cached['cached_version'] !== $version || $cached['last_fetch_ok'] !== 1 || !is_file($this->storage->script($file))) {
                continue;
            }
            $safeFile = rawurlencode($file);
            $footer .= '<script defer src="' . htmlspecialchars(rtrim($siteOrigin, '/') . '/veratag/render-scripts/' . $safeFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>' . "\n";
        }
        $position = strripos($html, '</body>');
        if ($position !== false) {
            $html = substr_replace($html, $footer, $position, 0);
        }
        return $html;
    }

    private function dictionary(string $table, string $reference): ?\stdClass
    {
        $stmt = $this->database->pdo()->prepare('SELECT json_value FROM ' . $table . ' WHERE ref=:ref');
        $stmt->execute(['ref' => $reference]);
        $json = $stmt->fetchColumn();
        if ($json === false) {
            return null;
        }
        if (!is_string($json)) {
            throw new PluginFailure('veratag_database_row_invalid', 'Invalid dictionary entry.', 500);
        }
        return JsonBoundary::object(JsonBoundary::decode($json), 'dictionary entry');
    }

    private function selectUsableLanguage(\stdClass $slots, string $requested): ?string
    {
        $wanted = strtolower(str_replace('_', '-', trim($requested)));
        $base = explode('-', $wanted)[0];
        foreach ([$wanted,$base] as $candidate) {
            $languages = [];
            foreach (self::REQUIRED_SLOTS as $slotName) {
                $slot = $slots->{$slotName} ?? null;
                if ($slot instanceof \stdClass) {
                    foreach (array_keys(get_object_vars($slot)) as $language) {
                        if (strtolower(str_replace('_', '-', $language)) === $candidate) {
                            $languages[$language] = true;
                        }
                    }
                }
            }
            foreach (array_keys($languages) as $language) {
                if ($this->resolveLanguageSlots($slots, $language) !== []) {
                    return $language;
                }
            }
        }
        return null;
    }

    /**
     * Every slot of the configuration that has text in the language, or nothing when a required one is missing.
     *
     * @return array<string, string>
     */
    private function resolveLanguageSlots(\stdClass $slots, string $language): array
    {
        $result = [];
        foreach (get_object_vars($slots) as $key => $byLanguage) {
            if (!$byLanguage instanceof \stdClass) {
                continue;
            }
            $text = $this->slotText($byLanguage, $language);
            if ($text !== null) {
                $result[$key] = $text;
            }
        }
        foreach (self::REQUIRED_SLOTS as $required) {
            if (!array_key_exists($required, $result)) {
                return [];
            }
        }
        return $result;
    }

    private function slotText(\stdClass $byLanguage, string $language): ?string
    {
        $choice = $byLanguage->{$language} ?? null;
        if (!$choice instanceof \stdClass) {
            return null;
        }
        if (property_exists($choice, 'custom') && is_string($choice->custom) && trim($choice->custom) !== '') {
            return $choice->custom;
        }
        if (!is_string($choice->templateRef ?? null)) {
            return null;
        }
        $template = $this->dictionary('text_templates', $choice->templateRef);
        if ($template === null || !($template->texts ?? null) instanceof \stdClass) {
            return null;
        }
        $text = $template->texts->{$language} ?? null;
        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /** @param array<string, string> $slots */
    private function applyBindings(\stdClass $params, \stdClass $bindings, array $slots): bool
    {
        foreach (get_object_vars($bindings) as $path => $slotKey) {
            if (!is_string($slotKey) || !array_key_exists($slotKey, $slots)) {
                return false;
            }
            $segments = explode('.', $path);
            $object = $params;
            $last = array_pop($segments);
            if (!is_string($last) || $last === '') {
                return false;
            }
            foreach ($segments as $segment) {
                if ($segment === '') {
                    return false;
                }
                if (!property_exists($object, $segment)) {
                    $object->{$segment} = new \stdClass();
                }
                if (!$object->{$segment} instanceof \stdClass) {
                    return false;
                }
                $object = $object->{$segment};
            }
            $object->{$last} = $slots[$slotKey];
        }
        return true;
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false) {
            throw new PluginFailure('veratag_url_invalid', 'Stored page URL cannot be parsed.', 500);
        }
        $path = $parts['path'] ?? '/';
        if (!is_string($path)) {
            throw new PluginFailure('veratag_url_invalid', 'Stored page path is invalid.', 500);
        }
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }
        if (!array_key_exists('host', $parts)) {
            return $path;
        }
        $scheme = strtolower($parts['scheme'] ?? 'https');
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        return $scheme . '://' . $host . $port . $path;
    }

    /** @return list<string> */
    private function browserLanguages(string $accept): array
    {
        $weights = [];
        foreach (explode(',', $accept) as $index => $entry) {
            $values = explode(';', trim($entry));
            $language = trim($values[0]);
            if (preg_match('/^[a-z]{2}(?:-[A-Za-z0-9]{2,8})*$/D', $language) !== 1) {
                continue;
            }
            $weight = 1.0;
            if (isset($values[1])) {
                if (preg_match('/^q=(0(?:\.\d{1,3})?|1(?:\.0{1,3})?)$/D', trim($values[1]), $match) !== 1) {
                    continue;
                }
                $weight = (float)$match[1];
            }
            if ($weight > 0) {
                $weights[] = ['language' => strtolower($language),'weight' => $weight,'index' => $index];
            }
        }
        usort($weights, static fn(array $a, array $b): int=>($b['weight'] <=> $a['weight']) ?: ($a['index'] <=> $b['index']));
        return array_values(array_unique(array_column($weights, 'language')));
    }
}
