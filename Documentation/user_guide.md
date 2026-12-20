# User guide

This guide is for editors and site administrators. No technical knowledge is needed.

Everything happens in the **Page protection** module of the TYPO3 backend:

| TYPO3 version | Where to find it                  |
|---------------|-----------------------------------|
| 14            | **Content** → **Page protection** |
| 12 and 13     | **Web** → **Page protection**     |

> [!NOTE]
> If you do not see the module, ask an administrator to give your user group access to it.

## Get started

### 1. Create the login page

The login page is where visitors enter the password. Each site needs one. An administrator creates it once:

1. Open the **Page protection** module.
2. Click **Create the login page**.

The page is ready to use and does not appear in the menus of the site.

If there is no button, the site already has a login page, or the module explains what needs to be fixed.

### 2. Protect a page

1. Edit the properties of the page and open the **Page protection** tab.
2. Turn on **Enable page password protection**.
3. Enter a password, or generate one with the button next to the field.
4. To protect all pages below it as well, turn on **Extend to subpages**.
5. Save.

> [!IMPORTANT]
> Write the password down before saving: it can not be displayed afterwards, only replaced.

### 3. Check the result

Open the page in a private browser window. The login page appears, and the password gives access to the page.

## Everyday tasks

### Change the password

Enter a new password in the **Page protection** tab of the page. Everybody has to enter the new password, including visitors who already had access.

### Revoke access without changing the password

In the module, click **Revoke access** next to the page. Visitors have to enter the same password again.

### Stop protecting a page

Turn off **Enable page password protection** in the properties of the page.

### Protect a translated page

The module lists each language separately. By default, a translation uses the same protection as the original page. It can also have its own password: select **Custom value** below the fields in the properties of the translated page.

### Change the logo and colors

Open the login page and edit its **Password login form**. The **Configuration** tab contains the logo, the highlight color and the dark mode.

**Display without the layout of the site** shows the form on its own page, without the header and footer of the site. It is turned on for login pages created with the button of the module.

## Troubleshooting

Start with the **Page protection** module: it reports most problems and explains how to solve them.

| What you see | What to do |
|---|---|
| Visitors see "This page is protected, and access to it is temporarily unavailable" | The site has no usable login page. Open the module and follow the alert. |
| The module reports that the login page is hidden | Make the login page visible again, and check its publication dates. |
| The module reports that several pages contain the login form | Remove the form from the pages that are not used as login page, or ask an administrator to [choose the login page](advanced_configuration.md#choose-the-login-page). |
| The module reports that no valid password is set | Enter a new password in the properties of the page. |
| The page opens without asking for a password | You may already have entered it: try in a private browser window. Then check that the page is listed in the module. |
| "The login is locked due to too many failed login attempts" | Wait 15 minutes (default setting), then try again. |
| The login page looks broken | Turn on **Display without the layout of the site** in the login form. |
