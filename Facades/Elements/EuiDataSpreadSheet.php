<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\JEasyUIFacade\Facades\Elements\Traits\EuiDataElementTrait;
use exface\Core\Facades\AbstractAjaxFacade\Elements\JExcelTrait;

/**
 * Renders editable spreadsheets with widget-local loading feedback.
 */
class EuiDataSpreadSheet extends EuiData
{    
    use EuiDataElementTrait {
        init as initViaTrait;
    }
    use JExcelTrait;
    
    /**
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\Traits\EuiDataElementTrait::init()
     */
    protected function init()
    {
        $this->initViaTrait();
        $this->registerReferencesAtLinkedElements();
        $this->registerConditionalPropertiesOfColumns();
        $this->addOnLoadSuccess($this->buildJsFooterRefresh('data', 'jqSelf'));
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiDataTable::buildHtml()
     */
    public function buildHtml()
    {
        return $this->buildHtmlPanelWrapper($this->buildHtmlJExcel());
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiDataTable::buildJs()
     */
    public function buildJs()
    {        
        return <<<JS
        
    {$this->buildJsForPanel()}
    setTimeout(function() {
        {$this->buildJsJExcelInit()}
        {$this->buildJsRefresh()}
    }, 0);
    
    {$this->buildJsDataLoadFunction()}
    {$this->buildJsFunctionsForJExcel()}

JS;
    }
    
    /**
     * 
     * @see EuiDataElementTrait::buildJsDataLoaderOnLoaded()
     */
    protected function buildJsDataLoaderOnLoaded(string $dataJs): string
    {
        return $this->buildJsDataSetter($dataJs);
    }

    /**
     * Sends the current rows as user input `prefill` if there are unsaved changes.
     * 
     * The read action decides, whether to merge them (e.g. `ReadData` with `join_data_sheet: "[#~task:prefill#]"`).
     * Without merging, a refresh still drops unsaved changes as before.
     * 
     * {@inheritDoc}
     * @see EuiDataElementTrait::buildJsDataLoaderParams()
     */
    protected function buildJsDataLoaderParams(string $oLoadParamsJs) : string
    {
        return $this->buildJsUserInputPrefillAdder($oLoadParamsJs);
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildHtmlHeadTags()
     */
    public function buildHtmlHeadTags()
    {
        $includes = array_merge(
            parent::buildHtmlHeadTags(),
            $this->buildHtmlHeadTagsForJExcel()
        );
        
        array_unshift($includes, '<script type="text/javascript">' . $this->buildJsFixJqueryImportUseStrict() . '</script>');
        
        return $includes;
    }
    
    public function buildCssElementClass()
    {
        return parent::buildCssElementClass() . ' exf-spreadsheet';
    }

    /**
     * Show a loading mask over this spreadsheet without opening global progress UI.
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildJsBusyIconShow()
     */
    public function buildJsBusyIconShow() : string
    {
        return $this->buildJsBusyIconHide() . <<<JS
            $('#{$this->getId()}_wrapper').prepend('<div class="exf-spreadsheet-loading"><div class="datagrid-mask"></div><div class="datagrid-mask-msg"></div></div>');
JS;
    }

    /**
     * Remove only this spreadsheet's loading mask.
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildJsBusyIconHide()
     */
    public function buildJsBusyIconHide() : string
    {
        return "$('#{$this->getId()}_wrapper > .exf-spreadsheet-loading').remove();";
    }
    
    /**
     *
     * @return string
     */
    protected function buildJsResize() : string
    {
        return $this->buildJsResizeInnerWidget();
    }

    /**
     * 
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsCallFunction()
     */
    public function buildJsCallFunction(string $functionName = null, array $parameters = [], ?string $jsRequestData = null) : string
    {
        if (null !== $js = $this->buildJsCallFunctionOfJExcel($functionName, $parameters, $jsRequestData)) {
            return $js;
        }
        return parent::buildJsCallFunction($functionName, $parameters, $jsRequestData);
    }
}