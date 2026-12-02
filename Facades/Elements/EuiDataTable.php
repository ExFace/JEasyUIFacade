<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Exceptions\Widgets\WidgetCoordinateUnresolvableError;
use exface\Core\Factories\WidgetLinkFactory;
use exface\Core\Interfaces\Widgets\WidgetLinkCoordinateInterface;

use exface\Core\CommonLogic\Constants\Icons;
use exface\Core\CommonLogic\UxonObject;
use exface\Core\DataTypes\ComparatorDataType;
use exface\Core\Factories\WidgetFactory;
use exface\Core\Interfaces\Actions\ActionInterface;
use exface\Core\Facades\AbstractAjaxFacade\Elements\JqueryDataTableTrait;
use exface\Core\Interfaces\Actions\iReadData;
use exface\Core\Widgets\ButtonGroup;
use exface\Core\Widgets\DataColumn;
use exface\Core\Widgets\MenuButton;
use exface\Core\Widgets\DataButton;
use exface\Core\Exceptions\Facades\FacadeOutputError;
use exface\Core\Exceptions\Widgets\WidgetLogicError;
use exface\Core\Interfaces\Widgets\iContainOtherWidgets;
use exface\Core\Interfaces\Widgets\iSupportWidgetSetups;
use exface\Core\Widgets\Tab;
use exface\Core\Widgets\Parts\DataRowGrouper;
use exface\JEasyUIFacade\Facades\Elements\Traits\EuiDataTableSetupTrait;

/**
 *
 * @author Andrej Kabachnik
 *        
 * @method \exface\Core\Widgets\DataTable getWidget()
 *        
 */
class EuiDataTable extends EuiData
{
    use JqueryDataTableTrait;
    use EuiDataTableSetupTrait;
    
    private $collapseConfiguratorButton = null;

    private array $coordinateChangeScripts = [];

    /**
     * Adds edit notifications only for bindings with an explicit row coordinate.
     *
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::addOnChangeAtCoordinateScript()
     */
    public function addOnChangeAtCoordinateScript(string $scriptJs, ?WidgetLinkCoordinateInterface $coord)
    {
        parent::addOnChangeAtCoordinateScript($scriptJs, $coord);
        if ($coord !== null && $coord->getRowCoordinate() !== null) {
            $this->coordinateChangeScripts[trim($scriptJs)] = trim($scriptJs);
        }
        return $this;
    }

    /**
     * Preserves existing editor callbacks and notifies coordinate bindings after a live edit.
     *
     * @param string $optionsJs
     * @param string $columnName
     * @return string
     */
    protected function buildJsCoordinateEditorOptions(string $optionsJs, string $columnName): string
    {
        $columnJs = json_encode($columnName, JSON_THROW_ON_ERROR);
        $scriptsJs = implode(";\n", $this->coordinateChangeScripts);
        return <<<JS
(function(oOptions){
    var fnOnChange = oOptions.onChange;
    oOptions.onChange = function(newValue, oldValue){
        if (typeof fnOnChange === 'function') {
            fnOnChange.apply(this, arguments);
        }
        if (newValue === oldValue) {
            return;
        }
        var jqTable = $('#{$this->getId()}');
        var sIndex = $(this).closest('tr.datagrid-row').attr('datagrid-row-index');
        if (sIndex === undefined) {
            return;
        }
        var oEditor = jqTable.{$this->getElementType()}('getEditor', {index: Number(sIndex), field: {$columnJs}});
        if (oEditor) {
            (function(){
                {$scriptsJs}
            }).call(jqTable[0]);
        }
    };
    return oOptions;
})({{$optionsJs}})
JS;
    }

    /**
     * Handles native checkbox changes and committed edits without ordinary refresh hooks.
     *
     * @return string
     */
    protected function buildJsCoordinateAfterEditOption(): string
    {
        if ($this->coordinateChangeScripts === []) {
            return '';
        }
        $scriptsJs = implode(";\n", $this->coordinateChangeScripts);
        return <<<JS
, onBeginEdit: function(index, row){
    var jqTable = $(this);
    var aEditors = jqTable.{$this->getElementType()}('getEditors', index);
    aEditors.forEach(function(oEditor){
        if (oEditor.type === 'checkbox') {
            $(oEditor.target).off('change.exfCoordinate').on('change.exfCoordinate', function(){
                (function(){
                    {$scriptsJs}
                }).call(jqTable[0]);
            });
        }
    });
}
, onAfterEdit: function(index, row, changes){
    if (changes && Object.keys(changes).length > 0) {
        {$scriptsJs}
    }
}
JS;
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::init()
     */
    protected function init()
    {
        parent::init();
        $widget = $this->getWidget();
        
        // Initialize editors and cell mergers
        $colsToMerge = [];
        /* @var $col \exface\Core\Widgets\DataColumn */
        foreach ($widget->getColumns() as $col) {
            if ($col->isEditable()) {
                $editor = $this->getFacade()->getElement($col->getCellWidget());
                $this->setEditable(true);
                $this->editors[$col->getId()] = $editor;
            }
            if ($col->getMergeCellsWithSameValues() === true) {
                $colsToMerge[] = $col;
            }
        }
        if (! empty($colsToMerge)) {
            $this->addOnLoadSuccess($this->buildJsCellMerger($colsToMerge));
        }
        
        // If GroupView is used, make the group-by-column hidden. Otherwise the column layout gets broken!
        if ($widget->hasRowGroups() === true) {
            $widget->getRowGrouper()->getGroupByColumn()->setHidden(true);
        }
        
        if ($searchGrp = $widget->getToolbarMain()->getButtonGroupForSearchActions()) {
            $this->addButtonToToggleHeaderFilters($searchGrp, 1);
        }
        // WORKAROUND for tables with a header panel getting too high inside a tab when that tab is 
        // selected for the first time. This can be fixed by resizing the table whenever the tab is
        // selected. However, the regular buildJsResize() slows down switching tabs as it seems to
        // get performed synchronously - that is why we wrap it in a setTimeout() here.
        $configurator = $widget->getConfiguratorWidget();
        if ($configurator->hasFilters() && $configurator->getFilterTab()->countWidgetsVisible() > 0 && ($containerTab = $widget->getParentByClass(Tab::class)) && $containerTab->isFilledBySingleWidget()) {
            $tabsEl = $this->getFacade()->getElement($containerTab->getParent());
            if ($tabsEl instanceof EuiTabs) {
                $tabsEl->addOnTabSelectScript("setTimeout(function(){ $('#{$this->getId()}').datagrid('resize') }, 0);", $containerTab);
            }
        }
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::getElementType()
     */
    public function getElementType() : ?string
    {
        return 'datagrid';
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildCssElementClass()
     */
    public function buildCssElementClass()
    {
        $classes = parent::buildCssElementClass() . ' exf-data-widget';
        $widget = $this->getWidget();        
        if ($widget->hasParent() && $widget->getParent()->isFilledBySingleWidget()) {
            $classes .= ' exf-container-filler';
        }
        return $classes;
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildHtml()
     */
    public function buildHtml()
    {
        $output .= <<<HTML
            <{$this->getBaseHtmlElement()} id="{$this->getId()}"></{$this->getBaseHtmlElement()}>
            {$this->buildHtmlTableHeader()}
HTML;
        
        return $this->buildHtmlGridItemWrapper($output);
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJs()
     */
    public function buildJs()
    {
        $widget = $this->getWidget();
        
        $configurator_element = $this->getFacade()->getElement($widget->getConfiguratorWidget());
        $setupInitJs = '';
        $configurator = $widget->getConfiguratorWidget();
        if ($configurator instanceof iSupportWidgetSetups && $configurator->hasSetups()) {
            $setupInitJs = 'exfSetupManager.init?.(' . $this->escapeString($this->getWorkbench()->getInstallationName()) . ');';
        }
        
        $this->addOnBeforeLoad($this->buildJsOnBeforeLoadAddConfiguratorData());
        
        // Build JS for the editors
        $editorsInit = '';
        if ($this->isEditable()) {
            foreach ($this->getEditors() as $editor) {
                $editorsInit .= $editor->buildJsInlineEditorInit();
            }
        }
        
        // Need to build the autoload disabler BEFORE the grid head is combiled, to make sure
        // the autoload disabler can hook to onXXX events.
        $autoloadInit = $this->buildJsAutoloadDisabler();
        
        $grid_head = '';
        
        // Add row details (expandable rows) if required
        if ($widget->hasRowDetails()) {
            $grid_head .= $this->buildJsInitOptionsRowDetails();
        }
        
        // group rows if required
        if ($widget->hasRowGroups()) {
            $grid_head .= $this->buildJsInitOptionsRowGroups();
        }
        
        // Add editors
        $editorFunctions = '';
        if ($this->isEditable()) {
            $editorFunctions .= $this->buildJsEditableGridFunctions();
        }
        
        // Add scripts for layouting and resizing
        $grid_head .= $this->buildJsInitOptionsLayouter();
        
        // get the standard params for grids and put them before the custom grid head
        $grid_head = $this->buildJsInitOptions() . $grid_head;
        
        return parent::buildJs() . <<<JS

{$setupInitJs}

// Add Scripts for the configurator widget first as they may be needed for the others   
{$configurator_element->buildJsForPanelHeader()}

$(setTimeout(function(){
    
    {$editorsInit}

    {$autoloadInit}
    
    // Init the table
    $('#{$this->getId()}').data('_prevExpanded', []);
    $("#{$this->getId()}").{$this->getElementType()}({ {$grid_head} });
    {$this->buildJsHeaderFilterInit()}

    {$this->buildJsInitPager()}

    {$this->buildJsContextMenu()}

    {$this->buildJsSetupAutoApply()}

}, 0));

{$editorFunctions}

{$this->buildJsButtons()}

JS;
    }

    public function buildJsEditModeEnabler()
    {
        return '
					var rows = $(this).' . $this->getElementType() . '("getRows");
					for (var i=0; i<rows.length; i++){
						$(this).' . $this->getElementType() . '("beginEdit", i);
					}
				';
    }

    /**
     * Returns the first selected value by default, or the addressed loaded row.
     * Explicit selected/loaded-row coordinates aggregate decoded column values.
     *
     * {@inheritDoc}
     * @see EuiAbstractElement::buildJsValueGetter()
     */
    public function buildJsValueGetter(string|WidgetLinkCoordinateInterface|null $coord = null): string
    {
        $coord = WidgetLinkFactory::createCoordinateFromAnything($coord);
        $this->validateValueGetterCoordinate($coord);
        $col = $coord->findColumn($this->getWidget());
        if ($col === null) {
            if ($coord->getColumnCoordinate() === null) {
                throw new WidgetCoordinateUnresolvableError($this->getWidget(), $coord, 'Cannot get value from coordinate "' . $coord->__toString() .'" - no column specified and widget has no default UID column.');
            }
            throw new WidgetCoordinateUnresolvableError($this->getWidget(), $coord, 'Cannot create a value getter: column "' . $coord->getColumnCoordinate() . '" not found.');
        }
        $columnJs = json_encode($col->getDataColumnName());
        $aggregate = $coord->hasAggregator() || $coord->isTargetingSelection() === true || $coord->isTargetingLoadedRows() === true;
        if ($coord->isTargetingRowNumber()) {
            $getRowsJs = "[jqSelf.{$this->getElementType()}('getRows')[{$coord->getRowCoordinate()}]].filter(function(oRow) { return oRow !== undefined; })";
        } elseif ($coord->isTargetingLoadedRows() === true) {
            $getRowsJs = "jqSelf.{$this->getElementType()}('getRows')";
        } else {
            $getRowsJs = "jqSelf.{$this->getElementType()}('getSelections')";
        }
        $valueJs = $aggregate
            ? $this->buildJsAggregateColumnValues('aRows', $col, $coord)
            : "(aRows[0] === undefined || aRows[0][{$columnJs}] === undefined || aRows[0][{$columnJs}] === null ? '' : aRows[0][{$columnJs}])";
        $editorValueJs = '';
        if ($coord->getRowCoordinate() !== null && $this->isEditable()) {
            $editorValueJs = <<<JS
        var iRow = jqSelf.{$this->getElementType()}('getRowIndex', oRow);
        var oEditor = iRow < 0 ? null : jqSelf.{$this->getElementType()}('getEditor', {index: iRow, field: {$columnJs}});
        if (oEditor && oEditor.actions && typeof oEditor.actions.getValue === 'function') {
            oDecoded[{$columnJs}] = oEditor.actions.getValue(oEditor.target);
            return oDecoded;
        }
JS;
        }

        // Table data is HTML-escaped. Decode strings before aggregation without coercing numbers/booleans.
        // NOTE: there are cases, when the datagrid is only partially initialized, so `.datagrid`
        // is not undefined, but the row getters still result in errors. This is why the specific
        // error thrown in this situation is caught and turned into an empty response below.
        // This happenes for example in tables that are referenced by filters of other tables.
        return <<<JS
(function(){
    var jqSelf = $('#{$this->getId()}');
    var aRows = [];
    if (jqSelf.{$this->getElementType()} === undefined) {
        return '';
    }
    try {
        aRows = {$getRowsJs} || [];
    } catch (e) {
        if (e.message === "Cannot read properties of undefined (reading 'options')") {
            return '';
        }
        throw e;
    }
    aRows = aRows.map(function(oRow) {
        var oDecoded = Object.assign({}, oRow);
        {$editorValueJs}
        var mValue = oDecoded[{$columnJs}];
        if (typeof mValue === 'string') {
            oDecoded[{$columnJs}] = exfTools.string.htmlUnescape(mValue);
        }
        return oDecoded;
    });
    return {$valueJs};
})()
JS;
    }

    /**
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::validateValueGetterCoordinate()
     */
    protected function validateValueGetterCoordinate(WidgetLinkCoordinateInterface $coord) : void
    {
        $this->validateDataValueGetterCoordinate($coord);
    }

    public function buildJsChangesGetter(bool $onlyVisible = false) : string
    {
        if ($this->isEditable()) {
            $output = $this->buildJsFunctionPrefix() . "getChanges()";
        } else {
            $output = "[]";
        }
        return $output;
    }

    public function buildJsDataGetter(ActionInterface $action = null)
    {
        $widget = $this->getWidget();
        $dataObj = $this->getMetaObjectForDataGetter($action);
        $rows = '';
        $filters = '';
        
        switch (true) {
            case $action === null:
                $rows = "$('#" . $this->getId() . "')." . $this->getElementType() . "('getData').rows";
                break;
            case $action instanceof iReadData:
                // If we are reading, than we need the special data from the configurator 
                // widget: filters, sorters, etc.
                return $this->getFacade()->getElement($widget->getConfiguratorWidget())->buildJsDataGetter($action);
            case $this->isEditable():
                // Build the row data from the table
                switch (true) {
                    case $dataObj->is($widget->getMetaObject()) === true:
                    case $action->getInputMapper($widget->getMetaObject()) !== null:
                        if ($widget->getMultiSelect()) {
                            $rows = "$('#" . $this->getId() . "')." . $this->getElementType() . "('getSelections').length > 0 ? $('#" . $this->getId() . "')." . $this->getElementType() . "('getSelections') : " . $this->buildJsFunctionPrefix() . "getChanges()";
                        } else {
                            $rows = $this->buildJsFunctionPrefix() . "getChanges()";
                        }
                        break 2;
                    default:
                        // If the data is intended for another object, make it a nested data sheet
                        // If the action is based on the same object as the widget's parent, use the widget's
                        // logic to find the relation to the parent. Otherwise try to find a relation to the
                        // action's object and throw an error if this fails.
                        if ($widget->hasParent() && $dataObj->is($widget->getParent()->getMetaObject()) && $relPath = $widget->getObjectRelationPathFromParent()) {
                            $relAlias = $relPath->toString();
                        } elseif ($relPath = $dataObj->findRelationPath($widget->getMetaObject())) {
                            $relAlias = $relPath->toString();
                        }
                        
                        if ($relAlias === null || $relAlias === '') {
                            throw new WidgetLogicError($widget, 'Cannot use editable table with object "' . $widget->getMetaObject()->getName() . '" (alias ' . $widget->getMetaObject()->getAliasWithNamespace() . ') as input widget for action "' . $action->getName() . '" with object "' . $dataObj->getName() . '" (alias ' . $dataObj->getAliasWithNamespace() . '): no forward relation could be found from action object to widget object!', '7B7KU9Q');
                        }
                        $nestedRowsJs = $this->buildJsActionRowsProjection($this->buildJsFunctionPrefix() . 'getDataRows()');
                        return <<<JS
        
            {
                oId: '{$dataObj->getId()}', 
                rows: [
                    {
                        '{$relAlias}': {
                            oId: '{$widget->getMetaObject()->getId()}', 
                            rows: {$nestedRowsJs}
                        }
                    }
                ]
            }

JS;
            }
            default:
                $rows = "$('#" . $this->getId() . "')." . $this->getElementType() . "('getSelections')";
        }
        if ($action !== null && $rows !== '') {
            $rows = $this->buildJsActionRowsProjection($rows);
        }
        return "{oId: '" . $widget->getMetaObject()->getId() . "'" . ($rows ? ", rows: " . $rows : '') . ($filters ? ", filters: " . $filters : "") . "}";
    }

    /**
     * Removes non-action columns without allowing filtered PHP keys to change the JavaScript data type.
     *
     * WHY REINDEX: action column filtering can leave numeric key gaps. PHP encodes such arrays as
     * objects, but the generated JavaScript requires an array for forEach(). Reindexing keeps edit
     * actions working regardless of which internal table columns were filtered out.
     *
     * @param string $rowsJs
     * @return string
     */
    protected function buildJsActionRowsProjection(string $rowsJs) : string
    {
        $actionColumnsJs = json_encode(array_values($this->getWidget()->getActionDataColumnNames()));

        return <<<JS
(function(aRows, oColumns){
    return (aRows || []).map(function(oRow){
        var oActionRow = {};
        Object.values(oColumns).forEach(sColumn => {
            if (Object.prototype.hasOwnProperty.call(oRow, sColumn)) {
                oActionRow[sColumn] = oRow[sColumn];
            }
        });
        return oActionRow;
    });
})({$rowsJs}, {$actionColumnsJs})
JS;
    }

    /**
     *
     * {@inheritdoc}
     *
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsRefresh()
     */
    public function buildJsRefresh($keep_pagination_position = false)
    {
        return '$("#' . $this->getId() . '").' . $this->getElementType() . '("' . ($keep_pagination_position ? 'reload' : 'load') .'")';
    }

    /**
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\JqueryDataTableTrait::buildJsResetter()
     */
    public function buildJsResetter() : string
    {
        $configuratorElement = $this->getFacade()->getElement($this->getWidget()->getConfiguratorWidget());
        return $this->buildJsDataResetter()
            . "; $('#{$this->getId()}').{$this->getElementType()}('removeFilterRule');"
            . '; try {' . $configuratorElement->buildJsResetter()
            . '} finally {' . $this->buildJsRefresh() . ';}';
    }

    /**
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsCallFunction()
     */
    public function buildJsCallFunction(string $functionName = null, array $parameters = [], ?string $jsRequestData = null) : string
    {
        $setupFunctionJs = $this->buildJsCallFunctionForSetup($functionName, $parameters, $jsRequestData);
        if ($setupFunctionJs !== null) {
            return $setupFunctionJs;
        }

        return parent::buildJsCallFunction($functionName, $parameters, $jsRequestData);
    }

    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildHtmlHeadTags()
     */
    public function buildHtmlHeadTags()
    {
        $facade = $this->getFacade();
        $includes = parent::buildHtmlHeadTags();
        $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToVendorFile('exface/jeasyuifacade/Facades/js/jeasyui/extensions/datagrid-filter/datagrid-filter.js') . '"></script>';
        $configurator = $this->getWidget()->getConfiguratorWidget();
        if ($configurator instanceof iSupportWidgetSetups && $configurator->hasSetups()) {
            $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToVendorFile('npm-asset/dexie/dist/dexie.min.js') . '"></script>';
            $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToVendorFile('exface/jeasyuifacade/Facades/js/exfSetupManager.js') . '"></script>';
        }
        // Row details view
        if ($this->getWidget()->hasRowDetails()) {
            $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToSource('LIBS.JEASYUI.EXTENSIONS.DATAGRID_DETAILVIEW') . '"></script>';
        }
        if ($this->getWidget()->hasRowGroups()){
            $includes[] = '<script type="text/javascript" src="' . $facade->buildUrlToSource('LIBS.JEASYUI.EXTENSIONS.DATAGRID_GROUPVIEW') . '"></script>';
        }
        return $includes;
    }



    /**
     * Adds a button that toggles the configured datagrid's header filter row.
     *
     * @param ButtonGroup $buttonGroup
     * @param int $position
     * @param string $onFinishedJs
     * @return \exface\Core\Widgets\Button
     */
    public function addButtonToToggleHeaderFilters(ButtonGroup $buttonGroup, int $position = 0, string $onFinishedJs = '')
    {
        $configurator = $this->getWidget()->getConfiguratorWidget();
        $configuratorEl = $this->getFacade()->getElement($configurator);
        
        /** @var \exface\Core\Widgets\Button $filterButton */
        $filterButton = WidgetFactory::createFromUxon($configurator->getPage(), new UxonObject([
            'widget_type' => 'Button',
            'id' => $this->getIdOfHeaderFilterButton($this->getId()),
            'action' => [
                'alias' => 'exface.Core.CustomFacadeScript'
            ],
            'icon' => Icons::FILTER,
            'caption' => $this->translate('WIDGET.DATATABLE.HEADER_FILTER_TOGGLE'),
            'align' => 'right',
            'hide_caption' => true
        ]), $buttonGroup);
        $buttonGroup->addButton($filterButton, $position);

        /** @var \exface\Core\Actions\CustomFacadeScript $filterAction */
        $filterAction = $filterButton->getAction();
        $filterAction->setScript(<<<JS

    var jqTable = $('#{$this->getId()}');
    var bVisible = jqTable.datagrid('options').showFilterBar;
    jqTable.datagrid(bVisible ? 'hideFilterBar' : 'showFilterBar');
    {$onFinishedJs}

JS);
        return $filterButton;
    }

    /**
     * Builds the hidden header filter row and its canonical comparator menu.
     *
     * @return string
     */
    protected function buildJsHeaderFilterInit() : string
    {
        $translator = $this->getWorkbench()->getCoreApp()->getTranslator();
        $operators = [];
        foreach ([
            'IS' => ComparatorDataType::IS,
            'IS_NOT' => ComparatorDataType::IS_NOT,
            'EQUALS' => ComparatorDataType::EQUALS,
            'EQUALS_NOT' => ComparatorDataType::EQUALS_NOT,
            'LESS_THAN' => ComparatorDataType::LESS_THAN,
            'LESS_THAN_OR_EQUALS' => ComparatorDataType::LESS_THAN_OR_EQUALS,
            'GREATER_THAN' => ComparatorDataType::GREATER_THAN,
            'GREATER_THAN_OR_EQUALS' => ComparatorDataType::GREATER_THAN_OR_EQUALS,
            'IN' => ComparatorDataType::IN,
            'NOT_IN' => ComparatorDataType::NOT_IN,
            'BETWEEN' => ComparatorDataType::BETWEEN,
        ] as $constant => $comparator) {
            $operators[$comparator] = [
                'text' => $translator->translate('GLOBAL.COMPARATOR.' . $constant . '_NAME'),
                'hint' => $translator->translate('GLOBAL.COMPARATOR.' . $constant . '_HINT'),
                'symbol' => $comparator,
            ];
        }

        $filters = [];
        foreach ($this->getWidget()->getColumns() as $col) {
            if (! $col->isFilterable() || ! $col->isBoundToAttribute()) {
                $filters[] = [
                    'field' => $col->getDataColumnName(),
                    'type' => 'label',
                    'options' => new \stdClass(),
                ];
                continue;
            }
            $filters[] = [
                'field' => $col->getDataColumnName(),
                'type' => 'text',
                'op' => array_keys($operators),
                'defaultFilterOperator' => ComparatorDataType::IS,
                'options' => new \stdClass(),
            ];
        }

        $operatorsJs = json_encode($operators, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $filtersJs = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return <<<JS

    (function(jqTable){
        var oOptions = jqTable.{$this->getElementType()}('options');
        var oOperators = {$operatorsJs};
        oOperators.nofilter = oOptions.operators.nofilter;
        oOptions.operators = oOperators;
        oOptions.filterBtnIconCls = 'fa fa-filter';
        oOptions.filterMenuIconCls = 'fa fa-check';
        oOptions.filterBtnPosition = 'left';
        oOptions.filterDelay = 0;
        oOptions.remoteFilter = true;
        oOptions.clientPaging = false;
        oOptions.showFilterBar = false;
        jqTable.datagrid('options').showFilterBar = false;
        jqTable.datagrid('enableFilter', {$filtersJs});
    })($('#{$this->getId()}'));
JS;
    }

    /**
     *
     * {@inheritdoc}
     *
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::getHeight()
     */
    public function getHeight()
    {
        // Die Hoehe der DataTable passt sich nicht automatisch dem Inhalt an. Wenn sie also
        // nicht den gesamten Container ausfuellt, kollabiert sie so dass die Datensaetze nicht
        // mehr sichtbar sind (nur noch Header und Footer). Deshalb wird hier die Hoehe der
        // DataTable gesetzt, wenn sie nicht definiert ist, und sie nicht alleine im Container
        // ist.
        $widget = $this->getWidget();
        
        if ($widget->getHeight()->isUndefined() && ($containerWidget = $widget->getParentByClass('exface\\Core\\Interfaces\\Widgets\\iContainOtherWidgets')) && ($containerWidget->countWidgetsVisible() > 1)) {
            $widget->setHeight($this->getFacade()->getConfig()->getOption('WIDGET.DATATABLE.HEIGHT_DEFAULT'));
        }
        return parent::getHeight();
    }
    
    /* TODO replace getHeight() by this method. It did not work for some reason.
    protected function buildCssHeightDefaultValue()
    {
        $widget = $this->getWidget();
        if ($default_height = $this->getFacade()->getConfig()->getOption('WIDGET.DATATABLE.HEIGHT_DEFAULT')) {
            // Die Hoehe der DataTable passt sich nicht automatisch dem Inhalt an. Wenn sie also
            // nicht den gesamten Container ausfuellt, kollabiert sie so dass die Datensaetze nicht
            // mehr sichtbar sind (nur noch Header und Footer). Deshalb wird hier die Hoehe der
            // DataTable gesetzt, wenn sie nicht definiert ist, und sie nicht alleine im Container
            // ist.
            if ($containerWidget = $widget->getParentByClass('exface\\Core\\Interfaces\\Widgets\\iContainOtherWidgets') && $containerWidget->countWidgetsVisible() > 1) {
                return ($this->getHeightRelativeUnit() * $default_height) . 'px';
            }
        }
        return 'auto';
    }*/
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsInitOptionsColumn()
     */
    protected function buildJsInitOptionsColumn(DataColumn $col){
        $editor = $this->getEditors()[$col->getId()] ?? null;
        $output = parent::buildJsInitOptionsColumn($col);
        if ($editor) {
            $optionsJs = $editor->buildJsInitOptions();
            if ($this->coordinateChangeScripts !== []) {
                $optionsJs = $this->buildJsCoordinateEditorOptions($optionsJs, $col->getDataColumnName());
            } elseif ($optionsJs !== '') {
                $optionsJs = '{' . $optionsJs . '}';
            }
            $output .= "\n                        " . ', editor: {type: "' . $editor->getElementType() . '"' . ($optionsJs !== '' ? ', options: ' . $optionsJs : '') . '}';
        }
        return $output;
    }
    
    public function buildJsInitOptionsHead()
    {
        $widget = $this->getWidget();
        $configurator_element = $this->getFacade()->getElement($widget->getConfiguratorWidget());
        $this->registerPaginationFixer();
        
        // Add single-result action to onLoadSuccess
        if (($singleResultButton = $this->getWidget()->getButtons(function($btn) {return ($btn instanceof DataButton) && $btn->isBoundToSingleResult() === true;})[0]) || $this->getWidget()->getSelectSingleResult()) {
            $buttonClickJs = '';
            if ($singleResultButton) {
                $buttonClickJs = <<<JS
                
                            if (lastRow === undefined || {$this->buildJsRowCompare('curRow', 'lastRow')} === false){                                
                                jqSelf.data("_singleResultActionPerformedFor", curRow);
                                {$this->getFacade()->getElement($singleResultButton)->buildJsClickFunction()};
                            }
JS;
            }
            $singleResultJs = <<<JS
            
                        if (data.rows.length === 1) {
                            var curRow = jqSelf.{$this->getElementType()}("getRows")[0];
                            jqSelf.{$this->getElementType()}("selectRow", 0);
                            var lastRow = jqSelf.data("_singleResultActionPerformedFor");
                            if (lastRow === undefined || {$this->buildJsRowCompare('curRow', 'lastRow')} === false){                                
                                (function(curRow) {{$this->buildJsOnChangeScript('curRow', '0')}})(curRow);
                            }
                            {$buttonClickJs}                            
                        } else {
                            jqSelf.data("_singleResultActionPerformedFor", {});
                        }
                        
JS;
            $this->addOnLoadSuccess($singleResultJs);
        }
        
        // Add empty result message to onLoadSuccess
        $emptyResultJs = <<<JS
        
                        if (data && data.rows && data.rows.length === 0 && data.total != undefined) {
                            if (! {$configurator_element->buildJsValidator()}) {
                                // Message if any required filters are invalid.
                                {$this->buildJsAutoloadDisabledMessageShow($widget->getEmptyTextIfInvalidFilters())}
                            } else {
                                // Message if result was just empty.
                                {$this->buildJsAutoloadDisabledMessageShow($widget->getEmptyText())}
                            }
                        } else {
                            {$this->buildJsAutoloadDisabledMessageHide()};
                        }
                        
JS;
        $this->addOnLoadSuccess($emptyResultJs);
        
        $grid_head = parent::buildJsInitOptionsHead();
        
        $grid_head .= $this->buildJsInitOptionOnClickRow();
        $grid_head .= $this->buildJsInitOptionOnDblClickRow();
        $grid_head .= $this->buildJsInitOptionOnContxtMenu();
        
        $onChangeScript = $this->buildJsOnChangeScript('row', 'index');
        $grid_head .= ($this->getOnChangeScript() ? ", onClickRow: function(index, row){{$onChangeScript}}, onSelect: function(index, row){{$onChangeScript}}" : '');
        $grid_head .= $this->buildJsCoordinateAfterEditOption();
        $configurator = $widget->getConfiguratorWidget();
        $showSetupCaption = ! $widget->getHideCaption() && $configurator instanceof iSupportWidgetSetups && $configurator->hasSetups();
        $caption = $widget->getCaption() ?: $widget->getMetaObject()->getName();
        $grid_head .= (! $widget->getHideCaption() && ($widget->getCaption() || $showSetupCaption) ? ', title: "' . str_replace('"', '\"', $caption) . '"' : '');
        
        // TODO emptyMsg removed on purpose - the onLoadSuccess handler above shows context-aware messages
        // (empty result vs. invalid filters) via the same .datagrid-empty node. The only case not covered
        // is a purely client-side empty state without a load event (e.g. all rows removed in an editable
        // grid) - hook buildJsAutoloadDisabledMessageShow()/...Hide() into those client events instead.
        
        //$grid_head .= ', emptyMsg : ' . json_encode($widget->getEmptyText());
        
        return $grid_head;
    }
    
    /**
     * Builds the row double-click handler and clears incidental text selection when an action runs.
     */
    protected function buildJsInitOptionOnDblClickRow() : string
    {
        $dblclick_buttons = $this->getWidget()->getButtonsBoundToMouseAction(EXF_MOUSE_ACTION_DOUBLE_CLICK);
        if (! empty($dblclick_buttons)) {
            $js = '';
            // If there are multiple buttons bound to double-click, "click" the first and see if
            // the function returns `false`. If so, the action was not performed and, thus, we
            // can continue with the next action - and so on.
            foreach ($dblclick_buttons as $btn) {
                $btnEl = $this->getFacade()->getElement($btn);
                $js .= <<<JS

                        if ({$btnEl->buildJsClickFunctionName()}() !== false) {
                            const oSelection = this.ownerDocument.getSelection();
                            if (oSelection?.rangeCount && !oSelection.isCollapsed) {
                                const domRow = $(oSelection.getRangeAt(0).commonAncestorContainer).closest('tr.datagrid-row')[0];
                                if (domRow?.getAttribute('datagrid-row-index') === String(index)
                                    && domRow.closest('.datagrid-wrap') === $(this).{$this->getElementType()}('getPanel')[0]) {
                                    oSelection.removeAllRanges();
                                }
                            }
                            return;
                        }
JS;
            }
            return <<<JS
, onDblClickRow: function(index, row) {
                        $('#{$this->getId()}')
                            .{$this->getElementType()}('unselectAll')
                            .{$this->getElementType()}('selectRow', index);
                        {$js}
                    }
JS;
        }
        return '';
    }
    
    protected function buildJsInitOptionOnContxtMenu() : string
    {
        $widget = $this->getWidget();
        // Right click actions or context menu
        if ($rightclick_button = $widget->getButtonsBoundToMouseAction(EXF_MOUSE_ACTION_RIGHT_CLICK)[0]) {
            return ', onRowContextMenu: function(index, row) {' . $this->getFacade()->getElement($rightclick_button)->buildJsClickFunction() . '}';
        } else {
            // Context menu
            if ($widget->getContextMenuEnabled()) {
                return ", onRowContextMenu: function(e, index, row) {
                        var jqCtxtMenu = $('#{$this->getIdOfContextMenu()}');
                        var jqCtxtCopy = jqCtxtMenu.find('.exf-menu-clipboard-copy');
                        var mCellValue = $(e.target).text();
    					e.preventDefault();
    					e.stopPropagation();

                        if (index >= 0){
    					   $(this).{$this->getElementType()}('selectRow', index);
                        }

                        jqCtxtCopy.off('click')
                        if (navigator.clipboard && mCellValue !== undefined && mCellValue !== '' && mCellValue !== null) {
                            jqCtxtMenu.menu('enableItem', jqCtxtCopy);
                            jqCtxtCopy.on('click', function(){
                                navigator.clipboard.writeText(mCellValue);
                            });
                        } else {
                            jqCtxtMenu.menu('disableItem', jqCtxtCopy);
                        }
    	                jqCtxtMenu.menu('show', {
    	                    left: e.pageX,
    	                    top: e.pageY
    	                });
    	                return false;
    				}";
            }
        }
        return '';
    }
    
    protected function buildJsInitOptionOnClickRow() : string
    {
        // Left click actions. Currently only supports one double click action - the first one in the list of buttons
        if ($leftclick_button = $this->getWidget()->getButtonsBoundToMouseAction(EXF_MOUSE_ACTION_LEFT_CLICK)[0]) {
            return ', onClickRow: function(index, row) {' . $this->getFacade()->getElement($leftclick_button)->buildJsClickFunction() . '}';
        }
        return '';
    }
    
    protected function buildJsInitOptionsRowDetails()
    {
        $widget = $this->getWidget();
        $grid_head = '';
        
        $this->addOnLoadSuccess(<<<JS
                    
                    (function(jqSelf, oData){
                        var aPrevExpanded = jqSelf.data('_prevExpanded');
						var aNewExpanded = [];
                        (oData.rows || []).forEach(function(oRow, i) {
                            for (var p = 0; p < aPrevExpanded.length; p++) {
                                if ({$this->buildJsRowCompare('oRow', 'aPrevExpanded[p]')}) {
                                    jqSelf.datagrid('expandRow', i);
									aNewExpanded.push(oRow);
									return;
                                } 
                            }
                        });
                        jqSelf.data('_prevExpanded', aNewExpanded);
                    })(jqSelf, data);
JS);
        
        // Create a detail container
        /* @var $details \exface\Core\Widgets\container */
        $details = $widget->getRowDetailsContainer();
        $details_element = $this->getFacade()->getElement($widget->getRowDetailsContainer());
        $details_height = (! $details->getHeight()->isUndefined() ? ", height: '" . $details_element->getHeight() . "'" : "");
        if ($widget->hasUidColumn()) {
            $rowUid = "'{$widget->getUidColumn()->getDataColumnName()}': row['{$widget->getUidColumn()->getDataColumnName()}']";
        } else {
            $rowUid = '';
        }
        
        
        // Add the needed options to our datagrid
        
        // TODO call `fixDetailRowHeight` when the details panel is resized instead of onLoad. For some reason, onLoad
        // happens AFTER onResize and no event could be found so far, that is fired after everything is rendered.
        $grid_head .= <<<JS
    				, view: detailview
    				, detailFormatter: function(index,row){
    					return '<div id="{$details_element->getId()}_' + row['{$widget->getUidColumn()->getDataColumnName()}'] + '"></div>';
    				}
                    , onExpandRow: function(index,row){
                        $('#{$this->getId()}').data('_prevExpanded').push(row);
    					$('#{$details_element->getId()}_'+row.{$widget->getMetaObject()->getUidAttributeAlias()}).panel({
    		            	border: false,
                            href: "{$this->getAjaxUrl()}",
    						method: 'post',
    						queryParams: {
    							action: '{$widget->getRowDetailsAction()}',
    							resource: '{$widget->getPage()->getAliasWithNamespace()}',
    							element: '{$details->getId()}',
                                exfrid: row['{$widget->getUidColumn()->getDataColumnName()}'],
    							prefill: {
    								oId: "{$widget->getMetaObject()->getId()}",
    								rows:[
    									{ {$rowUid} }
    								],
    								filters: {$this->buildJsDataFilters()}
    							}
    						},
    						onLoad: function(){
                                var jqPanel = $(this);
    		                	var index = jqPanel.parents('tr').prev().attr('datagrid-row-index');
                                setTimeout(function(){
                                    $('#{$this->getId()}').{$this->getElementType()}('fixDetailRowHeight', index);
                                }, 1000);
    		            	},
    		                onLoadError: function(response){
    		                	{$this->buildJsShowErrorAjax('response')}
    						}, 
                            onResize: function(){
                                var jqPanel = $(this);
                               	var index = jqPanel.parents('tr').prev().attr('datagrid-row-index');
                                setTimeout(function(){
                                   $('#{$this->getId()}').{$this->getElementType()}('fixDetailRowHeight', index);
                                }, 0);
                         	}
    		         	    {$details_height}
    					});
    				}
                    , onCollapseRow: function(index,row){
                        var i = $('#{$this->getId()}').data('_prevExpanded').indexOf(row);
                        if (i > -1) {
                            $('#{$this->getId()}').data('_prevExpanded').splice(i, 1);
                        }
                    }
JS;
        
	    return $grid_head; 
    }
    
    /**
     * TODO keep groups expanded/collapsed after refresh - similarly to buildJsInitOptionsRowDetails()
     * The trouble here is that the groupview does not provide any row refs with the
     * onExpandGroup/onCollapseGroup events. However, the rows should be accessible via
     * `$(this).datagrid('options').view.groups[groupIndex].rows`
     * 
     * @return string
     */
    protected function buildJsInitOptionsRowGroups()
    {
        $grid_head = '';
        $grouper = $this->getWidget()->getRowGrouper();
        
        // groupView options
        $prefix = ! $grouper->getHideCaption() ? "'" . $grouper->getCaption() . " ' + " : '';
        $counter = $grouper->getShowCounter() ? " + ' (' + rows.length + ')'" : "";
        $formatter = $this->getFacade()->getDataTypeFormatter($grouper->getGroupByColumn()->getDataType());
        $value = $formatter->buildJsFormatter("(value || '{$grouper->getEmptyText()}')");
        if (! $grouper->getHideCaption()) {
            $value = "'\"' + $value + '\"'";
        }
        $grid_head .= <<<JS

                    , view: groupview
                    , groupField: '{$grouper->getGroupByColumn()->getDataColumnName()}'
                    , groupFormatter: function(value,rows){ 
                        return {$prefix}{$value}{$counter};
                    }
JS;
        
        switch ($grouper->getExpandGroups()) {
            case DataRowGrouper::EXPAND_NO_GROUPS:
                $this->addOnLoadSuccess("$('#" . $this->getId() . "')." . $this->getElementType() . "('collapseGroup');");
                break;
            case DataRowGrouper::EXPAND_FIRST_GROUP:
                $this->addOnLoadSuccess("$('#" . $this->getId() . "')." . $this->getElementType() . "('expandGroup', 0);");
                break;
        }
        return $grid_head;
    }
    
    protected function buildJsEditableGridFunctions()
    {
        $output = '';
        $widget = $this->getWidget();
        
        $changes_col_array = array();
        $this->addOnLoadSuccess($this->buildJsEditModeEnabler());
        // add data and changes getter if the grid is editable
        // TODO editable grids can end up empty via client-side row removal (no load event fires), so the
        // onLoadSuccess empty-message handler never runs. Call buildJsAutoloadDisabledMessageShow()/...Hide()
        // from the row-delete/insert handlers here to keep the empty message in sync in those cases.
        $output .= <<<JS

						function {$this->buildJsFunctionPrefix()}getDataRows(){
							var data = [];
							var jqTable = $('#{$this->getId()}');
							var rows = jqTable.{$this->getElementType()}('getRows');
                            for (var i=0; i<rows.length; i++){
								jqTable.{$this->getElementType()}('endEdit', i);
								data[jqTable.{$this->getElementType()}('getRowIndex', rows[i])] = rows[i];
							}
							return data;
						}
JS;
        
        foreach ($this->getEditors() as $col_id => $editor) {
            $col = $widget->getColumn($col_id);
            
            // Skip editors for columns, that are not attributes
            if (! $col->isBoundToAttribute()) {
                $changes_col_array[] = $col->getDataColumnName();
                continue;
            }
            
            // For all other editors, that belong to related attributes, add some JS to update all rows with that
            // attribute, once the value of one of them changes. This makes sure, that the value of a related attribute
            // is the same, even if it is shown in multiple rows at all times!
            $rel_path = $col->getAttribute()->getRelationPath();
            if ($rel_path && ! $rel_path->isEmpty()) {
                $commonKeyAlias = $rel_path->getRelationLast()->getRightKeyAttribute(true)->getAliasWithRelationPath();
                if ($commonKeyCol = $widget->getColumnByAttributeAlias($commonKeyAlias)) {
                    $commonKeyColName = $commonKeyCol->getDataColumnName();
                    $this->addOnLoadSuccess("$('td[field=\'" . $col->getDataColumnName() . "\'] input').change(function(){
    					var rows = $('#" . $this->getId() . "')." . $this->getElementType() . "('getRows');
                        var thisRowIdx = $(this).parents('tr.datagrid-row').attr('datagrid-row-index');
    					var thisRowUID = rows[thisRowIdx]['" . $commonKeyColName . "'];
                        var val = $(this).{$editor->buildJsValueGetterMethod()};
    					for (var i=0; i<rows.length; i++) {
    						if (rows[i]['" . $commonKeyColName . "'] == thisRowUID){
    							var ed = $('#" . $this->getId() . "')." . $this->getElementType() . "('getEditor', {index: i, field: '" . $col->getDataColumnName() . "'});
    							var ed$ = $(ed.target);
                                if (val != ed$.{$editor->buildJsValueGetterMethod()}) {
                                    ed$." . $editor->buildJsValueSetterMethod("val") . ";
                                }
    						}
    					}
    				});");
                }
            }
            
            $changes_col_array[] = $col->getDataColumnName();
        }
        
        $changes_cols = implode("','", $changes_col_array);
        
        if ($changes_cols){
            $changes_cols = "'" . $changes_cols . "'";
        }
            
        foreach ($widget->getColumnsWithSystemAttributes() as $col) {
            $changes_cols .= ",'" . $col->getDataColumnName() . "'";
        }
        $changes_cols = trim($changes_cols, ',');
        
        $output .= <<<JS

					function {$this->buildJsFunctionPrefix()}getChanges(){
						var data = [];
						var cols = [{$changes_cols}];
						var rowCount = $('#{$this->getId()}').{$this->getElementType()}('getRows').length;
						for (var i=0; i<rowCount; i++){
							$('#{$this->getId()}').{$this->getElementType()}('endEdit', i);
						}
						rows = $('#{$this->getId()}').{$this->getElementType()}('getChanges');
						for (var i=0; i<rows.length; i++){
							var row = {};
							for (var j=0; j<cols.length; j++){
								row[cols[j]] = rows[i][cols[j]];
							}
							data.push(row);
						}
						return data;
					}

JS;
        
        return $output;
    }
    
    /**
     * 
     * @return string
     */
    protected function buildJsInitOptionsLayouter()
    {
        $grid_head = '';
        
        // Auf manchen Seiten (z.B. Kundenreklamation) kam es nach dem Laden zu Fehlern im Layout
        // (Tabelle nimmt nicht den gesamten verfügbaren Raum ein -> weißer Rand darunter, Spalten-
        // Header sind schmaler als die Inhalte -> verschoben). Durch den Aufruf von "autoSizeColumn"
        // onResize wird das Layout nach dem Laden oder ausklappen der SideBar erneuert. (Auch
        // möglich wäre ein Aufruf von "resize" (dann werden aber die Spaltenbreiten nicht
        // korrigiert) oder "autoSizeColumn" onLoadSuccess ($this->addOnLoadSuccess()) und
        // onLoadError u.U. mit setTimeout()). Durch diese Aenderung wird das Layout leider etwas
        // traeger.
        $resize_function = $this->getOnResizeScript();
        $resize_function .= <<<JS

					$("#{$this->getId()}").{$this->getElementType()}("autoSizeColumn");
JS;
        $grid_head .= ', fit: ' . ($this->getFitOption() ? 'true' : 'false') . '
				, onResize: function(){' . $resize_function . '}';
        return $grid_head;
    }
    
    protected function buildJsInitPager()
    {
        $widget = $this->getWidget();
        $output = '';
        
        // Add buttons to the pager at the bottom of the datagrid
        $bottom_buttons = array();
        $bottom_buttons[] = <<<JS
                    
                    {
						iconCls:  "fa fa-square-o",
						title: "{$this->translate('WIDGET.DATATABLE.CLEAR_SELECTIONS')}",
						handler: function() { 
                            {$this->buildJsValueResetter()}
                        }
					}
JS;
        
        // If the top toolbar is hidden, add actions to the bottom toolbar
        if ($widget->getHideHeader() && ! $widget->getHideFooter() && $widget->hasButtons()) {
            foreach ($widget->getToolbars() as $toolbar) {
                foreach ($toolbar->getButtonGroups() as $button_group){
                    if ($toolbar->getIncludeSearchActions() && $button_group === $toolbar->getButtonGroupForSearchActions()){
                        continue;
                    }
                    if (! empty($bottom_buttons) && ! $button_group->isEmpty()){
                        $bottom_buttons[] = '"-"';
                    }
                    foreach ($button_group->getButtons() as $button){
                        if ($button->isHidden() || $button instanceof MenuButton){
                            continue;
                        }
                        
                        $bottom_buttons[] = '{
        					iconCls:  "' . $this->buildCssIconClass($button->getIcon()) . '",
        					title: "' . str_replace('"', '\"', $button->getCaption()) . '",
        					handler: ' . $this->getFacade()->getElement($button)->buildJsClickFunctionName() . '
        				}';
                    }
                }                
            }
        }
        
        // Add the help button in the bottom toolbar
        if (! $widget->getHideHelpButton()) {
            $output .= $this->getFacade()->buildJs($widget->getHelpButton());
            $bottom_buttons[] = '{
    						iconCls:  "fa fa-question-circle-o",
    						title: "' . $this->translate('HELP') . '",
    						handler: ' . $this->getFacade()->getElement($widget->getHelpButton())->buildJsClickFunctionName() . '
    					}';
        }
        
        if ($this->hasPager()) {
            $buttons = '';
            $layout = '';
            
            if (! empty($bottom_buttons)) {
                $buttons = '
                buttons: [
                    ' . implode(', ', $bottom_buttons) . '
                ],';
            }
            
            if (! $widget->isPaged()) {
                $layout = 'layout: ["info"],';
            }
            
            $output .= <<<JS

		var pager = $("#{$this->getId()}").{$this->getElementType()}("getPager");
		pager.pagination({
			{$buttons}
            {$layout}
		});
	    
JS;
        }
        
        return $output;
    }
    
    protected function registerPaginationFixer() : string
    {
        $modifyLoadedData = <<<JS

                    if (data.total === null) {
                        data.total = data.rows.length + data.offset + 1;
                        $(this).data("_totalRowCounterPlaceholder", data.total);
                    } else {
                        $(this).removeData("_totalRowCounterPlaceholder");
                    }

JS;
        
        $updatePager = <<<JS

                    if ((jqSelf.data("_totalRowCounterPlaceholder") !== undefined) && jqSelf.prop('nodeName') === 'TABLE') {
                        var pInfo = jqSelf.datagrid("getPager").find('.pagination-info');
                        pInfo.text(pInfo.text().replace(jqSelf.data("_totalRowCounterPlaceholder"), '?'));
                    }                         

JS;
        $this->addLoadFilterScript($modifyLoadedData);
        $this->addOnLoadSuccess($updatePager);
        return '';
    }
    
    /**
     * Returns a JS snippet, that empties the table (removes all rows).
     * 
     * @return string
     */
    protected function buildJsDataResetter() : string
    {
        return "$('#{$this->getId()}').{$this->getElementType()}('loadData', {rows: []});";
    }
    
    protected function buildJsOnBeforeLoadAddConfiguratorData(string $js_var_param = 'param') : string
    {
        /** @var EuiDataConfigurator $configuratorEl */
        $configuratorEl = $this->getFacade()->getElement($this->getWidget()->getConfiguratorWidget());
        $parentJs = parent::buildJsOnBeforeLoadAddConfiguratorData($js_var_param);

        return <<<JS

                    // Header filters are remote controls for the advanced search model.
                    var aHeaderFilterRules = jqself.{$this->getElementType()}('options').filterRules || [];
                    var aHeaderConditions = [];
                    aHeaderFilterRules.forEach(function(oRule){
                        var oColumn = jqself.{$this->getElementType()}('getColumnOption', oRule.field);
                        if (oColumn && oColumn._attributeAlias) {
                            aHeaderConditions.push({
                                expression: oColumn._attributeAlias,
                                comparator: oRule.op,
                                value: oRule.value
                            });
                        }
                    });
                    {$configuratorEl->buildJsSearchConditionsSetter('aHeaderConditions', $this->buildJsonForFilterableColumnAliases())}
                    delete {$js_var_param}.filterRules;

                    // Header sorters are remote controls for the configurator sorting model.
                    if ({$js_var_param}.sort !== undefined) {
                        var sortNames = {$js_var_param}.sort.split(',');
                        var sortOrders = String({$js_var_param}.order || '').split(',');
                        var sortAttrs = [];
                        var aHeaderSorters = [];
                        for (var i=0; i<sortNames.length; i++) {
                            colOpts = jqself.{$this->getElementType()}('getColumnOption', sortNames[i]);
                            sortAttrs.push(colOpts !== null ? colOpts['_attributeAlias'] : sortNames[i]);
                            aHeaderSorters.push({attribute_alias: sortAttrs[i], direction: (sortOrders[i] || 'asc').toUpperCase()});
                        }
                        {$js_var_param}.sortAttr = sortAttrs.join(',');
                        {$configuratorEl->buildJsSortersSetter('aHeaderSorters')}
                        delete {$js_var_param}.sort;
                        delete {$js_var_param}.order;
                    }

                    {$configuratorEl->buildJsConfiguratorBadgesUpdate()}

                    {$parentJs}

JS;
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsHeaderSortersReset()
     */
    public function buildJsHeaderSortersReset() : string
    {
        return <<<JS

                (function(){
                    var jqSelf = $('#{$this->getId()}');
                    // Removing `sortName` also removes the `sort` parameter from the next request
                    jqSelf.{$this->getElementType()}('options').sortName = null;
                    jqSelf.{$this->getElementType()}('getPanel').find('.datagrid-header div.datagrid-cell').removeClass('datagrid-sort-asc datagrid-sort-desc');
                })();

JS;
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsHeaderFiltersSet()
     */
    public function buildJsHeaderFiltersSet(string $aConditionsJs) : string
    {
        return <<<JS

                (function(aConditions){
                    var jqSelf = $('#{$this->getId()}');
                    var oFields = {$this->buildJsonForFilterableColumnFields()};
                    var aRules = (jqSelf.{$this->getElementType()}('options').filterRules || []).slice();
                    var aSetFields = [];
                    aConditions.forEach(function(oCondition){
                        var sField = oFields[oCondition.expression];
                        // Only the first condition per column can be shown in the filter row
                        if (sField === undefined || aSetFields.indexOf(sField) !== -1) {
                            return;
                        }
                        if (oCondition.value === null || oCondition.value === undefined || String(oCondition.value) === '') {
                            return;
                        }
                        aSetFields.push(sField);
                        jqSelf.{$this->getElementType()}('addFilterRule', {
                            field: sField,
                            op: oCondition.comparator,
                            value: oCondition.value
                        });
                    });
                    aRules.forEach(function(oRule){
                        if (aSetFields.indexOf(oRule.field) === -1) {
                            jqSelf.{$this->getElementType()}('removeFilterRule', oRule.field);
                        }
                    });
                })({$aConditionsJs});

JS;
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsHeaderFiltersReset()
     */
    public function buildJsHeaderFiltersReset() : string
    {
        return "$('#{$this->getId()}').{$this->getElementType()}('removeFilterRule');";
    }
    
    /**
     * Returns a JSON array with the attribute aliases of all columns, that have a column filter
     * 
     * @return string
     */
    protected function buildJsonForFilterableColumnAliases() : string
    {
        return json_encode(array_keys(json_decode($this->buildJsonForFilterableColumnFields(), true)), JSON_UNESCAPED_UNICODE);
    }
    
    /**
     * Returns a JSON object with attribute aliases for keys and the corresponding column names for values
     * 
     * If multiple columns show the same attribute, the first one wins - just like when syncing the
     * advanced search with the column filters.
     * 
     * @return string
     */
    protected function buildJsonForFilterableColumnFields() : string
    {
        $fields = [];
        foreach ($this->getWidget()->getColumns() as $col) {
            if (! $col->isFilterable() || ! $col->isBoundToAttribute()) {
                continue;
            }
            if (array_key_exists($col->getAttributeAlias(), $fields)) {
                continue;
            }
            $fields[$col->getAttributeAlias()] = $col->getDataColumnName();
        }
        return json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT);
    }
    
    protected function buildJsEuiSetHeigthMax(iContainOtherWidgets $containerWidget, string $onChangeHeightJs = '') : string
    {
        $onChangeHeightJs .= "$('#{$this->getId()}').{$this->getElementType()}('resize');";
        return parent::buildJsEuiSetHeigthMax($containerWidget, $onChangeHeightJs);
    }
    
    /**
     *
     * @return string
     */
    protected function buildJsResize() : string
    {
        // WORKAROUND for tables with filters in header being to high inside a tab (e.g. attributes in meta
        // object editor) and every time when the header is expanded. For some reason the first resize will 
        // produce a wrong height while a second async resize will correct it. A single async resize does not 
        // work either...
        return "$('#{$this->getId()}').datagrid('resize'); setTimeout(function(){ $('#{$this->getId()}').datagrid('resize'); }, 0);";
    }
    
    /**
     * 
     * @param DataColumn[] $cols
     * @return string
     */
    protected function buildJsCellMerger(array $cols) : string
    {
        if (empty($cols)) {
            return '';
        }
        $fieldsToMerge = [];
        foreach ($cols as $col) {
            $fieldsToMerge[] = $col->getDataColumnName();
        }
        $fieldsToMerge = json_encode($fieldsToMerge);
        
        $output = <<<JS
        
        (function(jqSelf){
			var fields = {$fieldsToMerge};
			var aRows = jqSelf.datagrid('getRows');
            var iRowCnt = aRows.length;
			var oRow, iSpan, sField;
            if (! iRowCnt) return;
			for (var iF = 0; iF < fields.length; iF++){
				sField = fields[iF];
	            for(var iR = 0; iR < iRowCnt; iR++){
					oRow = aRows[iR];
					iSpan = 1;
					while(iR + iSpan < iRowCnt && aRows[iR+iSpan][sField] === oRow[sField]) {
						iSpan++;
					}
					if (iSpan === 1) {
						continue;
					}
	                jqSelf.datagrid('mergeCells',{
	                    index: iR,
	                    field: sField,
	                    rowspan: iSpan
	                });
					iR = iR + iSpan - 1;
	            }
			}
        })($(this));
JS;
        return $output;
    }
}