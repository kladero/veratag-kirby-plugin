import { hostUiText } from '../../../../../config/hostUiText'
import { loadVeratagAdminConfig } from '../../../../../config/loadVeratagAdminConfig'

export function WelcomeToVeratagSection() {
  const config = loadVeratagAdminConfig()
  const username =
    config.currentUserDisplayName.trim() === '' ? 'there' : config.currentUserDisplayName.trim()

  return (
    <section className="veratag-panel">
      <div className="veratag-panel__header">
        <h1 className="veratag-panel__title">Hey {username}, welcome to vera[tag]!</h1>
      </div>

      <div className="veratag-panel__body">
        <p className="veratag-panel__text">{hostUiText['general.welcome']}</p>
        <span className="veratag-stat-list__label">{hostUiText['general.howWorks']}</span>
        <p className="veratag-panel__text">
          {hostUiText['general.howWorksConnect']} {hostUiText['general.howWorksSync']}
        </p>

        <p className="veratag-panel__text">{hostUiText['general.howWorksServe']}</p>
      </div>
    </section>
  )
}
