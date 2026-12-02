const {defineConfig} = require(process.env.PLAYWRIGHT_MODULE || '@playwright/test');

module.exports = defineConfig({
    testDir: __dirname,
    testMatch: ['markian.spec.js', 'comments-markian.spec.js', 'card-icons.spec.js', 'menu-icons.spec.js', 'widget-group-height.spec.js', 'display-overflow.spec.js', 'tab-visibility.spec.js', 'aichat-scroll.spec.js', 'file-uploader.spec.js'],
    outputDir: '.test-results',
    reporter: 'list',
    use: {baseURL: process.env.JEASYUI_TEST_URL || 'http://127.0.0.1:5197', viewport: {width: 1100, height: 850}},
});