# jEasyUI facade tests

## Widget setup storage

Serve the installation's `vendor/` directory on a loopback-only static server and open
[`JavaScript/SetupStorage.html`](JavaScript/SetupStorage.html). Run this in the browser console:

```javascript
await (await import('./EuiSetupStorage.mjs')).runEuiSetupStorageRegression()
```

The test uses a temporary database and verifies legacy migration, installation isolation,
resets, concurrent operations and compatibility with UI5's schema without touching existing
preferences.

## Single-file input

The [uploader browser tests](Playwrite/file-uploader.spec.js) render the real PHP
element with an in-memory object, without a persisted metamodel. They cover
content encodings, attribute-column data, file restrictions, resets, pending reads
and read failures.

With PHP and the host's Playwright runner available, serve `vendor/` on
`http://127.0.0.1:5197` (or set `JEASYUI_TEST_URL`) and run from this app's root:

```powershell
npx playwright test --config Tests\Playwrite\playwright.config.js file-uploader.spec.js
```
