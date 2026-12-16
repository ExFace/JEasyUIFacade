<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Facades\AbstractAjaxFacade\Elements\NodeEditorTrait;
use exface\Core\Widgets\NodeEditor;

/**
 * jEasyUI implementation of the NodeEditor widget based on the facade-independent exfNodeEditor JS library.
 *
 * @see NodeEditor
 * @see NodeEditorTrait
 *
 * @method NodeEditor getWidget()
 * 
 * @author Andrej Kabachnik
 */
class EuiNodeEditor extends EuiValue
{
    use NodeEditorTrait;
    
    /**
     *
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildCssHeightDefaultValue()
     */
    protected function buildCssHeightDefaultValue()
    {
        return ($this->getHeightRelativeUnit() * 12) . 'px';
    }
    
    /**
     * {@inheritDoc}
     *
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiValue::buildHtml()
     */
    public function buildHtml()
    {
        return $this->buildHtmlLabelWrapper('<div id="' . $this->getId() . '" class="' . $this->buildCssElementClass() . '" style="height:100%;min-height:400px"></div>');
    }
    
    /**
     * {@inheritDoc}
     *
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildHtmlHeadTags()
     */
    public function buildHtmlHeadTags()
    {
        return array_merge(parent::buildHtmlHeadTags(), $this->buildHtmlHeadTagsForNodeEditor());
    }
    
    /**
     * {@inheritDoc}
     *
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiValue::buildJs()
     */
    public function buildJs()
    {
        return $this->buildJsNodeEditorInit() . $this->buildJsEventScripts();
    }
    
    /**
     *
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\NodeEditorTrait::buildJsNodeEditorOnChange()
     */
    protected function buildJsNodeEditorOnChange() : string
    {
        return $this->getOnChangeScript();
    }
    
    /**
     * Uses jEasyUI messager dialogs instead of the browser's `confirm()`
     * 
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\NodeEditorTrait::buildJsNodeEditorConfirm()
     */
    protected function buildJsNodeEditorConfirm() : string
    {
        $titleJs = json_encode($this->getWorkbench()->getCoreApp()->getTranslator()->translate('WIDGET.NODEEDITOR.CONFIRM_TITLE'));
        return <<<JS
function(sText) {
            return new Promise(function(fnResolve) {
                $.messager.confirm({$titleJs}, sText, function(bOk) { fnResolve(bOk === true); });
            });
        }
JS;
    }
    
    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiValue::buildCssElementClass()
     */
    public function buildCssElementClass()
    {
        return parent::buildCssElementClass() . ' exf-nodeeditor-host';
    }
}
