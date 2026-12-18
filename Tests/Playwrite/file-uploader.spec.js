const {test, expect} = require(process.env.PLAYWRIGHT_MODULE || '@playwright/test');
const {execFileSync} = require('node:child_process');
const {resolve} = require('node:path');

function generateUploader(encoding = 'data-url', options = {}) {
    return JSON.parse(execFileSync('php', ['-r', `
require $argv[1];
$workbench = new exface\\Core\\CommonLogic\\Workbench(['SERVER.INSTALLATION_NAME' => 'file-uploader-browser-test']);
$workbench->getConfig()->loadConfigFile($argv[2]);
$model = new exface\\Core\\CommonLogic\\Model\\Model($workbench);
(new ReflectionProperty($workbench, 'mm'))->setValue($workbench, $model);
(new ReflectionProperty($workbench, 'context'))->setValue($workbench, new exface\\Core\\CommonLogic\\ContextManager($workbench));
$object = new exface\\Core\\CommonLogic\\Model\\MetaObject($model);
$object->setId('file-fixture');
$type = exface\\Core\\Factories\\DataTypeFactory::createFromPrototype($workbench, $argv[3] === 'data-url'
    ? exface\\Core\\DataTypes\\StringDataType::class : exface\\Core\\DataTypes\\BinaryDataType::class);
if ($argv[3] !== 'data-url') {
    $type->setEncoding($argv[3]);
}
$attribute = new exface\\Core\\CommonLogic\\Model\\Attribute($object, 'Contents', 'CONTENTS');
$attribute->setDataType($type);
$attribute->setEditable(true);
$attribute->setWritable(true);
$attribute->setDefaultValue("''");
$object->getAttributes()->add($attribute);
$widget = new exface\\Core\\Widgets\\FileUploader(exface\\Core\\Factories\\UiPageFactory::createEmpty($workbench));
$widget->setMetaObject($object);
$widget->importUxonObject(new exface\\Core\\CommonLogic\\UxonObject(json_decode($argv[4], true) + [
    'attribute_alias' => 'CONTENTS', 'caption' => 'File', 'required' => true,
    'allowed_extensions' => ' .TXT, bin ', 'max_file_size_bytes' => 4
]));
$facade = new exface\\JEasyUIFacade\\Facades\\JEasyUIFacade(
    new exface\\Core\\CommonLogic\\Selectors\\FacadeSelector($workbench, exface\\JEasyUIFacade\\Facades\\JEasyUIFacade::class)
);
/**
 * Renders the real input without installation-specific debug tooltips.
 */
$element = new class($widget, $facade) extends exface\\JEasyUIFacade\\Facades\\Elements\\EuiFileUploader {
    /**
     * {@inheritDoc}
     * @see \\exface\\Core\\Facades\\AbstractAjaxFacade\\Elements\\AbstractJqueryElement::getTooltip()
     */
    protected function getTooltip() { return ''; }
};
$element->addOnChangeScript('window.changes.push(' . $element->buildJsValueGetter() . ');');
echo json_encode([
    'id' => $element->getId(), 'html' => $element->buildHtml(), 'js' => $element->buildJs(),
    'get' => $element->buildJsValueGetter(), 'data' => $element->buildJsDataGetter(),
    'set' => $element->buildJsValueSetter('sValue'), 'reset' => $element->buildJsResetter(),
    'valid' => $element->buildJsValidator(), 'disable' => $element->buildJsSetDisabled(true),
    'enable' => $element->buildJsSetDisabled(false)
], JSON_THROW_ON_ERROR);
`, resolve(__dirname, '../../../../autoload.php'), resolve(__dirname, '../../../core/Config/exface.Core.config.json'),
    encoding, JSON.stringify(options)], {encoding: 'utf8'}));
}

async function mount(page, encoding, options) {
    const oFixture = generateUploader(encoding, options);
    await page.goto('/bower-asset/jquery/dist/jquery.min.js');
    await page.setContent('<!doctype html><html><head></head><body></body></html>');
    await page.addScriptTag({url: '/bower-asset/jquery/dist/jquery.min.js'});
    await page.evaluate(oFixture => {
        window.errors = [];
        window.changes = [];
        window.jeasyui_show_error = (sTitle, sMessage) => errors.push(sMessage);
        document.body.innerHTML = oFixture.html;
        window.uploader = {
            get: new Function(`return (${oFixture.get});`),
            data: new Function(`return (${oFixture.data});`),
            valid: new Function(`return (${oFixture.valid});`),
            set: new Function('sValue', oFixture.set),
            reset: new Function(oFixture.reset),
            disable: new Function(oFixture.disable),
            enable: new Function(oFixture.enable)
        };
        new Function(oFixture.js)();
    }, oFixture);
    return page.locator(`#${oFixture.id}_file`);
}

for (const [sEncoding, sExpected] of [
    ['data-url', 'data:application/octet-stream;base64,AP9BQg=='],
    ['base64', 'AP9BQg=='],
    ['hex', '0x00ff4142'],
    ['binary', '\x00\xffAB']
]) {
    test(`file contents use gallery encoding: ${sEncoding}`, async ({page}) => {
        const oPicker = await mount(page, sEncoding);
        await expect(oPicker).toHaveAttribute('accept', '.txt,.bin');
        expect(await oPicker.getAttribute('multiple')).toBeNull();
        expect(await page.evaluate(() => uploader.valid())).toBe(false);
        await oPicker.setInputFiles({name: 'sample.BIN', mimeType: 'application/octet-stream', buffer: Buffer.from([0, 255, 65, 66])});
        await expect.poll(() => page.evaluate(() => uploader.get())).toBe(sExpected);
        expect(await page.evaluate(() => uploader.data())).toEqual({oId: 'file-fixture', rows: [{CONTENTS: sExpected}]});
        expect(await page.evaluate(() => uploader.valid())).toBe(true);
        await expect(oPicker).toHaveJSProperty('value', 'C:\\fakepath\\sample.BIN');
        await expect.poll(() => page.evaluate(() => changes.at(-1))).toBe(sExpected);
        await page.evaluate(() => uploader.set('prefilled'));
        expect(await page.evaluate(() => uploader.get())).toBe('prefilled');
        await expect(oPicker).toHaveValue('');
        await page.evaluate(() => uploader.reset());
        expect(await page.evaluate(() => uploader.get())).toBe('');
        expect(await page.evaluate(() => uploader.valid())).toBe(false);
    });
}

test('rejects disallowed extensions and oversized files without retaining old contents', async ({page}) => {
    const oPicker = await mount(page);
    for (const [sName, sContents] of [['wrong.exe', 'a'], ['big.txt', '12345']]) {
        await page.evaluate(() => uploader.set('previous'));
        await oPicker.setInputFiles({name: sName, mimeType: 'text/plain', buffer: Buffer.from(sContents)});
        expect(await page.evaluate(() => uploader.get())).toBe('');
        await expect(oPicker).toHaveValue('');
    }
    expect(await page.evaluate(() => errors.length)).toBe(2);
    await oPicker.setInputFiles({name: 'empty.txt', mimeType: 'text/plain', buffer: Buffer.alloc(0)});
    await expect.poll(() => page.evaluate(() => uploader.get())).toBe('data:text/plain;base64,');
});

test('unrestricted optional inputs can be cleared, disabled and enabled', async ({page}) => {
    const oPicker = await mount(page, 'data-url', {required: false, allowed_extensions: '', max_file_size_bytes: 0});
    expect(await page.evaluate(() => uploader.valid())).toBe(true);
    await oPicker.setInputFiles({name: 'any.dat', mimeType: 'application/octet-stream', buffer: Buffer.from('over four bytes')});
    await expect.poll(() => page.evaluate(() => uploader.get())).toBe('data:application/octet-stream;base64,b3ZlciBmb3VyIGJ5dGVz');
    await oPicker.setInputFiles([]);
    expect(await page.evaluate(() => uploader.get())).toBe('');
    await page.evaluate(() => uploader.disable());
    await expect(oPicker).toBeDisabled();
    await page.evaluate(() => uploader.enable());
    await expect(oPicker).toBeEnabled();
});

test('prefilled binary contents survive resets and readonly inputs stay disabled', async ({page}) => {
    const sInitial = 'initial "quoted" \\ value\nnext line';
    const oPicker = await mount(page, 'binary', {value: sInitial, readonly: true});
    expect(await page.evaluate(() => uploader.get())).toBe(sInitial);
    await expect(oPicker).toBeDisabled();
    await page.evaluate(() => { uploader.set('replacement'); uploader.reset(); uploader.enable(); });
    expect(await page.evaluate(() => uploader.get())).toBe(sInitial);
    expect(await page.evaluate(() => uploader.data())).toEqual({});
    await expect(oPicker).toBeDisabled();
});

test('pending reads block optional inputs, cannot overwrite resets or newer files, and surface errors', async ({page}) => {
    const oPicker = await mount(page, 'data-url', {required: false});
    expect(await page.evaluate(() => uploader.valid())).toBe(true);
    await page.evaluate(() => {
        window.readers = [];
        window.FileReader = class {
            constructor() { readers.push(this); }
            readAsBinaryString(oFile) { this.file = oFile; }
        };
    });
    const fnSelect = sName => oPicker.setInputFiles({name: sName, mimeType: 'text/plain', buffer: Buffer.from('x')});
    await fnSelect('first.txt');
    expect(await page.evaluate(() => uploader.valid())).toBe(false);
    await page.evaluate(() => uploader.reset());
    await page.evaluate(() => { readers[0].result = 'old'; readers[0].onload(); });
    expect(await page.evaluate(() => uploader.get())).toBe('');
    expect(await page.evaluate(() => uploader.valid())).toBe(true);
    await fnSelect('second.txt');
    await fnSelect('third.txt');
    await page.evaluate(() => { readers[1].result = 'old'; readers[1].onload(); });
    expect(await page.evaluate(() => uploader.get())).toBe('');
    await page.evaluate(() => { readers[2].result = 'new'; readers[2].onload(); });
    expect(await page.evaluate(() => uploader.get())).toBe('data:text/plain;base64,bmV3');
    await fnSelect('broken.txt');
    await page.evaluate(() => { readers[3].error = new Error('Read failed'); readers[3].onerror(); });
    expect(await page.evaluate(() => uploader.get())).toBe('');
    expect(await page.evaluate(() => errors.length)).toBe(1);
    await expect(oPicker).toHaveValue('');
});
