# TYPO3 Extension `page_password` - Protect your pages with a password

![page_password](./Documentation/img/pagpassword.svg)

## Overview

PagePassword provides a simple way to restrict access to specific pages and their sub-pages with password authentication. This extension allows you to create password-protected sections or entire page trees within your TYPO3 website. Perfect for creating member areas, work-in-progress sections, pre-production environments, or any content that requires basic access control at the page level.

## Features

- 🔒 **Page-level protection**: Secure individual pages and their subpages with custom passwords
- 🛡️ **Easy setup**: Create the login page with one click, no configuration needed
- 🎨 **Customizable**: Flexible styling
- 🌐 **Multi-language support**: Works with TYPO3 localization
- 📋 **Backend overview**: List all protected pages and the subpages they cover in a dedicated backend module
- 🚨 **Configuration alerts**: Spot missing passwords and login page misconfigurations
- 🔁 **Access revocation**: Make visitors enter the password again without changing it
- ⚡ **Performance optimized**: Minimal impact on site performance

## Customization
- Enable/disable dark mode
- Choose your own logo for both light and dark mode
- Choose your own primary color for both light and dark mode
- More coming soon...

![examples.png](Documentation/img/examples.png)

## Requirements

- TYPO3 12.4 LTS or higher
- PHP 8.2 or higher

## Installation

### Via composer
```bash
composer require rovitch/page-password
```
Then update the database, either in the backend under **Maintenance** → **Analyze Database Structure**, or on the command line:
```bash
vendor/bin/typo3 extension:setup
```

> [!IMPORTANT]
> Also apply database changes after each update: a new version may add fields to the `pages` table.

## Quick start

1. Open the **Page protection** module and click **Create the login page**.
2. Edit the properties of a page, open the **Page protection** tab, turn on the protection and set a password.
3. Open the page in a private browser window to check the result.

## Documentation

- [User guide](Documentation/user_guide.md): protect pages, change passwords, revoke access, solve common problems
- [Advanced configuration](Documentation/advanced_configuration.md): choose the login page, customize its layout, limit login attempts

## Development
```bash
# Install dependencies
make install
```
### Running tests
```bash
# Run all tests
make test
```
```bash
# Run rector and cgl fixes
make fix
```
### Building assets

```bash
# Install dependencies
npm install

# Build css for development
npx tailwindcss -i ./Resources/Private/Css/tailwind.css -o ./Resources/Public/assets/css/main.min.css --watch

# Build css for production
npx tailwindcss -i ./Resources/Private/Css/tailwind.css -o ./Resources/Public/assets/css/main.min.css --minify

# Build typescript
webpack --config webpack.config.js
```
