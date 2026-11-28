export type HostUiTextKey =
  | 'shell.documentTitle'
  | 'language.serverPreferred'
  | 'language.fallback'
  | 'verification.adminAccess'
  | 'verification.intro'
  | 'verification.automatic'
  | 'verification.retain'
  | 'pull.keyIntro'
  | 'pull.keyRequired'
  | 'pull.keyAfterSave'
  | 'sync.pullDescription'
  | 'sync.pullMissingKey'
  | 'sync.pullNext'
  | 'reset.confirm'
  | 'reset.success'
  | 'reset.remoteWarning'
  | 'reset.failure'
  | 'reset.intro'
  | 'reset.localDeletion'
  | 'reset.freshInstall'
  | 'reset.platformScope'
  | 'reset.reconnect'
  | 'mock.receiveHint'
  | 'sync.pushDescription'
  | 'push.secretDescription'
  | 'push.receivingUrlDescription'
  | 'debug.hostTimeLabel'
  | 'general.setupMissing'
  | 'general.setupInstructions'
  | 'content.itemDescription'
  | 'content.itemCount'
  | 'general.welcome'
  | 'general.howWorks'
  | 'general.howWorksConnect'
  | 'general.howWorksSync'
  | 'general.howWorksServe'
  | 'render.cacheDescription'
  | 'render.cacheItem'
  | 'general.channelDescription'

export const hostUiText: Readonly<Record<HostUiTextKey, string>> = {
  'shell.documentTitle': 'vera[tag] Kirby | Kladero',
  'language.serverPreferred':
    'Site-preferred: Serve AI content disclosures in the current Kirby site language when available.',
  'language.fallback':
    'Use the configured fallback language when disclosure text is not available in the Kirby site’s primary language.',
  'verification.adminAccess':
    'You need administrative access to the Kirby site to complete verification.',
  'verification.intro':
    'To connect this Kirby site to vera[tag], the platform must verify control of its domain.',
  'verification.automatic':
    'The vera[tag] Kirby plugin automatically serves the required file at the verification URL.',
  'verification.retain':
    'Keep administrative access to the Kirby site until verification is complete.',
  'pull.keyIntro':
    'The Pull Synchronization API key identifies a channel and lets the vera[tag] Kirby plugin securely retrieve its data.',
  'pull.keyRequired':
    'Pull synchronization is the standard data retrieval method for the vera[tag] Kirby plugin.',
  'pull.keyAfterSave':
    'After you save the key, the vera[tag] Kirby plugin synchronizes immediately and then regularly.',
  'sync.pullDescription':
    'The vera[tag] Kirby plugin regularly retrieves channel disclosures from vera[tag].',
  'sync.pullMissingKey':
    'Connect the Kirby plugin by configuring its Pull Synchronization API key.',
  'sync.pullNext': 'The vera[tag] Kirby plugin will perform the next pull synchronization at',
  'reset.confirm':
    'Remove the connection, push configuration, and all local disclosures and keys from this Kirby site? This cannot be undone.',
  'reset.success':
    'The vera[tag] Kirby plugin connection and the platform push configuration were removed.',
  'reset.remoteWarning':
    'The vera[tag] Kirby plugin was reset locally, but the platform did not confirm push-configuration removal.',
  'reset.failure': 'Failed to remove the connection from this vera[tag] Kirby plugin.',
  'reset.intro':
    'Remove the connection between this vera[tag] Kirby plugin and the vera[tag] platform.',
  'reset.localDeletion': 'Local disclosure data and API keys on this Kirby site will be deleted.',
  'reset.freshInstall': 'The vera[tag] Kirby plugin will return to its fresh-install state.',
  'reset.platformScope':
    'This only removes the Kirby site connection and its local state; other platform data is retained.',
  'reset.reconnect':
    'To reconnect the vera[tag] Kirby plugin, verify the site and configure the API key again.',
  'mock.receiveHint':
    'Use the Kirby route and bearer authentication for development push requests.',
  'sync.pushDescription':
    'vera[tag] pushes updates to the vera[tag] Kirby plugin, which immediately updates its local database.',
  'push.secretDescription':
    'A Push Synchronization credential is unique to a vera[tag] Kirby plugin installation.',
  'push.receivingUrlDescription':
    'The platform sends authenticated updates to this Kirby site at this receiving URL.',
  'debug.hostTimeLabel': 'Current Kirby Time',
  'general.setupMissing': 'The vera[tag] Kirby plugin has no channel API key yet.',
  'general.setupInstructions': 'Follow the vera[tag] dashboard steps to connect this Kirby site.',
  'content.itemDescription': 'The items below are stored locally by the vera[tag] Kirby plugin.',
  'content.itemCount': 'The local vera[tag] Kirby plugin database currently contains',
  'general.welcome':
    'Welcome aboard! The vera[tag] Kirby plugin connects this Kirby site to vera[tag].',
  'general.howWorks': 'How the vera[tag] Kirby Plugin Works',
  'general.howWorksConnect': 'Connect the vera[tag] Kirby plugin to its channel on the platform.',
  'general.howWorksSync':
    'The vera[tag] Kirby plugin periodically pulls data or receives authenticated push updates.',
  'general.howWorksServe':
    'When someone opens a page, the vera[tag] Kirby plugin serves applicable disclosures.',
  'render.cacheDescription':
    'The vera[tag] Kirby plugin keeps a local cache of the vera[tag] renderer.',
  'render.cacheItem': 'Renderer files are maintained by the vera[tag] Kirby plugin.',
  'general.channelDescription': 'These vera[tag] platform details belong to this Kirby site.',
}
