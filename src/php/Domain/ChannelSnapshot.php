<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;

final readonly class ChannelSnapshot
{
    /** @param array<string, \stdClass> $configurations
     *  @param array<string, \stdClass> $placements
     *  @param array<string, \stdClass> $textTemplates
     *  @param list<\stdClass> $pages
     */
    private function __construct(
        public \stdClass $channelDetails,
        public array $configurations,
        public array $placements,
        public array $textTemplates,
        public array $pages,
    ) {
    }

    public static function fromJson(string $json): self
    {
        return self::fromObject(JsonBoundary::object(JsonBoundary::decode($json), 'Channel snapshot'));
    }

    public static function fromObject(\stdClass $data): self
    {
        if (!property_exists($data, 'channelDetails')) {
            throw new PluginFailure('veratag_snapshot_invalid', 'Snapshot channelDetails missing.');
        }
        $channel = JsonBoundary::object($data->channelDetails, 'channelDetails');
        JsonBoundary::string($channel, 'displayName');
        $configurations = self::dictionary($data, 'configurations');
        $placements = self::dictionary($data, 'placements');
        $textTemplates = self::dictionary($data, 'textTemplates');
        $pages = [];
        foreach (JsonBoundary::list($data, 'pages') as $rawPage) {
            $page = JsonBoundary::object($rawPage, 'pages[]');
            $url = JsonBoundary::string($page, 'pageUrl');
            // Page identifiers are backend-defined strings; they are never fetched as remote URLs.
            // Frontend matching handles unusable and path-only identifiers independently.
            foreach (JsonBoundary::list($page, 'content') as $rawItem) {
                $item = JsonBoundary::object($rawItem, 'content[]');
                JsonBoundary::string($item, 'contentId');
                JsonBoundary::string($item, 'contentType');
                JsonBoundary::string($item, 'contentHtmlTag');
                if (!property_exists($item, 'contentDisplay')) {
                    throw new PluginFailure('veratag_snapshot_invalid', 'contentDisplay is missing.');
                }
                if (property_exists($item, 'configurationRef') && $item->configurationRef !== null && !is_string($item->configurationRef)) {
                    throw new PluginFailure('veratag_snapshot_invalid', 'configurationRef must be a string or null.');
                }
            }
            $pages[] = $page;
        }
        return new self($channel, $configurations, $placements, $textTemplates, $pages);
    }

    /** @return array<string, \stdClass> */
    private static function dictionary(\stdClass $data, string $key): array
    {
        if (!property_exists($data, $key)) {
            throw new PluginFailure('veratag_snapshot_invalid', "Snapshot $key is missing.");
        }
        $dictionary = JsonBoundary::object($data->{$key}, $key);
        $result = [];
        foreach (get_object_vars($dictionary) as $reference => $rawEntry) {
            if ($reference === '' || !is_string($reference)) {
                throw new PluginFailure('veratag_snapshot_invalid', "Invalid $key reference.");
            }
            $result[$reference] = JsonBoundary::object($rawEntry, "{$key}[{$reference}]");
        }
        return $result;
    }

    public function countItems(): int
    {
        $count = 0;
        foreach ($this->pages as $page) {
            $count += count(JsonBoundary::list($page, 'content'));
        }
        return $count;
    }
}
