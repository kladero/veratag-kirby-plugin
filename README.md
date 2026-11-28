<div align="center">
  <a href="https://vera-tag.com">
    <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="250">
  </a>

  <h1>AI content disclosures, seamlessly connected to Kirby.</h1>

  <p>
    The official <strong>vera[tag] Kirby plugin</strong> by <strong>Kladero GmbH</strong>.<br>
    Synchronize disclosure data from vera[tag], manage your integration in the Kirby Panel,
    and deliver language-aware AI content disclosures to your visitors.
  </p>

  <p>
    <a href="https://vera-tag.com"><strong>Explore vera[tag]</strong></a>
    &nbsp;·&nbsp;
    <a href="#getting-started"><strong>Get started</strong></a>
    &nbsp;·&nbsp;
    <a href="#build-from-source"><strong>Build from source</strong></a>
    &nbsp;·&nbsp;
    <a href="#how-it-works"><strong>How it works</strong></a>
  </p>

  <p>
    <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-0066FF?style=flat-square">
    <img alt="Kirby 5.6.2" src="https://img.shields.io/badge/Kirby-5.6.2-000000?style=flat-square&logo=kirby&logoColor=white">
    <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
    <img alt="License GPL version 2 or later" src="https://img.shields.io/badge/license-GPLv2%2B-002255?style=flat-square">
    <img alt="Source available" src="https://img.shields.io/badge/source-available-10B981?style=flat-square">
  </p>
</div>

![vera[tag] for Kirby — product overview](docs/images/veratag-kirby-banner.png)

> **Disclosure data belongs in one place.** Manage your AI content disclosures in the vera[tag] platform; let the Kirby plugin take care of synchronization and delivery on your site.

---

## At a glance

| Capability | Description |
| :-- | :-- |
| **Centralized disclosure management** | Connect a Kirby site to its corresponding vera[tag] channel. |
| **Automatic synchronization** | Fetch current disclosure data every 45 minutes with a small cron job. |
| **Optional push updates** | Receive authenticated changes from vera[tag] without waiting for the next scheduled pull. |
| **Language-aware delivery** | Use the site's language or the visitor's preferred languages, according to the configured mode and available disclosure translations. |
| **Content visibility** | Review synchronized content, disclosure-related issues and render-script status. |
| **Native Panel area** | A **vera[tag]** entry in the Panel sidebar with its own tabs and setup checklist. |

### Explore the admin experience

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/kirby-general.png" alt="vera[tag] General tab showing the channel and connection overview" width="100%"><br>
      <strong>01 — General</strong><br>
      <sub>Connection overview, channel information, and synchronization status.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/kirby-content.png" alt="vera[tag] Content tab with synchronized content and disclosure information" width="100%"><br>
      <strong>02 — Content</strong><br>
      <sub>Content overview, disclosure status, and render-script information.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/kirby-synchronization.png" alt="vera[tag] Synchronization tab showing pull and push activity" width="100%"><br>
      <strong>03 — Synchronization</strong><br>
      <sub>Latest pull and push activity, with status and diagnostics.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/kirby-settings.png" alt="vera[tag] Settings tab with plugin configuration" width="100%"><br>
      <strong>04 — Settings</strong><br>
      <sub>API connection, domain verification, optional push, language preferences, and plugin setup status.</sub>
    </td>
  </tr>
</table>

---

## Getting started

### Requirements

| For a Kirby installation | Requirement |
| :-- | :-- |
| **Kirby** | **5.6.2** (exactly this version), installed with Composer |
| **PHP** | **8.4** (the plugin declares `>=8.4.0 <8.5.0`) with the `curl`, `json`, `pdo` and `pdo_sqlite` extensions |
| **Server** | A working HTTPS site, outbound HTTPS, shell access for installation and a cron job |
| **Panel** | A Kirby **admin** account; other roles do not see the plugin |
| **vera[tag]** | A vera[tag] account, a Kirby-enabled channel, and an API key |
| **Channel verification** | Follow the domain-verification instructions in the vera[tag] platform |

### 1. Install the plugin

Install with Composer, from your Kirby project root:

```bash
composer config repositories.veratag vcs https://github.com/kladero/veratag-kirby-plugin
composer require kladero/veratag-kirby-plugin:^1.0
```

Kirby's Composer installer places the plugin in `site/plugins/veratag`, and Composer registers its classes. There is no activation step.

> **Note:** Copying the folder into `site/plugins` by hand is not enough. The plugin's classes are loaded through Composer's autoloader.

### 2. Prepare the server (one-time)

The plugin cannot change cron, web-server or cache configuration itself:

| Step | Automatic? | What to do |
| :-- | :-- | :-- |
| Private storage | **Finish setup** | `storage/veratag/` is created in your Kirby storage directory. Select **Recheck Kirby setup** under **Settings** to create it. |
| Scheduled synchronization | **Manual** | Add the cron entry below. |
| `Authorization` header for push | **Manual** | Only needed for push. See [step 4](#4-choose-your-synchronization-setup). |
| HTML caching | **Manual** | Do not serve disclosed pages from a cache that ignores updates or the visitor's language. |

Run the job every five minutes, as the web server user, with PHP 8.4. Its argument is your Kirby storage directory (`site/storage` by default):

```cron
*/5 * * * * cd /path/to/your/project && php site/plugins/veratag/bin/veratag-tick.php /path/to/your/project/site/storage
```

The job pulls only when a pull is due. The **Kirby plugin setup** section in **Settings** shows whether it ran within the last ten minutes and whether the private storage is writable.

### 3. Connect your vera[tag] channel

1. Open **vera[tag]** in the Panel sidebar.
2. Follow the connection instructions in the [vera[tag] platform](https://vera-tag.com) to obtain the API key for your channel.
3. Complete domain verification under **Settings** as instructed by the platform. The plugin serves the verification resource at `/.well-known/veratag-verify-<token>.txt`.
4. Save the API key under **Settings**. Saving the key starts the first pull synchronization.
5. Check **General** or **Synchronization** to confirm that the first pull succeeded.

### 4. Choose your synchronization setup

**Pull synchronization is the standard connection mechanism.** It runs when you save the API key, when you start it manually in the Panel, and every 45 minutes through the cron job.

For more immediate updates, you can **optionally configure push synchronization** in Settings. When it is enabled and configured, the platform sends authenticated updates to `POST /veratag/v1/push-api/receive`. This endpoint must be reachable from the platform, without redirects.

<details>
<summary><strong>Push returns 401 Unauthorized? The <code>Authorization</code> header must reach PHP</strong></summary>

The platform authenticates each push with `Authorization: Bearer <secret>`. Some web-server, proxy and CGI/FastCGI setups drop this header, and the receiver then answers `401 veratag_push_api_unauthorized`. For Apache, one of the following in the virtual host or `.htaccess` forwards it:

```apache
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

or

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

Behind a reverse proxy, make sure the proxy passes the header on unchanged.

</details>

### 5. Choose the disclosure language

After the first successful synchronization, **Settings** offers the visitor disclosure language:

- **Visitor-preferred:** follow the languages of the visitor's browser.
- **Site-preferred:** use the current language of your Kirby site.

In both cases the configured fallback language is used when no suitable translation is available. A disclosure is shown only when its texts are complete in one of these languages.

### 6. Review the result

Use the **Content** tab to review synchronized content and disclosure state. On your site, the plugin supplies the disclosure data registered for that page's address, and the vera[tag] render script draws the disclosures for visitors. If nothing appears, check on the **Content** tab that the page URL matches and that the render script was fetched successfully.

![Example of a vera[tag] disclosure displayed on a Kirby site](docs/images/kirby-frontend.png)

---

## How it works

The Kirby plugin connects your site to the matching vera[tag] channel. Disclosure information is managed in the vera[tag] platform, synchronized into Kirby, and used to render the relevant disclosures for visitors.

```mermaid
flowchart TD
    A["vera[tag] platform<br/>Channel & disclosure configuration"]
    B["Scheduled pull<br/>Kirby → vera[tag]"]
    C["Optional authenticated push<br/>vera[tag] → Kirby"]
    D["Kirby plugin<br/>Local disclosure storage"]
    E["Page request<br/>Match content & language"]
    F["Frontend renderer<br/>Visitor-facing disclosures"]

    A --> B
    A --> C
    B --> D
    C --> D
    D --> E
    E --> F

    classDef platform fill:#002255,color:#fff,stroke:#002255;
    classDef process fill:#F0F6FF,color:#002255,stroke:#99C2FF;
    classDef output fill:#0066FF,color:#fff,stroke:#0066FF;
    class A platform;
    class B,C,D,E process;
    class F output;
```

**Behind the scenes:**

1. **Connect** — An administrator saves the channel API key and configures domain verification.
2. **Synchronize** — The cron job periodically fetches disclosure data; an optional authenticated push endpoint accepts platform-originated changes.
3. **Store** — The plugin keeps disclosure and synchronization records in its own SQLite database, `veratag/state.sqlite` in your Kirby storage directory.
4. **Resolve** — While Kirby renders a page, a `page.render:after` hook selects the disclosure data for that address and determines the language according to the configured mode.
5. **Render** — The plugin serves the render script from your own origin, adds the disclosure data to `<head>` and the script before `</body>`.

Only pages with matching disclosures and a complete HTML document (`</head>` and `</body>`) are changed.

**Disconnecting** under **Settings** asks the platform to remove the push configuration, then deletes the locally stored disclosures, credentials, verification token and render scripts. If the platform cannot confirm the removal, the Panel tells you. Disconnect **before** removing the plugin: `composer remove` does not delete the `veratag` storage directory.

For further implementation detail, inspect [`src/php/Domain/`](src/php/Domain/) and [`src/php/Infrastructure/`](src/php/Infrastructure/).

---

## Built for transparency

This repository contains the **readable PHP implementation**, the **React/TypeScript admin UI source**, the **public release builder**, and a **version-locked npm dependency graph**.

| What you can inspect | Where |
| :-- | :-- |
| Routes, Panel area and page hook | [`index.php`](index.php) |
| Panel view | [`index.js`](index.js) |
| Admin API, synchronization, push receiver and page delivery | [`src/php/Domain/`](src/php/Domain/) |
| Request boundaries and wiring | [`src/php/Bootstrap/`](src/php/Bootstrap/) |
| Storage, database and communication with vera[tag] | [`src/php/Infrastructure/`](src/php/Infrastructure/) |
| Scheduled job | [`bin/veratag-tick.php`](bin/veratag-tick.php) |
| React admin UI and styles | [`src/ui/admin/`](src/ui/admin/) |
| Public, standalone ZIP builder | [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs) |
| Third-party dependencies and licenses | [`package-lock.json`](package-lock.json) · [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) |

### Security and service boundaries

- The plugin communicates with the vera[tag] backend over **HTTPS** with certificate verification, at an address fixed when the release is built, and does not follow redirects.
- The API key and the push credential are stored in the plugin's SQLite database, **not encrypted**. Keep the Kirby storage directory outside the web root and restrict access to it and to its backups.
- Panel requests require a signed-in Kirby **administrator**; changes also require Kirby's CSRF token. The push receiver uses a separate credential check and an explicit enable switch.
- The plugin can serve a **publicly reachable verification file** so the platform can verify continued site control.
- Render scripts are stored in the private storage directory and served from your own origin through a dedicated route.
- An active connection requires the external vera[tag] service. It is **not** a standalone disclosure-management platform.

> **Handling credentials:** Never put real API keys, push secrets, verification tokens, or personal information in screenshots, GitHub issues, pull requests, or example configuration files.

Before deploying, also review the applicable vera[tag] service terms and privacy documentation provided by Kladero GmbH.

---

## Build from source

Want to verify the public source or create your own ZIP? The repository includes everything needed for the **public release build**.

### Prerequisites

- **Node.js 22.12 or newer**, with npm
- An internet connection for the initial npm dependency installation

The ZIP build itself needs neither Composer nor PHP.

### Build commands

```bash
# Install the exact dependencies from package-lock.json
npm ci

# Optional: lint the React/TypeScript admin UI
npm run lint:ui

# Compile the admin UI and create the ZIP
npm run zip:release
```

**Output**

```text
dist/
└── veratag-kirby-plugin-<version>.zip
```

<details>
<summary><strong>What's inside the generated ZIP?</strong></summary>

```text
veratag/
├── composer.json        # Composer package kladero/veratag-kirby-plugin
├── index.php            # Plugin registration
├── index.js             # Panel view
├── bin/                 # Scheduled job
├── src/php/             # PHP implementation
├── assets/              # Compiled admin UI, icons, fonts and logos
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

The ZIP is the plugin folder as a Composer package. As above, it has to be installed through Composer, for example as a [path repository](https://getcomposer.org/doc/05-repositories.md#path).

</details>

<details>
<summary><strong>How reproducible is the release build?</strong></summary>

- `npm ci` installs dependency versions locked in `package-lock.json`.
- The Node.js ZIP writer uses a fixed entry order and fixed timestamps.
- Vite output can still vary with the Node/npm version, operating system, or toolchain environment. Match the original build environment when comparing release hashes.

</details>

### Repository map

```text
.
├── assets/                      # Brand assets, icons, fonts + compiled admin UI
├── bin/                         # Scheduled job
├── docs/                        # Changelog and README images
├── scripts/                     # Standalone public release builder
├── src/
│   ├── php/                     # Plugin implementation (PHP)
│   └── ui/admin/                # React + TypeScript + Vite
├── composer.json                # Composer package definition
├── index.js                     # Panel view
├── index.php                    # Plugin registration
├── package.json                 # Build scripts and plugin version
├── package-lock.json            # Locked npm dependency graph
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

---

## FAQ

<details>
<summary><strong>Is a vera[tag] account required?</strong></summary>

Yes. The plugin connects a Kirby site to a channel on the external vera[tag] platform. You need the relevant channel and API key to synchronize disclosures.

</details>

<details>
<summary><strong>Do I need to enable push synchronization?</strong></summary>

No. Pull synchronization runs independently. Push synchronization is an optional mechanism for receiving platform changes more directly.

</details>

<details>
<summary><strong>Do disclosures update automatically?</strong></summary>

Yes, once the cron job is in place. It pulls the disclosures every 45 minutes. Push updates arrive without it, once push is enabled and configured.

</details>

<details>
<summary><strong>Does my Kirby server need Node.js?</strong></summary>

No. The admin UI ships already compiled. Node.js is only needed to rebuild it from source.

</details>

<details>
<summary><strong>Does the plugin change my content files?</strong></summary>

No. It adds disclosure data and the render script to the delivered HTML; your content is not modified.

</details>

<details>
<summary><strong>The vera[tag] entry is missing in the Panel. Why?</strong></summary>

Only Kirby administrators see it. If you are one, check that the plugin was installed with Composer and is located in `site/plugins/veratag`.

</details>

<details>
<summary><strong>Does it work with other Kirby versions?</strong></summary>

No. Version 1.0.0 requires Kirby 5.6.2 and PHP 8.4.

</details>

<details>
<summary><strong>What happens if my plugin version is no longer supported?</strong></summary>

The admin UI checks compatibility with the vera[tag] backend. When the backend reports an unsupported version, the plugin shows an update-required screen instead of the normal pages.

</details>

---

## Contributing and reporting issues

Source transparency is an important part of vera[tag]. You can inspect the implementation, reproduce the release build, and use this repository to discuss code-level issues or potential improvements. Please [open an issue](https://github.com/kladero/veratag-kirby-plugin/issues) for bug reports. See [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for release notes.

For a useful report, include your Kirby and PHP versions, the vera[tag] plugin version, the affected screen or feature, and steps to reproduce the problem. **Redact all credentials and personal data.**

**Security issues:** Please report suspected vulnerabilities privately to Kladero GmbH through the [official company website](https://kladero.com), rather than publicly disclosing exploit details in an issue.

## Licensing and trademarks

The Kirby plugin is published under the **GNU General Public License, version 2 or later**. See [`LICENSE`](LICENSE) for the complete license text. Kirby itself is a separate product with its own license.

Additional details:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) lists relevant third-party components and their licenses.
- [`TRADEMARKS.md`](TRADEMARKS.md) explains the trademark and branding status of **vera[tag]** and **Kladero**.
- The plugin is an integration with the separately operated vera[tag] service. Publishing the plugin source does not mean that the service itself is part of this repository.

---

<div align="center">
  <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="155">
  <p><strong>Content transparency, connected.</strong></p>
  <p>
    Developed and maintained by <a href="https://kladero.com"><strong>Kladero GmbH</strong></a>.<br>
    <a href="https://vera-tag.com">vera-tag.com</a>
  </p>
</div>
