# Advanced configuration

Everything on this page is optional and meant for integrators. See the [user guide](user_guide.md) for the normal setup.

## Choose the login page

Without any setting, the login page of a site is the page that contains the **Password login form** content element. The page and the form have to be visible, and the form has to exist in the default language. If several pages match, the one with the lowest UID is used.

Set the login page explicitly to use another one, or to share the login page of another site:

- **TYPO3 backend:** edit the site in **Sites** → **Setup** (v14) or **Site Management** → **Sites** (v12 and v13), and fill in **Page protection** → **Default login page**.
- **YAML:** add the setting to `config/sites/[site-identifier]/config.yaml`, then clear the caches:

  ```yaml
  pagepassword_default_login_page: 't3://page?uid=xxx'
  ```

The setting always takes precedence. If it points to a missing or hidden page, no other page is used instead: the module reports the problem and visitors get a "temporarily unavailable" message (HTTP status 503).

## Create the login page by hand

The button of the module creates a page directly below the root page of the site. To place it elsewhere:

1. Create a page and make it visible.
2. Add the content element **Forms** → **Password login form**.
3. Turn on **Display without the layout of the site** in its **Configuration** tab, if needed.

## Layout of the login page

**Display without the layout of the site** renders the content of column `0` with a dedicated TypoScript object, `pagepasswordLogin`. The `page` object of the site is not used, so the order in which TypoScript is loaded does not matter. The object can be extended:

```typoscript
pagepasswordLogin.includeCSS.custom = EXT:my_sitepackage/Resources/Public/Css/login.css
```

> [!WARNING]
> Keep `pagepasswordLogin.typeNum` unchanged, the extension relies on it.

Without this option, the login page uses the normal layout of the site, and you may need to adjust the CSS.

### Replace an existing custom layout

Earlier versions required a backend layout and a TypoScript condition to hide the header and footer. This still works. To switch to the option:

1. Turn on **Display without the layout of the site** in the login form.
2. Reset the backend layout in the properties of the login page.
3. Remove the backend layout and the TypoScript condition.

## Limit login attempts

By default, the login is locked for an IP address after 5 failed attempts in 15 minutes. Both values can be changed in the extension configuration of `page_password`. Set the number of attempts to `0` to turn the limit off.

## Grant access with an event listener

Before the decision is applied, the extension dispatches the PSR-14 event `Rovitch\PagePassword\Event\BeforeAccessIsGrantedEvent`. A listener can grant access to a protected page by its own rules, for example to an IP range or to logged-in editors.

| Method | Description |
|---|---|
| `isAccessGranted(): bool` | Whether the visitor has access so far |
| `setAccessGranted(bool $accessGranted)` | Grant access with `true` |
| `getRequest(): ServerRequestInterface` | The current frontend request |
| `getAuthService(): AuthService` | Gives `hasActiveProtection()`, `isAccessGranted()` (password entered), `isCurrentPageLoginForm()` |

> [!NOTE]
> The event can only grant access. Calling `setAccessGranted(false)` does not lock a page that is not protected, or that the visitor has already unlocked.

This listener lets logged-in backend users see protected pages without entering the password:

```php
<?php

declare(strict_types=1);

namespace MyVendor\MySitepackage\EventListener;

use Rovitch\PagePassword\Event\BeforeAccessIsGrantedEvent;
use TYPO3\CMS\Core\Context\Context;

final class GrantAccessToEditors
{
    public function __construct(private readonly Context $context) {}

    public function __invoke(BeforeAccessIsGrantedEvent $event): void
    {
        if ($this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)) {
            $event->setAccessGranted(true);
        }
    }
}
```

Register it in `Configuration/Services.yaml` of your extension:

```yaml
services:
  MyVendor\MySitepackage\EventListener\GrantAccessToEditors:
    tags:
      - name: event.listener
        identifier: 'my-sitepackage/grant-access-to-editors'
```

On TYPO3 13 and later, the `#[AsEventListener]` attribute on the class works as well.
