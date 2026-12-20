# TYPO3 Extension `page_password`

![page_password](./Documentation/img/pagepassword.svg)

Protect a page, or a whole page tree, with a shared password. Visitors do not need an account: whoever knows the password gets in.

Useful for client previews, work-in-progress sections, pre-production sites or small private areas, when setting up frontend users and groups would be too much.

## How it works

- Each protected page has its own password. Turn on **Extend to subpages** to protect the pages below it as well.
- Visitors who open a protected page are redirected to the login page of the site. Once they enter the right password, they are sent back to the page and keep access for the rest of their browser session.
- Changing the password, or revoking access from the backend module, makes everybody enter the password again.
- The password is stored as a hash, with the same algorithm as backend passwords. It can be replaced, never displayed.

Unlike the native access restrictions of TYPO3, which rely on frontend users and groups, there are no accounts to create or manage.

## The Page protection module

<!-- ![The Page protection module](Documentation/img/module.png) -->

The **Page protection** module (**Content** in TYPO3 14, **Web** in 12 and 13) is where everything happens:

- **Setup**: create the login page of a site in one click.
- **Overview**: list all protected pages per language, with the subpages they cover and the date of the last password change.
- **Alerts**: spot what keeps pages from being unlocked: a missing, hidden or duplicate login page, or a page without a valid password.
- **Access revocation**: make visitors enter the password again, without changing it.

## Features

**Security**
- Passwords hashed like backend passwords, with a generator in the page properties
- Login attempts limited per IP address (5 attempts in 15 minutes by default)
- No access is granted if the login page is missing or misconfigured: visitors get a "temporarily unavailable" message instead

**Multi-language**
- A translation uses the protection of the original page, or its own password
- Login form and module translated (English, French)

**Login page**
- Logo, highlight color and dark mode, set in the login form
- Can be displayed without the header and footer of the site
- One login page can be shared by several sites

**For integrators and developers**
- Login page chosen automatically or set in the site configuration
- Layout of the standalone login page extendable with TypoScript
- PSR-14 event to grant access by your own rules

## The login page

The login form adapts to your brand. Edit the **Password login form** content element of the login page and open its **Configuration** tab:

- Logo for light and dark mode
- Highlight color for light and dark mode
- Dark mode on or off
- Display without the header and footer of the site

![Configuration of the login form in the backend](Documentation/img/plugin-configuration.png)

![Examples of login pages](Documentation/img/examples.png)

## Compatibility

| page_password | TYPO3               | PHP       |
|---------------|---------------------|-----------|
| 1.5           | 12.4, 13.4 and 14.x | 8.2 – 8.5 |

## Installation

### With Composer

```bash
composer require rovitch/page-password
```

### Without Composer

Install the extension `page_password` from the [TYPO3 Extension Repository](https://extensions.typo3.org/extension/page_password) in the **Extensions** module.

### Then

Update the database, either in the backend under **Maintenance** → **Analyze Database Structure**, or on the command line:

```bash
vendor/bin/typo3 extension:setup
```

> [!IMPORTANT]
> Also apply database changes after each update: a new version may add fields to the `pages` table.

## Quick start

1. Open the **Page protection** module and click **Create the login page**.
2. Edit the properties of a page, open the **Page protection** tab, turn on the protection and set a password.
3. Open the page in a private browser window to check the result.

## Limitations

- The password is shared: anybody who knows it gets in, and there is no way to tell visitors apart. Do not rely on this extension for personal or sensitive data. Use frontend users and groups instead.
- Access is checked by TYPO3 on each request. A static file cache, a reverse proxy or a CDN that serves pages without going through TYPO3 bypasses the protection: exclude the protected pages from it.

## Documentation

- [User guide](Documentation/user_guide.md): protect pages, change passwords, revoke access, solve common problems
- [Advanced configuration](Documentation/advanced_configuration.md): choose the login page, customize its layout, limit login attempts, grant access with an event listener

## Contributing

Bug reports and pull requests are welcome on [GitHub](https://github.com/rovitch/page_password). See [CONTRIBUTING.md](CONTRIBUTING.md) to set up the development environment.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
