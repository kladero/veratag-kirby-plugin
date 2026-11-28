<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

use PDO;
use PDOException;
use VeraTag\Kirby\Infrastructure\Database;
use VeraTag\Kirby\Infrastructure\JsonBoundary;
use VeraTag\Kirby\Infrastructure\PluginFailure;
use VeraTag\Kirby\Infrastructure\SettingsRepository;

final readonly class PushService
{
    public function __construct(private Database $database, private SettingsRepository $settings, private RendererService $renderers)
    {
    }

    public function newCredential(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function storeCredential(string $credential, bool $enabled): void
    {
        $this->settings->put('pushBearer', $credential);
        $this->settings->put('pushEnabled', $enabled);
    }

    public function receive(string $authorization, string $raw): array
    {
        $secret = $this->settings->string('pushBearer');
        if ($secret === null || $this->settings->boolean('pushEnabled') !== true) {
            throw new PluginFailure('veratag_push_api_disabled', 'Push receiving is not enabled.', 403);
        }
        if (!str_starts_with($authorization, 'Bearer ') || !hash_equals($secret, substr($authorization, 7))) {
            throw new PluginFailure('veratag_push_api_unauthorized', 'Invalid push bearer credential.', 401);
        }
        $envelope = JsonBoundary::object(JsonBoundary::decode($raw), 'Push payload');
        $name = JsonBoundary::string($envelope, 'instruction');
        $instruction = PushInstruction::tryFrom(trim($name));
        if ($instruction === null) {
            throw new PluginFailure('veratag_push_api_unknown_instruction', 'Unsupported push instruction.', 400);
        }
        if (!property_exists($envelope, 'data')) {
            throw new PluginFailure('veratag_push_api_invalid_payload', 'Push payload must contain object data.', 400);
        }
        $data = JsonBoundary::object($envelope->data, 'Push data');
        $ref = $this->ref($data);
        try {
            if ($instruction === PushInstruction::ChannelDelete) {
                $this->database->clearChannel();
            } else {
                $this->database->transact(function (PDO $db) use ($instruction, $data): void {
                    $this->apply($db, $instruction, $data);
                });
            }
            if ($instruction !== PushInstruction::ChannelDelete) {
                $this->renderers->prune();
                if (
                    in_array($instruction, [PushInstruction::WebPlacementUpsert,PushInstruction::WebContentUpsert,PushInstruction::WebConfigurationUpsert], true)
                    && ($this->settings->string('apiKey') ?? '') !== ''
                ) {
                    $this->renderers->reconcile();
                }
            }
            $this->record($instruction->value, $ref, true, null);
            $this->settings->put('lastPushSuccessAt', gmdate('c'));
            return ['ok' => true,'instruction' => $instruction->value,'ref' => $ref];
        } catch (PluginFailure $error) {
            $this->record($instruction->value, $ref, false, $error->getMessage());
            throw $error;
        } catch (PDOException $error) {
            // The push boundary converts a failed SQLite mutation to a structured API error.
            $failure = new PluginFailure('veratag_push_api_storage_failure', 'Unable to store the push instruction.', 500);
            $this->record($instruction->value, $ref, false, $failure->getMessage());
            throw $failure;
        }
    }

    private function apply(PDO $db, PushInstruction $instruction, \stdClass $data): void
    {
        match ($instruction) {
            PushInstruction::WebContentUpsert => $this->upsertContent($db, $data),
            PushInstruction::WebContentDelete => $this->deleteContent($db, $data),
            PushInstruction::WebConfigurationUpsert => $this->upsertDictionary($db, 'configurations', JsonBoundary::string($data, 'configurationRef'), JsonBoundary::object($data->configuration ?? null, 'configuration')),
            PushInstruction::WebConfigurationDelete => $this->deleteDictionary($db, 'configurations', JsonBoundary::string($data, 'configurationRef')),
            PushInstruction::WebPlacementUpsert => $this->upsertDictionary($db, 'placements', JsonBoundary::string($data, 'placementRef'), JsonBoundary::object($data->placement ?? null, 'placement')),
            PushInstruction::WebPlacementDelete => $this->deleteDictionary($db, 'placements', JsonBoundary::string($data, 'placementRef')),
            PushInstruction::WebTextTemplateUpsert => $this->upsertDictionary($db, 'text_templates', JsonBoundary::string($data, 'textTemplateRef'), JsonBoundary::object($data->textTemplate ?? null, 'textTemplate')),
            PushInstruction::WebTextTemplateDelete => $this->deleteDictionary($db, 'text_templates', JsonBoundary::string($data, 'textTemplateRef')),
            PushInstruction::ChannelUpsert => $this->channelUpsert($data),
            PushInstruction::ChannelDelete => throw new PluginFailure('veratag_push_state_error', 'Unexpected reset inside transaction.', 500),
        };
        if ($instruction === PushInstruction::WebContentUpsert || $instruction === PushInstruction::WebConfigurationUpsert) {
            $this->upsertEmbeddedMaps($db, $data);
        }
    }

    private function upsertDictionary(PDO $db, string $table, string $reference, \stdClass $entry): void
    {
        $sql = 'INSERT INTO ' . $table . ' (ref,json_value' . ($table === 'placements' ? ',script_file,script_version' : '') . ') VALUES(:ref,:json' . ($table === 'placements' ? ',:file,:version' : '') . ') ON CONFLICT(ref) DO UPDATE SET json_value=excluded.json_value' . ($table === 'placements' ? ',script_file=excluded.script_file,script_version=excluded.script_version' : '');
        $params = ['ref' => $reference,'json' => JsonBoundary::encode($entry)];
        $script = null;
        if ($table === 'placements') {
            $script = JsonBoundary::object($entry->renderScript ?? null, 'renderScript');
            $params['file'] = JsonBoundary::string($script, 'fileName');
            $params['version'] = JsonBoundary::string($script, 'scriptReleaseVersion');
        }
        $db->prepare($sql)->execute($params);
        if ($script !== null) {
            $this->updateRenderManifest($db, JsonBoundary::string($script, 'fileName'), JsonBoundary::string($script, 'scriptReleaseVersion'));
        }
    }

    private function updateRenderManifest(PDO $db, string $filename, string $version): void
    {
        $db->prepare('INSERT INTO render_scripts(file_name,required_version) VALUES (:file,:version) ON CONFLICT(file_name) DO UPDATE SET required_version=excluded.required_version')
            ->execute(['file' => $filename,'version' => $version]);
        $db->prepare('INSERT INTO render_script_fetch_statuses(file_name,last_fetch_ok) VALUES(:file,0) ON CONFLICT(file_name) DO NOTHING')->execute(['file' => $filename]);
    }

    private function deleteDictionary(PDO $db, string $table, string $reference): void
    {
        $db->prepare('DELETE FROM ' . $table . ' WHERE ref=:ref')->execute(['ref' => $reference]);
        if ($table === 'placements') {
            // The dependent fetch-status rows are deleted by the database foreign key.
            $db->exec('DELETE FROM render_scripts WHERE file_name NOT IN (SELECT DISTINCT script_file FROM placements WHERE script_file IS NOT NULL)');
        }
    }

    private function upsertContent(PDO $db, \stdClass $data): void
    {
        $pageUrl = JsonBoundary::string($data, 'pageUrl');
        $item = JsonBoundary::object($data->content ?? null, 'content');
        $id = JsonBoundary::string($item, 'contentId');
        JsonBoundary::string($item, 'contentType');
        JsonBoundary::string($item, 'contentHtmlTag');
        $batch = $db->query('SELECT id FROM batches ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($batch === false) {
            $db->prepare('INSERT INTO batches(synchronized_at,item_count) VALUES(:time,0)')->execute(['time' => gmdate('c')]);
            $batch = $db->lastInsertId();
        }
        $db->prepare('INSERT INTO pages(page_url,batch_id) VALUES(:url,:batch) ON CONFLICT(page_url) DO NOTHING')->execute(['url' => $pageUrl,'batch' => $batch]);
        $page = $db->prepare('SELECT id FROM pages WHERE page_url=:url');
        $page->execute(['url' => $pageUrl]);
        $pageId = $page->fetchColumn();
        $db->prepare('INSERT INTO content_items(page_id,content_id,json_value) VALUES(:page,:id,:json) ON CONFLICT(page_id,content_id) DO UPDATE SET json_value=excluded.json_value')
            ->execute(['page' => $pageId,'id' => $id,'json' => JsonBoundary::encode($item)]);
        $itemId = $db->prepare('SELECT id FROM content_items WHERE page_id=:page AND content_id=:id');
        $itemId->execute(['page' => $pageId,'id' => $id]);
        $row = $itemId->fetchColumn();
        $configuration = JsonBoundary::optionalString($item, 'configurationRef');
        $disclosed = $item->shouldBeDisclosed ?? null;
        if ($disclosed !== null && !is_bool($disclosed)) {
            throw new PluginFailure('veratag_push_api_invalid_data', 'shouldBeDisclosed must be a boolean or null.');
        }
        $db->prepare('INSERT INTO content_overview(content_item_id,content_type,disclosure_type,configuration_ref,is_disclosed,added_order) VALUES(:id,:type,:disclosure,:configuration,:disclosed,:ordinal) ON CONFLICT(content_item_id) DO UPDATE SET content_type=excluded.content_type,disclosure_type=excluded.disclosure_type,configuration_ref=excluded.configuration_ref,is_disclosed=excluded.is_disclosed')
            ->execute(['id' => $row,'type' => JsonBoundary::string($item, 'contentType'),'disclosure' => JsonBoundary::optionalString($item, 'disclosureType'),'configuration' => $configuration,'disclosed' => $disclosed === null ? null : (int)$disclosed,'ordinal' => $row]);
        $db->prepare('DELETE FROM content_item_issues WHERE content_item_id=:id')->execute(['id' => $row]);
        if (property_exists($item, 'issues')) {
            foreach (JsonBoundary::list($item, 'issues') as $index => $issue) {
                $db->prepare('INSERT INTO content_item_issues(content_item_id,ordinal,json_value) VALUES(:id,:ordinal,:json)')
                    ->execute(['id' => $row,'ordinal' => $index,'json' => JsonBoundary::encode(JsonBoundary::object($issue, 'issue'))]);
            }
        }
    }

    private function deleteContent(PDO $db, \stdClass $data): void
    {
        $db->prepare('DELETE FROM content_items WHERE content_id=:id AND page_id IN(SELECT id FROM pages WHERE page_url=:url)')
            ->execute(['id' => JsonBoundary::string($data, 'contentId'),'url' => JsonBoundary::string($data, 'pageUrl')]);
        $db->exec('DELETE FROM pages WHERE id NOT IN (SELECT DISTINCT page_id FROM content_items)');
    }

    private function upsertEmbeddedMaps(PDO $db, \stdClass $data): void
    {
        foreach (['textTemplates' => 'text_templates','placements' => 'placements','configurations' => 'configurations'] as $field => $table) {
            if (!property_exists($data, $field)) {
                continue;
            }
            $items = JsonBoundary::object($data->{$field}, $field);
            foreach (get_object_vars($items) as $ref => $raw) {
                $this->upsertDictionary($db, $table, $ref, JsonBoundary::object($raw, $field));
            }
        }
    }

    private function channelUpsert(\stdClass $data): void
    {
        $displayName = JsonBoundary::string($data, 'displayName');
        $current = $this->settings->value('channelDetails');
        $paths = $current instanceof \stdClass ? ($current->paths ?? new \stdClass()) : new \stdClass();
        $this->settings->put('channelDetails', ['displayName' => $displayName,'paths' => $paths]);
        $mode = JsonBoundary::optionalString($data, 'visitorPreferredDisclosureLanguageMode');
        $language = JsonBoundary::optionalString($data, 'visitorFallbackDisclosureLanguageBcp47');
        if ($mode !== null && $language !== null && $mode !== '' && $language !== '') {
            $this->settings->put('visitorLanguage', ['preferredMode' => $mode,'fallbackLanguageBcp47' => $language,'hasBeenSynced' => true]);
        }
    }

    private function ref(\stdClass $data): ?string
    {
        foreach (['configurationRef','placementRef','textTemplateRef','contentId','channelPublicId'] as $field) {
            if (property_exists($data, $field) && is_string($data->{$field}) && trim($data->{$field}) !== '') {
                return trim($data->{$field});
            }
        }
        if (property_exists($data, 'content') && $data->content instanceof \stdClass) {
            return JsonBoundary::optionalString($data->content, 'contentId');
        }
        return null;
    }

    private function record(string $instruction, ?string $ref, bool $success, ?string $message): void
    {
        $this->database->pdo()->prepare('INSERT INTO push_received_log(received_at,instruction,ref,success,error_message) VALUES(:time,:instruction,:ref,:success,:message)')
            ->execute(['time' => gmdate('c'),'instruction' => $instruction,'ref' => $ref,'success' => (int)$success,'message' => $message]);
        $this->settings->put('lastPushAttemptAt', gmdate('c'));
        $this->settings->put('lastPushAttemptStatus', $success ? 'SUCCESS' : 'FAILURE');
        $this->settings->put('lastPushAttemptMessage', $message);
    }

    public function logs(int $page, int $size): array
    {
        if ($page < 1 || $size < 1 || $size > 200) {
            throw new PluginFailure('veratag_pagination_invalid', 'Invalid log page or size.');
        }
        $db = $this->database->pdo();
        $total = (int)$db->query('SELECT COUNT(*) FROM push_received_log')->fetchColumn();
        $query = $db->prepare('SELECT id,received_at,instruction,ref,success,error_message FROM push_received_log ORDER BY id DESC LIMIT :count OFFSET :offset');
        $query->bindValue(':count', $size, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $size, PDO::PARAM_INT);
        $query->execute();
        $rows = [];
        foreach ($query->fetchAll() as $row) {
            if (!is_array($row)) {
                throw new PluginFailure('veratag_database_row_invalid', 'Invalid push log row.', 500);
            }
            $rows[] = ['id' => $row['id'],'receivedAt' => $row['received_at'],'instruction' => $row['instruction'],'ref' => $row['ref'],'appliedSuccessfully' => $row['success'] === 1,'errorMessage' => $row['error_message']];
        }
        $pages = (int)ceil($total / $size);
        return ['content' => $rows,'totalPages' => $pages,'totalElements' => $total,'pageNumber' => $page - 1,'pageSize' => $size,'first' => $page === 1,'last' => $page >= $pages,'numberOfElements' => count($rows),'empty' => count($rows) === 0];
    }
}
