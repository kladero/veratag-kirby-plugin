<?php

declare(strict_types=1);

namespace VeraTag\Kirby\Domain;

enum PushInstruction: string
{
    case WebContentUpsert = 'WEB_CONTENT_UPSERT';
    case WebContentDelete = 'WEB_CONTENT_DELETE';
    case WebConfigurationUpsert = 'WEB_CONFIGURATION_UPSERT';
    case WebConfigurationDelete = 'WEB_CONFIGURATION_DELETE';
    case WebPlacementUpsert = 'WEB_PLACEMENT_UPSERT';
    case WebPlacementDelete = 'WEB_PLACEMENT_DELETE';
    case WebTextTemplateUpsert = 'WEB_TEXT_TEMPLATE_UPSERT';
    case WebTextTemplateDelete = 'WEB_TEXT_TEMPLATE_DELETE';
    case ChannelUpsert = 'CHANNEL_UPSERT';
    case ChannelDelete = 'CHANNEL_DELETE';
}
