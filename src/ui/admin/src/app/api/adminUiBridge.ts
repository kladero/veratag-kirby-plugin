import { loadVeratagAdminConfig } from '../config/loadVeratagAdminConfig'

/** Follows the backend's ChannelVisitorDisclosureLanguageModeKey unique_name values exactly. */
export type ChannelVisitorDisclosureLanguageMode = 'visitor_preferred' | 'server_preferred'

/** Follows the backend's LanguageKey enum's bcp47 values exactly. */
export type SupportedDisclosureLanguage =
  | 'bg'
  | 'hr'
  | 'cs'
  | 'da'
  | 'nl'
  | 'en'
  | 'et'
  | 'fi'
  | 'fr'
  | 'de'
  | 'el'
  | 'hu'
  | 'ga'
  | 'it'
  | 'lv'
  | 'lt'
  | 'mt'
  | 'pl'
  | 'pt'
  | 'ro'
  | 'sk'
  | 'sl'
  | 'es'
  | 'sv'

export const SUPPORTED_DISCLOSURE_LANGUAGES: readonly SupportedDisclosureLanguage[] = [
  'bg',
  'hr',
  'cs',
  'da',
  'nl',
  'en',
  'et',
  'fi',
  'fr',
  'de',
  'el',
  'hu',
  'ga',
  'it',
  'lv',
  'lt',
  'mt',
  'pl',
  'pt',
  'ro',
  'sk',
  'sl',
  'es',
  'sv',
]

/**
 * The backend-ground-truth visitor disclosure language settings for this
 * channel, synced via /pull-synchronization. `hasBeenSynced` is false only before
 * the very first successful sync has ever populated these — the admin UI
 * must not show the editable section until this is true, since there is no
 * meaningful local default to show or edit before then.
 */
export type ChannelVisitorDisclosureLanguageSettings = {
  preferredMode: ChannelVisitorDisclosureLanguageMode | ''
  fallbackLanguageBcp47: SupportedDisclosureLanguage | ''
  hasBeenSynced: boolean
}

type SettingsResponse = {
  apiKey: string
  channelDashboardUrl: string
  channelDisplayName: string
  channelVisitorDisclosureLanguageSettings: ChannelVisitorDisclosureLanguageSettings
  compatibility: CompatibilityStatus
  hasConnectedSuccessfullyAtLeastOnce: boolean
  /** Setup checklist from hosts that need one-time setup; absent on hosts that do not. */
  hostSetup?: HostSetupStatus
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  veratagDashboardBaseUrl: string
}

/** Whether this plugin's own release is still accepted by the backend — see CompatibilityCheckApiService. */
export type CompatibilityStatus = {
  status: 'ok' | 'update_required' | 'disabled'
  message: string | null
}


type VerificationFileState = { exists: boolean; token: string; url: string }

export type HostSetupCheck = {
  id: string
  label: string
  state: 'ok' | 'warning' | 'action_required'
  detail: string
}

/** Host-provided setup checklist. The host words every string; the UI only renders them. */
export type HostSetupStatus = {
  title: string
  checks: HostSetupCheck[]
  actionLabel: string
  actionRequired: boolean
}

type PullSynchronizationAttemptStatus = {
  httpResponseCode: number
  httpStatusText: string
  message: string
  ok: boolean
  receivedDisclosureEntryCount: number | null
  statusSource: 'local-plugin' | 'remote-backend-response' | 'remote-http-protocol'
  updated_at: string
}

const EMPTY_PULL_SYNCHRONIZATION_STATUS: PullSynchronizationAttemptStatus = {
  httpResponseCode: 0,
  httpStatusText: '',
  message: '',
  ok: false,
  receivedDisclosureEntryCount: null,
  statusSource: 'local-plugin',
  updated_at: '',
}

type PullSynchronizationStatusResponse = {
  entryCount: number | null
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  nextPullSynchronizationAt: string | null
  storedContentCount: number
  storedContentSynchronizedAt: string | null
}

type PullSynchronizationRunResponse = PullSynchronizationStatusResponse & {
  batchId: number | null
  message: string
  ok: boolean
}

type SettingsUpdatePayload = {
  apiKey?: string
}

type RawRenderScriptStatus = {
  fileName: string
  requiredVersion: string
  cachedVersion: string | null
  lastFetchOk: boolean
  lastFetchErrorMessage: string | null
  lastFetchAt: string | null
}

type RenderScriptSyncStatusResponse = {
  ok: boolean
  message: string
  statuses: RawRenderScriptStatus[]
}

type RawIssue = {
  id: number | null
  reason: string
  impact: string
  message: string
  detectedAt: string | null
}

type RawEmbeddedPushApiStatus = {
  configured: boolean
  enabled: boolean
  hasSecret: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: string | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
}

type RawConfigurationEntry = {
  name: string
  issues: RawIssue[]
  placementRefs: string[]
  slots: Record<string, Record<string, { templateRef: string } | { custom: string }>>
}

type RawPlacementEntry = {
  name: string
  issues: RawIssue[]
  schema: { schemaName: string; schemaVersion: string }
  renderScript: { fileName: string; scriptReleaseVersion: string }
  rawParams: unknown
  slotBindings: Record<string, string>
}

type RawTextTemplateEntry = {
  name: string
  issues: RawIssue[]
  texts: Record<string, string>
}

type RawContentItem = {
  contentId: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  shouldBeDisclosed: boolean | null
  issues: RawIssue[]
}

type RawPage = { pageUrl: string; content: RawContentItem[] }

export type ContentOverviewIssue = RawIssue

export type ContentOverviewItem = {
  id: string
  pageUrl: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  configurationName: string | null
  isDisclosed: boolean | null
  issues: ContentOverviewIssue[]
}

export type ContentOverviewPage = {
  content: ContentOverviewItem[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

export type ContentOverviewPageUrlOption = { pageUrl: string; contentCount: number }

export type ContentOverviewSortField =
  | 'ADDED_ORDER'
  | 'CONTENT_TYPE'
  | 'DISCLOSURE_TYPE'
  | 'PAGE_URL'
export type ContentOverviewSortDirection = 'asc' | 'desc'

export type ContentOverviewQuery = {
  searchText: string
  contentTypes: readonly string[]
  disclosureTypes: readonly string[]
  pageUrls: readonly string[]
  isDisclosed: boolean | null
  issueImpacts: readonly string[]
  sortBy: ContentOverviewSortField | null
  sortDir: ContentOverviewSortDirection
  pageNumber: number
  pageSize: number
}

/** Follows the backend's CmsPluginChannelPathsDto — every value is a path relative to veratagDashboardBaseUrl. */
type RawChannelPaths = {
  channelDashboardPath: string
  channelDisclosureConfigurationsPath: string
  channelDisclosureTextTemplatesPath: string
  channelDisclosurePlacementsPath: string
  channelContentManagementPath: string
  channelSettingsPath: string
}

type RawDisclosuresResponse = {
  channelDetails: {
    displayName: string | null
    paths: RawChannelPaths
    pushApiStatus: RawEmbeddedPushApiStatus | null
  }
  configurations: Record<string, RawConfigurationEntry>
  placements: Record<string, RawPlacementEntry>
  textTemplates: Record<string, RawTextTemplateEntry>
  pages: RawPage[]
}

type PushApiStatus = {
  configured: boolean
  enabled: boolean
  endpointUrl: string | null
  hasCredential: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: 'SUCCESS' | 'FAILURE' | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
  /** The Kirby plugin route pushes are received at (see PushApiReceivingRouteRegistrar) — always present, independent of `configured`/`endpointUrl`. */
  receivingUrl: string
}

type PushReceivedLogEntry = {
  id: number
  receivedAt: string
  instruction: string
  ref: string | null
  appliedSuccessfully: boolean
  errorMessage: string | null
}

export type PushReceivedLogPage = {
  content: PushReceivedLogEntry[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

const EMPTY_PUSH_API_STATUS: PushApiStatus = {
  configured: false,
  enabled: false,
  endpointUrl: null,
  hasCredential: false,
  secretStub: null,
  lastPushAttemptAt: null,
  lastPushAttemptStatus: null,
  lastPushAttemptStatusMessage: null,
  lastSuccessfulPushAt: null,
  lastSuccessfulPushMessage: null,
  receivingUrl: '',
}

function dispatchSettingsUpdatedEvent(settings: SettingsResponse): void {
  window.dispatchEvent(
    new CustomEvent<SettingsResponse>('veratag:settings-updated', { detail: settings }),
  )
}

/** A malformed response is a protocol error, not a value with invented defaults. */
export class AdminApiError extends Error {
  readonly status: number

  constructor(message: string, status: number) {
    super(message)
    this.name = 'AdminApiError'
    this.status = status
  }
}

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function object(value: unknown, where: string): Record<string, unknown> {
  if (!isObject(value)) throw new AdminApiError(`Invalid ${where}: expected JSON object`, 502)
  return value
}

function text(value: unknown, where: string): string {
  if (typeof value !== 'string') throw new AdminApiError(`Invalid ${where}: expected string`, 502)
  return value
}

function bool(value: unknown, where: string): boolean {
  if (typeof value !== 'boolean') throw new AdminApiError(`Invalid ${where}: expected boolean`, 502)
  return value
}

function integer(value: unknown, where: string): number {
  if (typeof value !== 'number' || !Number.isSafeInteger(value)) {
    throw new AdminApiError(`Invalid ${where}: expected integer`, 502)
  }
  return value
}

function nullable<T>(
  value: unknown,
  where: string,
  decode: (value: unknown, where: string) => T,
): T | null {
  return value === null ? null : decode(value, where)
}

function entries<T>(
  value: unknown,
  where: string,
  decode: (value: unknown, where: string) => T,
): T[] {
  if (!Array.isArray(value)) throw new AdminApiError(`Invalid ${where}: expected array`, 502)
  return value.map((item, index) => decode(item, `${where}[${index}]`))
}

function dictionary<T>(
  value: unknown,
  where: string,
  decode: (value: unknown, where: string) => T,
): Record<string, T> {
  const input = object(value, where)
  const mapped: Record<string, T> = {}
  for (const [key, item] of Object.entries(input)) {
    mapped[key] = decode(item, `${where}.${key}`)
  }
  return mapped
}

function choice<const T extends string>(value: unknown, where: string, choices: readonly T[]): T {
  if (typeof value !== 'string') throw new AdminApiError(`Invalid ${where}: expected enum`, 502)
  for (const item of choices) if (item === value) return item
  throw new AdminApiError(`Invalid ${where}: unsupported enum ${value}`, 502)
}

function decodeIssue(value: unknown, where: string): RawIssue {
  const item = object(value, where)
  return {
    id: nullable(item.id, `${where}.id`, integer),
    reason: text(item.reason, `${where}.reason`),
    impact: text(item.impact, `${where}.impact`),
    message: text(item.message, `${where}.message`),
    detectedAt: nullable(item.detectedAt, `${where}.detectedAt`, text),
  }
}

function decodeLanguage(value: unknown): ChannelVisitorDisclosureLanguageSettings {
  const item = object(value, 'language')
  const language = item.fallbackLanguageBcp47
  const mode = item.preferredMode
  return {
    preferredMode: choice(mode, 'preferredMode', ['', 'visitor_preferred', 'server_preferred']),
    fallbackLanguageBcp47: choice(language, 'fallbackLanguageBcp47', [
      '',
      ...SUPPORTED_DISCLOSURE_LANGUAGES,
    ]),
    hasBeenSynced: bool(item.hasBeenSynced, 'hasBeenSynced'),
  }
}

function decodeHostSetup(value: unknown): HostSetupStatus {
  const item = object(value, 'hostSetup')
  return {
    title: text(item.title, 'hostSetup.title'),
    actionLabel: text(item.actionLabel, 'hostSetup.actionLabel'),
    actionRequired: bool(item.actionRequired, 'hostSetup.actionRequired'),
    checks: entries(item.checks, 'hostSetup.checks', (value, label): HostSetupCheck => {
      const row = object(value, label)
      return {
        id: text(row.id, `${label}.id`),
        label: text(row.label, `${label}.label`),
        state: choice(row.state, `${label}.state`, ['ok', 'warning', 'action_required']),
        detail: text(row.detail, `${label}.detail`),
      }
    }),
  }
}

function decodePullAttempt(value: unknown): PullSynchronizationAttemptStatus {
  const item = object(value, 'pullAttempt')
  return {
    httpResponseCode: integer(item.httpResponseCode, 'httpResponseCode'),
    httpStatusText: text(item.httpStatusText, 'httpStatusText'),
    message: text(item.message, 'message'),
    ok: bool(item.ok, 'ok'),
    receivedDisclosureEntryCount: nullable(
      item.receivedDisclosureEntryCount,
      'receivedDisclosureEntryCount',
      integer,
    ),
    statusSource: choice(item.statusSource, 'statusSource', [
      'local-plugin',
      'remote-backend-response',
      'remote-http-protocol',
    ]),
    updated_at: text(item.updated_at, 'updated_at'),
  }
}

function decodePullStatus(value: unknown): PullSynchronizationStatusResponse {
  const item = object(value, 'pullStatus')
  return {
    entryCount: nullable(item.entryCount, 'entryCount', integer),
    lastPullSynchronizationStatus: decodePullAttempt(item.lastPullSynchronizationStatus),
    nextPullSynchronizationAt: nullable(
      item.nextPullSynchronizationAt,
      'nextPullSynchronizationAt',
      text,
    ),
    storedContentCount: integer(item.storedContentCount, 'storedContentCount'),
    storedContentSynchronizedAt: nullable(
      item.storedContentSynchronizedAt,
      'storedContentSynchronizedAt',
      text,
    ),
  }
}

function decodePullRun(value: unknown): PullSynchronizationRunResponse {
  const item = object(value, 'pullRun')
  return {
    ...decodePullStatus(value),
    batchId: nullable(item.batchId, 'batchId', integer),
    message: text(item.message, 'message'),
    ok: bool(item.ok, 'ok'),
  }
}


function decodeSettings(value: unknown): SettingsResponse {
  const item = object(value, 'settings')
  const compatibility = object(item.compatibility, 'compatibility')
  return {
    apiKey: text(item.apiKey, 'apiKey'),
    channelDashboardUrl: text(item.channelDashboardUrl, 'channelDashboardUrl'),
    channelDisplayName: text(item.channelDisplayName, 'channelDisplayName'),
    channelVisitorDisclosureLanguageSettings: decodeLanguage(
      item.channelVisitorDisclosureLanguageSettings,
    ),
    compatibility: {
      status: choice(compatibility.status, 'compatibility.status', [
        'ok',
        'update_required',
        'disabled',
      ]),
      message: nullable(compatibility.message, 'compatibility.message', text),
    },
    hasConnectedSuccessfullyAtLeastOnce: bool(
      item.hasConnectedSuccessfullyAtLeastOnce,
      'hasConnectedSuccessfullyAtLeastOnce',
    ),
    ...(item.hostSetup === undefined ? {} : { hostSetup: decodeHostSetup(item.hostSetup) }),
    lastPullSynchronizationStatus: decodePullAttempt(item.lastPullSynchronizationStatus),
    veratagDashboardBaseUrl: text(item.veratagDashboardBaseUrl, 'veratagDashboardBaseUrl'),
  }
}

function decodeVerification(value: unknown): { verificationFile: VerificationFileState } {
  const item = object(value, 'verificationFile response')
  const entry = object(item.verificationFile, 'verificationFile')
  return {
    verificationFile: {
      exists: bool(entry.exists, 'verificationFile.exists'),
      token: text(entry.token, 'verificationFile.token'),
      url: text(entry.url, 'verificationFile.url'),
    },
  }
}

function decodeRawIssueList(value: unknown, where: string): RawIssue[] {
  return entries(value, where, decodeIssue)
}

function decodeRawEmbeddedPushApiStatus(value: unknown, where: string): RawEmbeddedPushApiStatus {
  const item = object(value, where)
  return {
    configured: bool(item.configured, `${where}.configured`),
    enabled: bool(item.enabled, `${where}.enabled`),
    hasSecret: bool(item.hasSecret, `${where}.hasSecret`),
    secretStub: nullable(item.secretStub, `${where}.secretStub`, text),
    lastPushAttemptAt: nullable(item.lastPushAttemptAt, `${where}.lastPushAttemptAt`, text),
    lastPushAttemptStatus: nullable(
      item.lastPushAttemptStatus,
      `${where}.lastPushAttemptStatus`,
      text,
    ),
    lastPushAttemptStatusMessage: nullable(
      item.lastPushAttemptStatusMessage,
      `${where}.lastPushAttemptStatusMessage`,
      text,
    ),
    lastSuccessfulPushAt: nullable(
      item.lastSuccessfulPushAt,
      `${where}.lastSuccessfulPushAt`,
      text,
    ),
    lastSuccessfulPushMessage: nullable(
      item.lastSuccessfulPushMessage,
      `${where}.lastSuccessfulPushMessage`,
      text,
    ),
  }
}

function decodeRawDisclosures(value: unknown): RawDisclosuresResponse {
  const item = object(value, 'rawDisclosures')
  const details = object(item.channelDetails, 'channelDetails')
  const paths = object(details.paths, 'channelDetails.paths')
  const channelPaths: RawChannelPaths = {
    channelDashboardPath: text(paths.channelDashboardPath, 'channelDashboardPath'),
    channelDisclosureConfigurationsPath: text(
      paths.channelDisclosureConfigurationsPath,
      'channelDisclosureConfigurationsPath',
    ),
    channelDisclosureTextTemplatesPath: text(
      paths.channelDisclosureTextTemplatesPath,
      'channelDisclosureTextTemplatesPath',
    ),
    channelDisclosurePlacementsPath: text(
      paths.channelDisclosurePlacementsPath,
      'channelDisclosurePlacementsPath',
    ),
    channelContentManagementPath: text(
      paths.channelContentManagementPath,
      'channelContentManagementPath',
    ),
    channelSettingsPath: text(paths.channelSettingsPath, 'channelSettingsPath'),
  }
  return {
    channelDetails: {
      displayName: nullable(details.displayName, 'channelDetails.displayName', text),
      paths: channelPaths,
      pushApiStatus: nullable(
        details.pushApiStatus,
        'channelDetails.pushApiStatus',
        decodeRawEmbeddedPushApiStatus,
      ),
    },
    configurations: dictionary(
      item.configurations,
      'configurations',
      (value, where): RawConfigurationEntry => {
        const row = object(value, where)
        return {
          name: text(row.name, `${where}.name`),
          issues: decodeRawIssueList(row.issues, `${where}.issues`),
          placementRefs: entries(row.placementRefs, `${where}.placementRefs`, text),
          slots: dictionary(row.slots, `${where}.slots`, (slot, label) =>
            dictionary(slot, label, (binding, at) => {
              const parsed = object(binding, at)
              if (typeof parsed.templateRef === 'string') return { templateRef: parsed.templateRef }
              return { custom: text(parsed.custom, `${at}.custom`) }
            }),
          ),
        }
      },
    ),
    placements: dictionary(item.placements, 'placements', (value, where): RawPlacementEntry => {
      const row = object(value, where)
      const schema = object(row.schema, `${where}.schema`)
      const renderer = object(row.renderScript, `${where}.renderScript`)
      return {
        name: text(row.name, `${where}.name`),
        issues: decodeRawIssueList(row.issues, `${where}.issues`),
        schema: {
          schemaName: text(schema.schemaName, 'schemaName'),
          schemaVersion: text(schema.schemaVersion, 'schemaVersion'),
        },
        renderScript: {
          fileName: text(renderer.fileName, 'fileName'),
          scriptReleaseVersion: text(renderer.scriptReleaseVersion, 'scriptReleaseVersion'),
        },
        rawParams: row.rawParams,
        slotBindings: dictionary(row.slotBindings, `${where}.slotBindings`, text),
      }
    }),
    textTemplates: dictionary(
      item.textTemplates,
      'textTemplates',
      (value, where): RawTextTemplateEntry => {
        const row = object(value, where)
        return {
          name: text(row.name, `${where}.name`),
          issues: decodeRawIssueList(row.issues, `${where}.issues`),
          texts: dictionary(row.texts, `${where}.texts`, text),
        }
      },
    ),
    pages: entries(item.pages, 'pages', (value, where): RawPage => {
      const row = object(value, where)
      return {
        pageUrl: text(row.pageUrl, `${where}.pageUrl`),
        content: entries(row.content, `${where}.content`, (value, at): RawContentItem => {
          const entry = object(value, at)
          return {
            contentId: text(entry.contentId, `${at}.contentId`),
            contentType: text(entry.contentType, `${at}.contentType`),
            contentHtmlTag: text(entry.contentHtmlTag, `${at}.contentHtmlTag`),
            contentDisplay: entry.contentDisplay,
            disclosureType: nullable(entry.disclosureType, `${at}.disclosureType`, text),
            configurationRef: nullable(entry.configurationRef, `${at}.configurationRef`, text),
            shouldBeDisclosed: nullable(entry.shouldBeDisclosed, `${at}.shouldBeDisclosed`, bool),
            issues: decodeRawIssueList(entry.issues, `${at}.issues`),
          }
        }),
      }
    }),
  }
}

function decodeContentOverview(value: unknown): ContentOverviewPage {
  const item = object(value, 'contentOverview')
  return {
    content: entries(
      item.content,
      'contentOverview.content',
      (value, where): ContentOverviewItem => {
        const row = object(value, where)
        return {
          id: text(row.id, 'id'),
          pageUrl: text(row.pageUrl, 'pageUrl'),
          contentType: text(row.contentType, 'contentType'),
          contentHtmlTag: text(row.contentHtmlTag, 'contentHtmlTag'),
          contentDisplay: row.contentDisplay,
          disclosureType: nullable(row.disclosureType, 'disclosureType', text),
          configurationRef: nullable(row.configurationRef, 'configurationRef', text),
          configurationName: nullable(row.configurationName, 'configurationName', text),
          isDisclosed: nullable(row.isDisclosed, 'isDisclosed', bool),
          issues: entries(row.issues, 'issues', decodeIssue),
        }
      },
    ),
    totalPages: integer(item.totalPages, 'totalPages'),
    totalElements: integer(item.totalElements, 'totalElements'),
    pageNumber: integer(item.pageNumber, 'pageNumber'),
    pageSize: integer(item.pageSize, 'pageSize'),
    first: bool(item.first, 'first'),
    last: bool(item.last, 'last'),
    numberOfElements: integer(item.numberOfElements, 'numberOfElements'),
    empty: bool(item.empty, 'empty'),
  }
}

function decodePageUrls(value: unknown): { pageUrls: ContentOverviewPageUrlOption[] } {
  const item = object(value, 'pageUrls')
  return {
    pageUrls: entries(item.pageUrls, 'pageUrls', (value, where): ContentOverviewPageUrlOption => {
      const row = object(value, where)
      return {
        pageUrl: text(row.pageUrl, 'pageUrl'),
        contentCount: integer(row.contentCount, 'contentCount'),
      }
    }),
  }
}

function decodeRenderStatus(value: unknown): RenderScriptSyncStatusResponse {
  const item = object(value, 'rendererStatus')
  return {
    ok: bool(item.ok, 'rendererStatus.ok'),
    message: text(item.message, 'rendererStatus.message'),
    statuses: entries(item.statuses, 'statuses', (value, where): RawRenderScriptStatus => {
      const row = object(value, where)
      return {
        fileName: text(row.fileName, 'fileName'),
        requiredVersion: text(row.requiredVersion, 'requiredVersion'),
        cachedVersion: nullable(row.cachedVersion, 'cachedVersion', text),
        lastFetchOk: bool(row.lastFetchOk, 'lastFetchOk'),
        lastFetchErrorMessage: nullable(row.lastFetchErrorMessage, 'lastFetchErrorMessage', text),
        lastFetchAt: nullable(row.lastFetchAt, 'lastFetchAt', text),
      }
    }),
  }
}

function decodePushStatus(value: unknown): PushApiStatus {
  const row = object(value, 'pushStatus')
  return {
    configured: bool(row.configured, 'configured'),
    enabled: bool(row.enabled, 'enabled'),
    endpointUrl: nullable(row.endpointUrl, 'endpointUrl', text),
    hasCredential: bool(row.hasCredential, 'hasCredential'),
    secretStub: nullable(row.secretStub, 'secretStub', text),
    lastPushAttemptAt: nullable(row.lastPushAttemptAt, 'lastPushAttemptAt', text),
    lastPushAttemptStatus: nullable(
      row.lastPushAttemptStatus,
      'lastPushAttemptStatus',
      (value, where) => choice(value, where, ['SUCCESS', 'FAILURE']),
    ),
    lastPushAttemptStatusMessage: nullable(
      row.lastPushAttemptStatusMessage,
      'lastPushAttemptStatusMessage',
      text,
    ),
    lastSuccessfulPushAt: nullable(row.lastSuccessfulPushAt, 'lastSuccessfulPushAt', text),
    lastSuccessfulPushMessage: nullable(
      row.lastSuccessfulPushMessage,
      'lastSuccessfulPushMessage',
      text,
    ),
    receivingUrl: text(row.receivingUrl, 'receivingUrl'),
  }
}

function decodePushLog(value: unknown): PushReceivedLogPage {
  const row = object(value, 'pushLog')
  return {
    content: entries(row.content, 'pushLog.content', (value, where): PushReceivedLogEntry => {
      const entry = object(value, where)
      return {
        id: integer(entry.id, 'id'),
        receivedAt: text(entry.receivedAt, 'receivedAt'),
        instruction: text(entry.instruction, 'instruction'),
        ref: nullable(entry.ref, 'ref', text),
        appliedSuccessfully: bool(entry.appliedSuccessfully, 'appliedSuccessfully'),
        errorMessage: nullable(entry.errorMessage, 'errorMessage', text),
      }
    }),
    totalPages: integer(row.totalPages, 'totalPages'),
    totalElements: integer(row.totalElements, 'totalElements'),
    pageNumber: integer(row.pageNumber, 'pageNumber'),
    pageSize: integer(row.pageSize, 'pageSize'),
    first: bool(row.first, 'first'),
    last: bool(row.last, 'last'),
    numberOfElements: integer(row.numberOfElements, 'numberOfElements'),
    empty: bool(row.empty, 'empty'),
  }
}

function decodeUnregister(value: unknown): UnregisterFromChannelResult {
  const row = object(value, 'unregister')
  return {
    ok: bool(row.ok, 'ok'),
    backendRemovalWarning: nullable(row.backendRemovalWarning, 'backendRemovalWarning', text),
  }
}

async function requestAdminUiBridge<TResponse>(
  path: string,
  decoder: (value: unknown) => TResponse,
  init?: RequestInit,
): Promise<TResponse> {
  const config = loadVeratagAdminConfig()
  const response = await fetch(`${config.restApiBaseUrl}${path}`, {
    ...init,
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      ...config.authHeaders,
      ...(init?.headers ?? {}),
    },
  })
  let responseData: unknown
  try {
    responseData = JSON.parse(await response.text())
  } catch {
    throw new AdminApiError('Invalid JSON from the Kirby admin endpoint.', response.status)
  }
  if (!response.ok) {
    const body = isObject(responseData) ? responseData : {}
    throw new AdminApiError(
      typeof body.message === 'string' ? body.message : 'Kirby admin request failed.',
      response.status,
    )
  }
  return decoder(responseData)
}

export async function loadAdminSettings(): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge('settings', decodeSettings, { method: 'GET' })
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateAdminSettings(
  payload: SettingsUpdatePayload,
): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge('settings', decodeSettings, {
    body: JSON.stringify(payload),
    method: 'POST',
  })
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateVisitorDisclosureLanguageSettings(
  preferredMode: ChannelVisitorDisclosureLanguageMode,
  fallbackLanguageBcp47: SupportedDisclosureLanguage,
): Promise<ChannelVisitorDisclosureLanguageSettings> {
  return requestAdminUiBridge('visitor-disclosure-language-settings', decodeLanguage, {
    body: JSON.stringify({ preferredMode, fallbackLanguageBcp47 }),
    method: 'PUT',
  })
}

/** Runs the host's one-click setup action and returns the refreshed checklist. */
export async function runHostSetup(): Promise<HostSetupStatus> {
  return requestAdminUiBridge('host-setup', decodeHostSetup, {
    body: JSON.stringify({}),
    method: 'POST',
  })
}

export async function loadVerificationFile(): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge('verification-file', decodeVerification, { method: 'GET' })
}
export async function configureVerificationFile(
  verificationFileToken: string,
): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge('verification-file', decodeVerification, {
    body: JSON.stringify({ verificationFileToken }),
    method: 'POST',
  })
}
export async function removeVerificationFile(): Promise<{
  verificationFile: VerificationFileState
}> {
  return requestAdminUiBridge('verification-file', decodeVerification, { method: 'DELETE' })
}

export async function runPullSynchronization(): Promise<PullSynchronizationRunResponse> {
  return requestAdminUiBridge('pull-synchronization/run', decodePullRun, {
    body: JSON.stringify({}),
    method: 'POST',
  })
}
export async function loadPullSynchronizationStatus(): Promise<PullSynchronizationStatusResponse> {
  return requestAdminUiBridge('pull-synchronization/status', decodePullStatus, { method: 'GET' })
}
export async function loadRawDisclosures(): Promise<RawDisclosuresResponse> {
  return requestAdminUiBridge('raw-disclosures', decodeRawDisclosures, { method: 'GET' })
}

function buildContentOverviewQueryString(query: ContentOverviewQuery): string {
  const params = new URLSearchParams()
  if (query.searchText.trim() !== '') params.set('searchText', query.searchText.trim())
  for (const contentType of query.contentTypes) params.append('contentType[]', contentType)
  for (const disclosureType of query.disclosureTypes)
    params.append('disclosureType[]', disclosureType)
  for (const pageUrl of query.pageUrls) params.append('pageUrl[]', pageUrl)
  if (query.isDisclosed !== null) params.set('isDisclosed', String(query.isDisclosed))
  for (const issueImpact of query.issueImpacts) params.append('issueImpact[]', issueImpact)
  if (query.sortBy !== null) {
    params.set('sortBy', query.sortBy)
    params.set('sortDir', query.sortDir)
  }
  params.set('pageNumber', String(query.pageNumber))
  params.set('pageSize', String(query.pageSize))
  return params.toString()
}

export async function loadContentOverviewPage(
  query: ContentOverviewQuery,
): Promise<ContentOverviewPage> {
  return requestAdminUiBridge(
    `content-overview?${buildContentOverviewQueryString(query)}`,
    decodeContentOverview,
    {
      method: 'GET',
    },
  )
}

export async function loadContentOverviewPageUrls(): Promise<{
  pageUrls: ContentOverviewPageUrlOption[]
}> {
  return requestAdminUiBridge('content-overview/page-urls', decodePageUrls, { method: 'GET' })
}

export async function loadRenderScriptSyncStatus(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge('render-script-sync/status', decodeRenderStatus, { method: 'GET' })
}
export async function runRenderScriptSync(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge('render-script-sync/pull', decodeRenderStatus, {
    body: JSON.stringify({}),
    method: 'POST',
  })
}

export async function loadPushApiStatus(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', decodePushStatus, { method: 'GET' })
}
export async function configurePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', decodePushStatus, {
    body: JSON.stringify({}),
    method: 'PUT',
  })
}
export async function setPushApiEnabled(enabled: boolean): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api/enabled', decodePushStatus, {
    body: JSON.stringify({ enabled }),
    method: 'PATCH',
  })
}
export async function removePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', decodePushStatus, { method: 'DELETE' })
}

export type UnregisterFromChannelResult = {
  ok: boolean
  backendRemovalWarning: string | null
}

/**
 * Tells the backend to remove this channel's push API configuration, then
 * resets this plugin's own local state back to exactly how it was on a
 * fresh install — same local reset an authenticated CHANNEL_DELETE push
 * from the backend would trigger. After this resolves, every other
 * settings/status value this admin UI holds is stale and the page should
 * reload or re-fetch everything from scratch.
 */
export async function unregisterFromChannel(): Promise<UnregisterFromChannelResult> {
  return requestAdminUiBridge('unregister-from-channel', decodeUnregister, {
    body: JSON.stringify({}),
    method: 'POST',
  })
}
export async function loadPushReceivedLogPage(
  pageNumber: number,
  pageSize: number,
): Promise<PushReceivedLogPage> {
  return requestAdminUiBridge(
    `push-api/recent?pageNumber=${encodeURIComponent(String(pageNumber))}&pageSize=${encodeURIComponent(String(pageSize))}`,
    decodePushLog,
    { method: 'GET' },
  )
}
export async function loadPushReceivedLog(limit = 50): Promise<PushReceivedLogEntry[]> {
  const page = await loadPushReceivedLogPage(1, limit)
  return page.content
}

export { EMPTY_PUSH_API_STATUS, EMPTY_PULL_SYNCHRONIZATION_STATUS }
export function isSettingsEvent(value: unknown): value is SettingsResponse {
  return (
    isObject(value) &&
    typeof value.channelDashboardUrl === 'string' &&
    isObject(value.compatibility) &&
    ['ok', 'update_required', 'disabled'].includes(String(value.compatibility.status))
  )
}

export type {
  PullSynchronizationStatusResponse,
  PushApiStatus,
  PushReceivedLogEntry,
  RawChannelPaths,
  RawConfigurationEntry,
  RawContentItem,
  RawDisclosuresResponse,
  RawEmbeddedPushApiStatus,
  RawIssue,
  RawPage,
  RawPlacementEntry,
  RawRenderScriptStatus,
  RawTextTemplateEntry,
  RenderScriptSyncStatusResponse,
  SettingsResponse,
  PullSynchronizationRunResponse,
  PullSynchronizationAttemptStatus,
  VerificationFileState,
}
