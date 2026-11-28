export type VeratagAdminPage = 'general' | 'disclosures' | 'synchronization' | 'settings'

export type VeratagAdminConfig = Readonly<{
  currentPage: VeratagAdminPage
  hostDisplayName: string
  hostArtifactKind: string
  userLanguage: string
  currentUserDisplayName: string
  channelDashboardUrl: string
  restApiBaseUrl: string
  authHeaders: Readonly<Record<string, string>>
  assetBaseUrl: string
  iconsBaseUrl: string
  settingsPageUrl: string
  wordmarkUrl: string
  formIcons: Readonly<{
    selectChevron: string
    server: string
    userRound: string
  }>
  statusIcons: Readonly<{
    success: string
    failure: string
  }>
}>

export class AdminBootstrapError extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'AdminBootstrapError'
  }
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function record(value: unknown, field: string): Record<string, unknown> {
  if (!isRecord(value)) throw new AdminBootstrapError(`Invalid Kirby bootstrap object: ${field}`)
  return value
}

function string(source: Record<string, unknown>, field: string): string {
  const value = source[field]
  if (typeof value !== 'string')
    throw new AdminBootstrapError(`Invalid Kirby bootstrap string: ${field}`)
  return value
}

function address(value: string, field: string, mayBeEmpty = false): string {
  if (mayBeEmpty && value === '') return value
  const parsed = new URL(value, window.location.origin)
  if (parsed.origin !== window.location.origin && parsed.protocol !== 'https:') {
    throw new AdminBootstrapError(`External Kirby bootstrap URL is not HTTPS: ${field}`)
  }
  if (!['http:', 'https:'].includes(parsed.protocol)) {
    throw new AdminBootstrapError(`Unsupported Kirby bootstrap URL scheme: ${field}`)
  }
  return value
}

function localAddress(value: string, field: string): string {
  const parsed = new URL(value, window.location.origin)
  if (parsed.origin !== window.location.origin) {
    throw new AdminBootstrapError(`Kirby admin URL must be same-origin: ${field}`)
  }
  return value
}

export function loadVeratagAdminConfig(): VeratagAdminConfig {
  const outer: unknown = Reflect.get(window, 'veratagAdminConfig')
  const value = record(outer, 'veratagAdminConfig')
  const page = value.currentPage
  if (
    page !== 'general' &&
    page !== 'disclosures' &&
    page !== 'synchronization' &&
    page !== 'settings'
  ) {
    throw new AdminBootstrapError('Invalid Kirby admin page identifier')
  }
  const rawHeaders = record(value.authHeaders, 'authHeaders')
  const authHeaders: Record<string, string> = {}
  if (Object.keys(rawHeaders).length === 0)
    throw new AdminBootstrapError('Kirby authHeaders is empty')
  for (const [key, headerValue] of Object.entries(rawHeaders)) {
    if (
      !/^[a-z0-9!#$%&'*+.^_`|~-]+$/i.test(key) ||
      typeof headerValue !== 'string' ||
      headerValue === ''
    ) {
      throw new AdminBootstrapError(`Invalid Kirby authentication header: ${key}`)
    }
    authHeaders[key] = headerValue
  }
  const icons = record(value.formIcons, 'formIcons')
  const statuses = record(value.statusIcons, 'statusIcons')
  const config: VeratagAdminConfig = {
    currentPage: page,
    hostDisplayName: string(value, 'hostDisplayName'),
    hostArtifactKind: string(value, 'hostArtifactKind'),
    userLanguage: string(value, 'userLanguage'),
    currentUserDisplayName: string(value, 'currentUserDisplayName'),
    channelDashboardUrl: address(string(value, 'channelDashboardUrl'), 'channelDashboardUrl', true),
    restApiBaseUrl: localAddress(string(value, 'restApiBaseUrl'), 'restApiBaseUrl'),
    authHeaders,
    assetBaseUrl: localAddress(string(value, 'assetBaseUrl'), 'assetBaseUrl'),
    iconsBaseUrl: localAddress(string(value, 'iconsBaseUrl'), 'iconsBaseUrl'),
    settingsPageUrl: localAddress(string(value, 'settingsPageUrl'), 'settingsPageUrl'),
    wordmarkUrl: localAddress(string(value, 'wordmarkUrl'), 'wordmarkUrl'),
    formIcons: {
      selectChevron: localAddress(string(icons, 'selectChevron'), 'selectChevron'),
      server: localAddress(string(icons, 'server'), 'server'),
      userRound: localAddress(string(icons, 'userRound'), 'userRound'),
    },
    statusIcons: {
      success: localAddress(string(statuses, 'success'), 'success'),
      failure: localAddress(string(statuses, 'failure'), 'failure'),
    },
  }
  if (!config.restApiBaseUrl.endsWith('/')) {
    throw new AdminBootstrapError('Kirby REST API URL must end with a slash')
  }
  return config
}
