# Contributing

Bug reports and pull requests are welcome on [GitHub](https://github.com/rovitch/page_password).

## Requirements

- Docker: tests and code quality tools run in containers, through `Build/Scripts/runTests.sh`
- Node.js and npm, only to build the CSS and JavaScript of the login form

## PHP

```bash
# Install dependencies
make install

# Run all tests (unit and functional)
make test

# Run rector, fractor and coding style fixes
make fix

# List all commands
make help
```

## Assets

Sources are in `Resources/Private/Css` and `Resources/Private/Typescript`, built files in `Resources/Public/assets`. Commit the built files with your changes.

```bash
# Install dependencies
npm install

# Build CSS and JavaScript for production
npm run build

# Rebuild the CSS on each change
npm run watch:css
```
