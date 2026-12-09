<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Facades\WebConsoleFacade;
use exface\Core\Factories\FacadeFactory;
use exface\Core\Widgets\Console;
use exface\Core\Widgets\Parts\ConsoleCommandPreset;
use exface\JEasyUIFacade\Facades\Elements\Traits\EuiPanelWrapperTrait;

/**
 * JEasyUI Element to Display Console Terminal in the browser
 * 
 * @author rml
 * @method \exface\Core\Widgets\Console getWidget()
 */
class EuiConsole extends EuiAbstractElement
{
    use EuiPanelWrapperTrait;
    
    private ?bool $privilegedModeAvailable = null;
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildHtmlHeadTags()
     */
    public function buildHtmlHeadTags(){
        $facade = $this->getFacade();
        $includes = [];
        
        $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToSource('LIBS.TERMINAL.TERMINAL_JS') . '"></script>';
        $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToSource('LIBS.TERMINAL.ASCII_TABLE_JS') . '"></script>';
        $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToSource('LIBS.TERMINAL.UNIX_FORMATTING_JS') . '"></script>';
        $includes[] = '<link rel="stylesheet" href="' . $facade->buildUrlToSource('LIBS.TERMINAL.TERMINAL_CSS') . '"/>';
        
        return $includes;
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildHtml()
     */
    public function buildHtml(){
        $footer = '';
        if ($this->getWidget()->hasCommandPresets() === true) {
            $footer .= $this->buildHtmlCommandPresetButtons();
        }
        if ($this->isPrivilegedModeAvailable() === true) {
            $footer .= $this->buildHtmlPrivilegedMode();
        }
        if ($footer !== '') {
            return $this->buildHtmlPanelWrapper($this->buildHtmlTerminal(), $footer);
        } else {
            return $this->buildHtmlTerminal();
        }
    }
    
    /**
     * Returns TRUE if the privileged mode controls are to be shown - cached per element.
     * 
     * WHY CACHED: the check involves the authorization point and is needed for the HTML and the JS.
     * 
     * @return bool
     */
    protected function isPrivilegedModeAvailable() : bool
    {
        if ($this->privilegedModeAvailable === null) {
            $this->privilegedModeAvailable = $this->getWidget()->isPrivilegedModeAvailable();
        }
        return $this->privilegedModeAvailable;
    }
    
    /**
     * Builds the privileged mode button.
     * 
     * WHY NO STATUS TEXT HERE: the footer is often full of preset buttons. Extra text made the button wrap
     * into an invisible second line. The remaining time is shown in the terminal prompt instead - right
     * where the user types the commands (see PrivilegedModePromptPrefix()).
     * 
     * @return string
     */
    protected function buildHtmlPrivilegedMode() : string
    {
        $caption = $this->escapeString($this->translate('WIDGET.CONSOLE.PRIVILEGED_MODE.SWITCH_ON'), false, true);
        $hint = $this->buildHintText($this->translate('WIDGET.CONSOLE.PRIVILEGED_MODE.HINT'));
        return <<<HTML

    <span style="float: right; white-space: nowrap;">
        <a href="#" id="{$this->getId()}_privileged_btn" class="easyui-linkbutton" title="{$hint}" data-options="plain: true" onclick="javascript: {$this->buildJsFunctionPrefix()}PrivilegedModeToggle(); return false;">{$caption}</a>
    </span>

HTML;
    }
    
    /**
     * Build HTML for Preset Buttons
     * 
     * @return string
     */
    protected function buildHtmlCommandPresetButtons() : string
    {
        $html = '';
        foreach ($this->getWidget()->getCommandPresets() as $nr => $preset) {
            $hint = $this->buildHintText($preset->getHint() . " (" . implode("; ", $preset->getCommands()) . ")");
            $dataOptions = '';
            if ($preset->getVisibility() !== EXF_WIDGET_VISIBILITY_PROMOTED) {
                $dataOptions .= ', plain: true';
            }
            $dataOptions = trim($dataOptions, " ,");
            $html .= <<<HTML

    <a href="#" class="easyui-linkbutton" title="{$hint}" onclick="javascript: {$this->buildJsFunctionPrefix()}clickPreset{$nr}();" data-options="{$dataOptions}">{$preset->getCaption()}</a>

HTML;
        }
        return $html;
    }
    
    /**
     * Returns preset Dialog with the given Number
     * 
     * @param int $presetIdx
     * @return string
     */
    protected function getPresetDialogId(int $presetIdx) : string
    {
        return "{$this->getId()}_presetDialog{$presetIdx}";
    }    
    
    /**
     * Build HTML for Console Terminal
     *
     * @return string
     */
    protected function buildHtmlTerminal() : string
    {
        return <<<HTML
        
    <div id="{$this->getId()}" style="min-height: 100%; margin: 0;" class="{$this->buildCssElementClass()}"></div>
    
HTML;
    }
    
    /**
     * Build JS for preset button function
     * 
     * The resulting JS function will
     * - call the server to perform all commands if neither of them has placeholders
     * - create an easyui-dialog for placeholders and perform the commands after 
     * the OK-button of the dialog is pressed. The dialog will be destroyed after
     * being closed.
     * 
     * Destroying the dialog after closing it is important as otherwise it's parts
     * will remain in the DOM causing broken future dialogs.
     * 
     * @param int $presetId
     * @param ConsoleCommandPreset $preset
     * @return string
     */
    protected function buildJsPresetButtonFunction(int $presetId, ConsoleCommandPreset $preset) :string
    {
        $commands = json_encode($preset->getCommands());
        if ($preset->hasPlaceholders()) {
            $commands = json_encode($preset->getcommands());
            $dialogWidth = $this->getWidthRelativeUnit() + 35;
            
            $addInputsJs = '';
            foreach ($preset->getPlaceholders() as $placeholder){
                $placeholder = trim($placeholder, "<>");
                $addInputsJs .= <<<js

    jqDialog.append(`
        <div class="exf-control exf-input" style="width: 100%;">
            <label>{$placeholder}</label>
			<div class="exf-labeled-item" style="width: 60%;">
                <input class="easyui-textbox" required="true" style="height: 100%; width: 100%;" name="{$placeholder}" />
            </div>
        </div>
    `);
        
js;
            }
            
            $action = <<<JS

    var jqDialog = $(`
<div class="exf-console-preset-dialog" title="{$preset->getCaption()}" style="width:{$dialogWidth}px;">
    <div class="exf-console-preset-dialog-buttons" style="text-align: right !important;">
		<a href="#" class="easyui-linkbutton exf-console-preset-btn-ok" data-options="">{$this->translate("WIDGET.CONSOLE.PRESET_BTN_OK")}</a>
        <a href="#" class="easyui-linkbutton exf-console-preset-btn-close" data-options="plain: true">{$this->translate("WIDGET.CONSOLE.PRESET_BTN_CANCEL")}</a>
	</div>
</div>
`);
    {$addInputsJs}
    jqDialog.attr('id', '{$this->getPresetDialogId($presetId)}');
    jqDialog.find('.exf-console-preset-dialog-buttons').attr('id', '{$this->getPresetDialogId($presetId)}_buttons');
    $('body').append(jqDialog);
    $.parser.parse(jqDialog);
    jqDialog.dialog({
        closed:true,
        modal:true,
        border:'thin',
        buttons:'#{$this->getPresetDialogId($presetId)}_buttons',
        onOpen: function() {
            var jqToolbar = $('#{$this->getPresetDialogId($presetId)}_buttons');
            // Add click handlers to preset dialogs
            var jqBtnOK = $(jqToolbar).find('.exf-console-preset-btn-ok').click(function(event){
                var placeholders = {};
                var commands = {$commands};
                jqDialog.find('.textbox-value').each(function(){
                    placeholders['<'+ this.name +'>'] = this.value;
                });
                {$this->buildJsRunCommands('commands', "$('#{$this->getId()}').terminal()", 'placeholders')};
                jqDialog.dialog('close');
            });
            $(jqToolbar).find('.exf-console-preset-btn-close').click(function(event){
                setTimeout(function(){ $('#{$this->getId()}').terminal().focus(); }, 0);
                jqDialog.dialog('close');
            });
            jqDialog.find('input').keyup(function (ev) {
                var keycode = (ev.keyCode ? ev.keyCode : ev.which);
                if (keycode == '13') {
                    jqBtnOK.click();
                }
            })
            jqDialog.find('.easyui-textbox').first().next().find('input').focus();
        },
        onClose: function() {
            jqDialog.dialog('destroy');
        }
    });
    jqDialog.dialog('open').dialog('center');

JS;
        } else {
            $action = $this->buildJsRunCommands($commands, "$('#{$this->getId()}').terminal()");
        }
        return <<<JS
            
function {$this->buildJsFunctionPrefix()}clickPreset{$presetId}() {
    {$action}
}

JS;
     
    }
        
    /**
     * Build JS to execute commands
     * 
     * @param string $aCommandsJs
     * @param string $terminalJs
     * @param string $placeholdersJs
     * @return string
     */
    protected function buildJsRunCommands(string $aCommandsJs, string $terminalJs, string $placeholdersJs = null) : string
    {
        $placeholdersJs = $placeholdersJs !== null ? ', ' . $placeholdersJs : '';
        return "{$this->buildJsFunctionPrefix()}ExecuteCommandsJson({$aCommandsJs}, {$terminalJs} {$placeholdersJs});";
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildJs()
     */
    public function buildJs()
    {
        $consoleFacade = FacadeFactory::createFromString(WebConsoleFacade::class, $this->getWorkbench());
        
        $startCommands = $this->getWidget()->getStartCommands();
        if (empty($startCommands) === FALSE)
        {
            $runStartCommands = $this->buildJsRunCommands(json_encode($startCommands), "myTerm{$this->getId()}");
        }
            
        if($this->getWidget()->isDisabled()===true){
            $pauseIfDisabled = "function(){ {$this->buildJsSetDisabled(true)} }";
        }
            
        foreach ($this->getWidget()->getCommandPresets() as $nr => $preset) {
            $presetActions .= $this->buildJsPresetButtonFunction($nr, $preset);
        }
        
        $privilegedModeJs = $this->isPrivilegedModeAvailable() ? $this->buildJsPrivilegedMode($consoleFacade) : '';
            
        return <<<JS

/**
 * Function to perform ajax request to Server.
 * Echo responses while request still running to the console terminal.
 *
 * @return jqXHR
 */
function {$this->buildJsFunctionPrefix()}ExecuteCommand(command, terminal) {
    terminal.pause();
    var responseCumulated = '';
    return $.ajax( {
		type: 'POST',
		url: '{$consoleFacade->buildUrlToFacade(true)}',
		data: {
            page: '{$this->getWidget()->getPage()->getAliasWithNamespace()}',
            widget: '{$this->getWidget()->getId()}',
			cmd: command,
            cwd: $('#{$this->getId()}').data('cwd')
		},
		xhrFields: {
			onprogress: function(e){
                var XMLHttpRequest = e.target;
                if (XMLHttpRequest.status >= 200 && XMLHttpRequest.status < 300) {
					var response = String(XMLHttpRequest.response);
					if (responseCumulated.length < response.length) {
                        if (response.substring(0, responseCumulated.length) === responseCumulated) {
                            response = response.substring(responseCumulated.length);
                            responseCumulated += response;
                        }
                    }
                    // Replace trailing newline as .echo() will add one itself.
                    terminal.echo(response.replace(/\\n$/, ""));
                    terminal.resume();
                    terminal.pause()                    
                }
			}
		},
        headers: {
            'Cache-Control': 'no-cache'
        }
    }).done(function(data, textStatus, jqXHR){
        $('#{$this->getId()}').data('cwd', jqXHR.getResponseHeader('X-CWD'));
        terminal.set_prompt({$this->getStyledPrompt("$('#{$this->getId()}').data('cwd')")});
        terminal.resume();    
    }).fail(function(jqXHR, textStatus, errorThrown){
        {$this->buildJsShowErrorAjax('jqXHR')}
        terminal.resume();
    }).always({$pauseIfDisabled});
}

//Function to send commands given in an array to server one after another
function {$this->buildJsFunctionPrefix()}ExecuteCommandsJson(commandsarray, terminal, placeholders){            
    setTimeout(function(){ 
        terminal.focus(); 
    }, 0);
    
    if (placeholders && ! $.isEmptyObject(placeholders)) {
        for (var i in commandsarray) {
            for (var ph in placeholders) {
                commandsarray[i] = commandsarray[i].replace(ph, placeholders[ph]);
            }
        }
    }
    
    commandsarray.reduce(function (promise, command) {
        return promise
            .then(function(){
                return terminal.echo(terminal.get_prompt() + command);
            })
            .then(function(){
                terminal.history().append(command);
                return {$this->buildJsFunctionPrefix()}ExecuteCommand(command, terminal).promise();
            })
            
    }, Promise.resolve());
};

{$presetActions}

{$privilegedModeJs}

// Initialize the terminal emulator
$(function(){
    $('#{$this->getId()}').data('cwd', "{$this->getWidget()->getWorkingDirectoryPath()}");
    var myTerm{$this->getId()} = $('#{$this->getId()}').terminal(function(command) {
    	{$this->buildJsFunctionPrefix()}ExecuteCommand(command, myTerm{$this->getId()})
    }, {
        greetings: {$this->escapeString($this->getCaption(), true, false)},
        scrollOnEcho: true,
        prompt: {$this->getStyledPrompt("'" . $this->getWidget()->getWorkingDirectoryPath(). "'")}
    });

    {$runStartCommands}
});

JS;
            
    }
        
    /**
     * Builds the JS to switch privileged mode on and off and to show its remaining time.
     * 
     * The server decides everything (see WebConsoleFacade::performPrivilegedModeRequest()). The client only
     * asks and shows the state.
     * 
     * @param WebConsoleFacade $consoleFacade
     * @return string
     */
    protected function buildJsPrivilegedMode(WebConsoleFacade $consoleFacade) : string
    {
        return <<<JS

/**
 * Asks the server to switch privileged mode on/off or for its state and updates the controls.
 *
 * @return jqXHR
 */
function {$this->buildJsFunctionPrefix()}PrivilegedModeRequest(sOperation) {
    return $.ajax({
        type: 'POST',
        url: '{$consoleFacade->buildUrlToFacade(true)}',
        dataType: 'json',
        data: {
            page: '{$this->getWidget()->getPage()->getAliasWithNamespace()}',
            widget: '{$this->getWidget()->getId()}',
            privileged_mode: sOperation
        },
        headers: {
            'Cache-Control': 'no-cache'
        }
    }).done(function(oState){
        {$this->buildJsFunctionPrefix()}PrivilegedModeRender(oState);
    }).fail(function(jqXHR){
        var oState = jqXHR.responseJSON;
        if (oState && oState.error) {
            {$this->buildJsFunctionPrefix()}PrivilegedModeRender(oState);
            $('#{$this->getId()}').terminal().error(oState.error);
        } else {
            {$this->buildJsShowErrorAjax('jqXHR')}
        }
    });
}

/**
 * Switches privileged mode on or off.
 */
function {$this->buildJsFunctionPrefix()}PrivilegedModeToggle() {
    var bActive = $('#{$this->getId()}').data('privilegedActive') === true;
    {$this->buildJsFunctionPrefix()}PrivilegedModeRequest(bActive ? 'off' : 'on');
}

/**
 * Shows the state received from the server: button caption, red frame, remaining time in the prompt.
 *
 * The countdown is only a display. When it reaches 0, the server is asked for the real state.
 */
function {$this->buildJsFunctionPrefix()}PrivilegedModeRender(oState) {
    var jqConsole = $('#{$this->getId()}');
    var jqBtn = $('#{$this->getId()}_privileged_btn');
    var bActive = oState.active === true;
    var fnSetLabel = function(sLabel) {
        jqConsole.data('privilegedLabel', sLabel);
        // Only update an initialized terminal - calling terminal() on the plain div would create a new one
        if (jqConsole.hasClass('terminal')) {
            jqConsole.terminal().set_prompt({$this->getStyledPrompt("jqConsole.data('cwd')")});
        }
    };
    clearInterval(jqConsole.data('privilegedTimer'));
    jqConsole.data('privilegedActive', bActive);
    if (bActive) {
        var iEnd = Date.now() + oState.seconds_left * 1000;
        var fnTick = function() {
            // Stop counting if the console is gone (e.g. its dialog was closed)
            if (! document.body.contains(jqConsole[0])) {
                clearInterval(jqConsole.data('privilegedTimer'));
                return;
            }
            var iLeft = Math.max(0, Math.round((iEnd - Date.now()) / 1000));
            if (iLeft <= 0) {
                clearInterval(jqConsole.data('privilegedTimer'));
                {$this->buildJsFunctionPrefix()}PrivilegedModeRequest('status');
                return;
            }
            var sTime = Math.floor(iLeft / 60) + ':' + ('0' + (iLeft % 60)).slice(-2);
            fnSetLabel({$this->escapeString($this->translate('WIDGET.CONSOLE.PRIVILEGED_MODE.ACTIVE'))}.replace('%time%', sTime));
        };
        fnTick();
        jqConsole.data('privilegedTimer', setInterval(fnTick, 1000));
        jqConsole.css('box-shadow', 'inset 0 0 0 3px #c00');
    } else {
        fnSetLabel('');
        jqConsole.css('box-shadow', '');
    }
    jqBtn.linkbutton({text: bActive ? {$this->escapeString($this->translate('WIDGET.CONSOLE.PRIVILEGED_MODE.SWITCH_OFF'))} : {$this->escapeString($this->translate('WIDGET.CONSOLE.PRIVILEGED_MODE.SWITCH_ON'))}});
    // The caption has a different length now. If the footer wraps, let the panel measure it again, so the
    // second line does not end up hidden below the panel.
    var jqPanel = jqConsole.parent();
    if (jqPanel.data('panel')) {
        jqPanel.panel('resize');
    }
}

/**
 * Returns the privileged mode marker for the terminal prompt (e.g. "PRIVILEGED 14:59") or an empty string.
 */
function {$this->buildJsFunctionPrefix()}PrivilegedModePromptPrefix() {
    var sLabel = $('#{$this->getId()}').data('privilegedLabel');
    return sLabel ? '[[b;red;]' + sLabel + '] ' : '';
}

// The mode lives in the server session, so it may still be active after a page reload
$(function(){
    {$this->buildJsFunctionPrefix()}PrivilegedModeRequest('status');
});

JS;
    }
    
    /**
     * Styles the prompt string.
     * See https://terminal.jcubic.pl/api_reference.php for allowed syntax 
     * 
     * In consoles with privileged mode, the prompt starts with the privileged mode marker while the mode
     * is active.
     *
     * @param string $prompt
     * @return string
     */
    protected function getStyledPrompt(string $prompt) :string
    {
        // Show the privileged mode marker in front of the prompt, where the user types the commands
        $prefix = $this->isPrivilegedModeAvailable() ? $this->buildJsFunctionPrefix() . "PrivilegedModePromptPrefix() + " : '';
        return $prefix . "'[[;aqua;]' + " . $prompt . " + '> ]'";
    }
    
    /**
     *
     * {@inheritdoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsSetDisabled()
     */
    public function buildJsSetDisabled(bool $trueOrFalse) : string
    {
        if ($trueOrFalse === true) {
            return "$('#{$this->getId()}').terminal().pause();";
        } else {
            return "$('#{$this->getId()}').terminal().resume();";
        }
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::translate()
     */
    public function translate($message_id, array $placeholders = array(), $number_for_plurification = null)
    {
        $message_id = trim($message_id);
        return $this->getWorkbench()->getApp('exface.Core')->getTranslator()->translate($message_id, $placeholders, $number_for_plurification);
    }
    
    public function buildCssElementClass()
    {
        return 'exf-console';
    }

    public function buildJsCallFunction(string $functionName = null, array $parameters = [], ?string $jsRequestData = null) : string
    {
        switch (true) {
            case $functionName === Console::FUNCTION_RUN_COMMAND:
                $cmd = $parameters[0];
                $cmd = trim(trim($cmd), '"');
                $jsRequestData ??= '{}';
                return <<<JS
                
                (function(sCommand, oData) {
                    oRow = oData.rows[0] || {};
                    for (var sFld in oRow) {
                        mVal = oRow[sFld];
                        sCommand = sCommand.replace('[#' + sFld + '#]', mVal);
                    }
                    {$this->buildJsFunctionPrefix()}ExecuteCommandsJson([sCommand], $('#{$this->getId()}').terminal());
                })({$this->escapeString($cmd, true, false)}, $jsRequestData)
JS;
        }
        return parent::buildJsCallFunction($functionName, $parameters, $jsRequestData);
    }
}