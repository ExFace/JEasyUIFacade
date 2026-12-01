const {test, expect} = require(process.env.PLAYWRIGHT_MODULE || '@playwright/test');
const {execFileSync} = require('node:child_process');
const {resolve} = require('node:path');

const vendor = resolve(__dirname, '..', '..', '..', '..');
const themes = resolve(__dirname, '..', '..', 'Facades', 'js', 'themes');

test('AIChat only scrolls overflowing messages, not the surrounding panel', async ({page}) => {
    await page.setContent(`<!doctype html>
        <div id="layout" style="width:900px;height:640px">
            <div data-options="region:'center'">Details</div>
            <div class="exf-splitpanel" data-options="region:'east',split:true" style="width:380px">
                <div class="exf-inputcustom exf-aichat" style="height:100%">
                    <div class="easyui-panel exf-inputcustom-panel" title="Log assistant" data-options="fit:true">
                        <div class="datatable-toolbar datagrid-toolbar">New chat</div>
                        <div class="exf-inputcustom-content">
                            <div class="deep-chat-wrapper" style="height:100%">
                                <deep-chat class="exf-aichat" chatStyle='{"border":"none"}'></deep-chat>
                                <div class="exf-aichat-history-status" role="status"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>`);
    await page.addStyleTag({path: resolve(themes, 'material', 'easyui.css')});
    await page.addStyleTag({path: resolve(themes, 'jeasyui.exface.css')});
    const widgetCss = execFileSync('php', ['-r', `
        require $argv[1];
        $widget = (new ReflectionClass(axenox\\GenAI\\Widgets\\AIChat::class))->newInstanceWithoutConstructor();
        echo $widget->getCss();
    `, resolve(vendor, 'autoload.php')], {encoding: 'utf8'});
    await page.addStyleTag({content: widgetCss});
    await page.addScriptTag({path: resolve(vendor, 'salt', 'jeasyui', 'jquery.min.js')});
    await page.addScriptTag({path: resolve(vendor, 'salt', 'jeasyui', 'jquery.easyui.min.js')});
    await page.addScriptTag({path: resolve(vendor, 'npm-asset', 'deep-chat', 'dist', 'deepChat.bundle.js'), type: 'module'});
    await page.evaluate(() => customElements.whenDefined('deep-chat'));

    const chat = page.locator('deep-chat');
    const outerOverflow = () => chat.evaluate(element => {
        const panel = element.closest('.exf-inputcustom-panel');
        const sidebar = element.closest('.exf-splitpanel');
        return Math.max(panel.scrollHeight - panel.clientHeight, sidebar.scrollHeight - sidebar.clientHeight);
    });
    const messageOverflow = () => chat.evaluate(element => {
        const messages = element.shadowRoot.querySelector('#messages');
        return messages ? messages.scrollHeight - messages.clientHeight : null;
    });
    await chat.evaluate(chat => {
        $('#layout').layout();
        $('.exf-inputcustom-panel').panel('resize');
        // AIChat's resize handler can leave a pixel height from the larger layout.
        $(chat).height($(chat.parentElement).innerHeight());
    });
    await expect.poll(outerOverflow).toBe(0);
    await expect.poll(messageOverflow).toBe(0);
    await chat.evaluate(chat => {
        chat.history = Array.from({length: 40}, (_, i) => ({text: `Message ${i}`, role: 'ai'}));
    });

    for (const height of [640, 280, 480]) {
        await page.evaluate(height => {
            $('#layout').layout('resize', {height});
            $('.exf-inputcustom-panel').panel('resize');
        }, height);
        await expect.poll(outerOverflow).toBe(0);
        expect(await chat.evaluate(element => {
            const rect = element.getBoundingClientRect();
            const wrapper = element.parentElement.getBoundingClientRect();
            return Math.abs(rect.bottom - wrapper.bottom);
        })).toBeLessThan(1);
        await expect.poll(messageOverflow).toBeGreaterThan(0);
        await expect(chat.locator('#messages')).toHaveCSS('overflow-y', 'auto');
    }
});
