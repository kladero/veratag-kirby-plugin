<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Infrastructure;

use PDO;
use VeraTag\Kirby\Domain\ChannelSnapshot;

final readonly class SnapshotRepository
{
    public function __construct(private Database $database)
    {
    }

    public function replace(ChannelSnapshot $snapshot): void
    {
        $this->database->transact(function (PDO $db) use ($snapshot): void {
            $cachedStatuses = [];
            $previous = $db->query('SELECT r.file_name,r.required_version,s.cached_version,s.last_fetch_ok,s.last_fetch_error,s.last_fetch_at FROM render_scripts r JOIN render_script_fetch_statuses s ON s.file_name=r.file_name');
            foreach ($previous->fetchAll() as $row) {
                if (!is_array($row) || !is_string($row['file_name'] ?? null) || !is_string($row['required_version'] ?? null)) {
                    throw new PluginFailure('veratag_database_row_invalid', 'Invalid stored renderer state.', 500);
                }
                $cachedStatuses[$row['file_name']] = $row;
            }
            foreach (['content_item_issues','content_overview','content_items','pages','configurations','placements','text_templates','render_script_fetch_statuses','render_scripts','batches'] as $table) {
                $db->exec('DELETE FROM ' . $table);
            }
            $insertBatch = $db->prepare('INSERT INTO batches(synchronized_at,item_count) VALUES (:at,:count)');
            $insertBatch->execute(['at' => gmdate('c'), 'count' => $snapshot->countItems()]);
            $batchId = (int) $db->lastInsertId();
            foreach (['configurations' => $snapshot->configurations,'placements' => $snapshot->placements,'text_templates' => $snapshot->textTemplates] as $table => $dictionary) {
                $stmt = $db->prepare("INSERT INTO $table(ref,json_value" . ($table === 'placements' ? ',script_file,script_version' : '') . ") VALUES(:ref,:json" . ($table === 'placements' ? ',:file,:version' : '') . ')');
                foreach ($dictionary as $ref => $entry) {
                    $args = ['ref' => $ref,'json' => JsonBoundary::encode($entry)];
                    if ($table === 'placements') {
                        $script = JsonBoundary::object($entry->renderScript ?? null, 'placement.renderScript');
                        $args['file'] = JsonBoundary::string($script, 'fileName');
                        $args['version'] = JsonBoundary::string($script, 'scriptReleaseVersion');
                    }
                    $stmt->execute($args);
                }
            }
            $insertPage = $db->prepare('INSERT INTO pages(page_url,batch_id) VALUES (:url,:batch)');
            $insertItem = $db->prepare('INSERT INTO content_items(page_id,content_id,json_value) VALUES (:page,:id,:json)');
            $insertOverview = $db->prepare('INSERT INTO content_overview(content_item_id,content_type,disclosure_type,configuration_ref,is_disclosed,added_order) VALUES (:item,:type,:disclosure,:config,:is_disclosed,:ordinal)');
            $insertIssue = $db->prepare('INSERT INTO content_item_issues(content_item_id,ordinal,json_value) VALUES (:id,:ordinal,:json)');
            $ordinal = 0;
            foreach ($snapshot->pages as $page) {
                $insertPage->execute(['url' => JsonBoundary::string($page, 'pageUrl'),'batch' => $batchId]);
                $pageId = (int) $db->lastInsertId();
                foreach (JsonBoundary::list($page, 'content') as $item) {
                    $item = JsonBoundary::object($item, 'content item');
                    $insertItem->execute(['page' => $pageId,'id' => JsonBoundary::string($item, 'contentId'),'json' => JsonBoundary::encode($item)]);
                    $itemId = (int) $db->lastInsertId();
                    $isDisclosed = property_exists($item, 'shouldBeDisclosed') && is_bool($item->shouldBeDisclosed) ? (int) $item->shouldBeDisclosed : null;
                    $insertOverview->execute(['item' => $itemId, 'type' => JsonBoundary::string($item, 'contentType'), 'disclosure' => JsonBoundary::optionalString($item, 'disclosureType'), 'config' => JsonBoundary::optionalString($item, 'configurationRef'), 'is_disclosed' => $isDisclosed, 'ordinal' => ++$ordinal]);
                    if (property_exists($item, 'issues')) {
                        foreach (JsonBoundary::list($item, 'issues') as $issueOrdinal => $issue) {
                            $insertIssue->execute(['id' => $itemId, 'ordinal' => $issueOrdinal, 'json' => JsonBoundary::encode(JsonBoundary::object($issue, 'issue'))]);
                        }
                    }
                }
            }
            $render = $db->prepare('INSERT INTO render_scripts(file_name,required_version) VALUES (:file,:version) ON CONFLICT(file_name) DO UPDATE SET required_version=excluded.required_version');
            $status = $db->prepare('INSERT INTO render_script_fetch_statuses(file_name,last_fetch_ok) VALUES (:file,0)');
            $scripts = [];
            foreach ($snapshot->placements as $placement) {
                $script = JsonBoundary::object($placement->renderScript ?? null, 'renderScript');
                $file = JsonBoundary::string($script, 'fileName');
                $version = JsonBoundary::string($script, 'scriptReleaseVersion');
                if (array_key_exists($file, $scripts) && $scripts[$file] !== $version) {
                    throw new PluginFailure('veratag_script_version_conflict', 'Renderer file references two versions.');
                }
                $scripts[$file] = $version;
            }
            $restore = $db->prepare('UPDATE render_script_fetch_statuses SET cached_version=:cached,last_fetch_ok=:ok,last_fetch_error=:error,last_fetch_at=:at WHERE file_name=:file');
            foreach ($scripts as $file => $version) {
                $render->execute(['file' => $file,'version' => $version]);
                $status->execute(['file' => $file]);
                $old = $cachedStatuses[$file] ?? null;
                if (is_array($old) && $old['required_version'] === $version && $old['cached_version'] === $version && $old['last_fetch_ok'] === 1) {
                    $restore->execute(['file' => $file,'cached' => $version,'ok' => 1,'error' => null,'at' => $old['last_fetch_at']]);
                }
            }
        });
    }

    /** Database boundary: rows decoded and validated before returning typed objects. */
    public function raw(): array
    {
        $db = $this->database->pdo();
        $maps = [];
        foreach (['configurations' => 'configurations','placements' => 'placements','textTemplates' => 'text_templates'] as $key => $table) {
            $map = new \stdClass();
            $rows = $db->query("SELECT ref,json_value FROM $table ORDER BY ref")->fetchAll();
            foreach ($rows as $row) {
                if (!is_array($row) || !is_string($row['ref'] ?? null) || !is_string($row['json_value'] ?? null)) {
                    throw new PluginFailure('veratag_database_row_invalid', 'Invalid dictionary row.', 500);
                }
                $map->{$row['ref']} = JsonBoundary::object(JsonBoundary::decode($row['json_value']), $table);
            }
            $maps[$key] = $map;
        }
        $pages = [];
        $pageRows = $db->query('SELECT id,page_url FROM pages ORDER BY id')->fetchAll();
        $contents = $db->prepare('SELECT json_value FROM content_items WHERE page_id=:id ORDER BY id');
        foreach ($pageRows as $page) {
            if (!is_array($page) || !is_string($page['page_url'] ?? null) || !is_int($page['id'])) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid page row.', 500);
            }
            $contents->execute(['id' => $page['id']]);
            $items = [];
            foreach ($contents->fetchAll(PDO::FETCH_COLUMN) as $json) {
                if (!is_string($json)) {
                    throw new PluginFailure('veratag_database_row_invalid', 'Invalid content JSON.', 500);
                }
                $items[] = JsonBoundary::object(JsonBoundary::decode($json), 'stored content item');
            }
            $pages[] = ['pageUrl' => $page['page_url'],'content' => $items];
        }
        return ['channelDetails' => new \stdClass(),'configurations' => $maps['configurations'],'placements' => $maps['placements'],'textTemplates' => $maps['textTemplates'],'pages' => $pages];
    }

    public function count(): int
    {
        return (int) $this->database->pdo()->query('SELECT COUNT(*) FROM content_items')->fetchColumn();
    }

    public function latestBatchId(): ?int
    {
        $id = $this->database->pdo()->query('SELECT id FROM batches ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($id === false) {
            return null;
        }
        if (!is_int($id)) {
            throw new PluginFailure('veratag_database_row_invalid', 'Invalid stored snapshot batch ID.', 500);
        }
        return $id;
    }

    public function latestTime(): ?string
    {
        $value = $this->database->pdo()->query('SELECT synchronized_at FROM batches ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($value === false) {
            return null;
        }
        if (!is_string($value)) {
            throw new PluginFailure('veratag_database_row_invalid', 'Invalid snapshot timestamp.', 500);
        }
        return $value;
    }
}
