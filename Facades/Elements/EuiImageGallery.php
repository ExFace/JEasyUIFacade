<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Facades\AbstractAjaxFacade\Elements\SlickGalleryTrait;
use exface\Core\Facades\AbstractAjaxFacade\Elements\JsUploaderTrait;
use exface\Core\Widgets\Parts\Uploader;
use exface\Core\DataTypes\DateTimeDataType;
use exface\Core\Factories\DataTypeFactory;
use exface\Core\Facades\AbstractAjaxFacade\Formatters\JsDateFormatter;
use exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement;
use exface\Core\CommonLogic\DataSheets\DataColumn;
use exface\JEasyUIFacade\Facades\Elements\Traits\EuiDataElementTrait;

/**
 * Creates a jEasyUI Panel with a slick image slider for a DataimageGallery widget.
 * 
 * @author Andrej Kabachnik
 * 
 * @method \exface\Core\Widgets\ImageGallery getWidget()
 *        
 */
class EuiImageGallery extends EuiData
{    
    use SlickGalleryTrait;
    use JsUploaderTrait;
    use EuiDataElementTrait;
    
    public function buildHtmlHeadTags()
    {
        $headers = array_merge(parent::buildHtmlHeadTags(), $this->buildHtmlHeadTagsSlick());
        if ($editor = $this->getUploadEditorElement()) {
            $headers = array_merge($headers, $editor->buildHtmlHeadTags());
        }
        
        return $headers;
    }

    public function buildHtml()
    {
        $chart_panel_options = "title: '{$this->getCaption()}'";
        $this->addCarouselFeatureButtons($this->getWidget()->getToolbarMain()->getButtonGroupForSearchActions(), 1);
        $gridItemClass = $this->getMasonryItemClass() . ' exf-imagegallery exf-data-widget';
        if ($this->getWidget()->getHideHeader()) {
            $gridItemClass .= ' exf-data-hide-header';
        }
        $editorHtml = '';
        if ($editor = $this->getUploadEditorElement()) {
            $editor->getWidget()->setHideFooter(true);
            $editorHtml = '<div class="exf-gallery-upload-editor" style="display:none">' . $editor->buildHtml() . '</div>';
        }
        $panel = <<<HTML

<div class="exf-grid-item {$gridItemClass}" style="width:{$this->getWidth()};min-width:{$this->getMinWidth()};padding:{$this->getPadding()};box-sizing:border-box;">
    <div class="easyui-panel" style="height: auto; width: 100%" id="{$this->getIdOfSlick()}_wrapper" data-options="{$chart_panel_options}, onResize: function(){ {$this->getOnResizeScript()} }">
    	{$this->buildHtmlTableHeader()}
        <div style="height:{$this->getHeight()}; width: 100%">
    	   {$this->buildHtmlCarousel()}
        </div>
        {$editorHtml}
    </div>
</div>

HTML;
    
        return $panel;
    }

    function buildJs()
    {
        return <<<JS

    {$this->buildJsForPanel()}

    function {$this->buildJsFunctionPrefix()}_init(){
        {$this->buildJsSlickInit()}
        {$this->buildJsGalleryDoubleClickActions()}
        {$this->buildJsUploaderInit("$('#{$this->getIdOfSlick()}')")};
        {$this->buildJsGalleryUploadEditor()}
    }
    
    {$this->buildJsDataLoadFunction()}

    {$this->buildJsFunctionPrefix()}_init();
    setTimeout(function(){
        {$this->buildJsDataLoadFunctionName()}();
    }, 0);

JS;
    }

    /**
     * Runs configured double-click buttons in priority order, like the jEasyUI data table.
     */
    protected function buildJsGalleryDoubleClickActions() : string
    {
        $actionsJs = '';
        foreach ($this->getWidget()->getButtonsBoundToMouseAction(EXF_MOUSE_ACTION_DOUBLE_CLICK) as $button) {
            $clickFunction = $this->getFacade()->getElement($button)->buildJsClickFunctionName();
            $actionsJs .= "if ({$clickFunction}() !== false) { return; }\n";
        }
        if ($actionsJs === '') {
            return '';
        }

        return <<<JS
        $('#{$this->getIdOfSlick()}').on('dblclick.exfGalleryAction', '.slick-slide.imagecarousel-item', function(oEvent) {
            if ($(oEvent.target).closest('button').length) {
                return;
            }
            {$actionsJs}
        });
JS;
    }
    
    protected function buildJsDataLoaderOnLoaded(string $dataJs) : string
    {
        return '';
    }

    /**
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsDataSource()
     */
    public function buildJsDataLoadFunctionBody(string $oParamsJs = 'oParams') : string
    {
        $widget = $this->getWidget();
        
        return <<<JS

    // Don't load if already loading    
    if ($('#{$this->getIdOfSlick()}').data('_loading')) return;

	{$this->buildJsBusyIconShow()}
	
    $('#{$this->getIdOfSlick()}').data('_loading', 1);

	var param = {
       action: '{$widget->getLazyLoadingActionAlias()}',
	   resource: "{$widget->getPage()->getAliasWithNamespace()}",
	   element: "{$widget->getId()}",
	   object: "{$widget->getMetaObject()->getId()}"
    };

    var checkOnBeforeLoad = function(param){
        {$this->buildJsOnBeforeLoadScript('param')}
        {$this->buildJsOnBeforeLoadAddConfiguratorData('param')}
    }(param);

    if (checkOnBeforeLoad === false) {
        $('#{$this->getIdOfSlick()}').data('_loading', 0);
        {$this->buildJsBusyIconHide()}
        return;
    }

    param = $.extend(param, ({$oParamsJs} || {}));
	
	$.ajax({
       url: "{$this->getAjaxUrl()}",
       data: param,
       method: 'POST',
       success: function(json, sStatus, jqXHR){
			try {
                var carousel = $('#{$this->getIdOfSlick()}');

                {$this->buildJsLoadFilterHandleWidgetLinks('json')}
                    
                {$this->buildJsSlickSlidesFromData('carousel', 'json')}
                
            } finally {
				{$this->buildJsBusyIconHide()}
                $('#{$this->getIdOfSlick()}').data('_loading', 0);
			}
		},
		error: function(jqXHR, textStatus,errorThrown){
            {$this->buildJsBusyIconHide()}
	        $('#{$this->getIdOfSlick()}').data('_loading', 0);
            {$this->buildJsShowErrorAjax('jqXHR')}
		}
	});
	
JS;
    }
    
    /**
     *
     * @see SlickGalleryTrait::buildJsUploadSend()
     */
    protected function buildJsUploadSend(string $oParamsJs, string $onUploadCompleteJs, string $onUploadErrorJs, string $fnUploadProgressJs) : string
    {
        return <<<JS

                const oUploadData = {$oParamsJs}.data;
                {$this->buildJsLoadFilterHandleWidgetLinks('oUploadData')}

                $.ajax({
                    url: "{$this->getAjaxUrl()}",
                    data: $oParamsJs,
                    method: 'POST',
                    dataType: 'json',
                    xhr: function() {
                        const oXhr = $.ajaxSettings.xhr();
                        oXhr.upload?.addEventListener('progress', {$fnUploadProgressJs});
                        return oXhr;
                    },
                    success: function(json){
                        if (json && json.success !== undefined) {
                            {$onUploadCompleteJs}
                        } else {
                            {$onUploadErrorJs}
                            {$this->buildJsShowErrorAjax('jqXHR')}
                        }
            		},
            		error: function(jqXHR, textStatus,errorThrown){
                        {$onUploadErrorJs}
                        {$this->buildJsShowErrorAjax('jqXHR')}
            		}
            	});

JS;
    }

    /**
     * Opens the metadata editor next to the pending slide's edit button and updates the row locally.
     */
    protected function buildJsGalleryUploadEditor() : string
    {
        $editor = $this->getUploadEditorElement();
        if ($editor === null) {
            return '';
        }
        $translator = $this->getWorkbench()->getCoreApp()->getTranslator();
        $saveJs = $this->escapeString($translator->translate('ACTION.SAVEDATA.NAME'));
        $cancelJs = $this->escapeString($translator->translate('ACTION.GENERIC.CANCEL'));
        $titleJs = $this->escapeString($editor->getWidget()->getCaption());
        return <<<JS
        (function() {
            const jqGallery = $('#{$this->getIdOfSlick()}');
            const jqEditor = jqGallery.closest('#{$this->getIdOfSlick()}_wrapper').children('.exf-gallery-upload-editor');
            if (!jqEditor.length) {
                console.error('Missing upload editor for gallery {$this->getIdOfSlick()}');
                return;
            }
            let oEditedRow;
            let domAnchor;
            {$editor->buildJs()}
            const fnInitEditor = function() {
                jqEditor.dialog({
                    title: {$titleJs},
                    closed: true,
                    modal: false,
                    draggable: false,
                    resizable: false,
                    width: 420,
                    buttons: [{
                        text: {$cancelJs},
                        handler: function() { jqEditor.dialog('close'); }
                    }, {
                        text: {$saveJs},
                        handler: function() {
                            if (!{$editor->buildJsValidator()}) {
                                {$editor->buildJsValidationError()}
                                return;
                            }
                            $.extend(oEditedRow, ({$editor->buildJsDataGetter()}).rows[0]);
                            jqEditor.dialog('close');
                        }
                    }],
                    onClose: function() {
                        oEditedRow = null;
                        if (domAnchor?.isConnected) {
                            domAnchor.focus({preventScroll: true});
                        }
                        domAnchor = null;
                    }
                });
                jqGallery.data('_exfGalleryEditor', jqEditor);
            };
            jqGallery.off('click.exfGalleryEditor').on('click.exfGalleryEditor', '.exf-gallery-edit', function() {
                const iIndex = $(this).closest('.slick-slide').index();
                oEditedRow = jqGallery.data({$this->getJqDataProperty()})?.rows?.[iIndex];
                if (!oEditedRow) {
                    return;
                }
                domAnchor = this;
                if (!jqEditor.data('dialog')) {
                    fnInitEditor();
                }
                jqEditor.dialog('open');
                {$editor->buildJsResetter()};
                {$editor->buildJsDataSetter('{rows: [oEditedRow]}')};
                const jqWindow = jqEditor.dialog('dialog').addClass('exf-gallery-editor-popover');
                const oAnchor = domAnchor.getBoundingClientRect();
                const iHeight = jqWindow.outerHeight();
                const iLeft = Math.max(0, Math.min(oAnchor.left, window.innerWidth - jqWindow.outerWidth()));
                const bAbove = oAnchor.bottom + iHeight + 8 > window.innerHeight;
                const iTop = bAbove ? Math.max(0, oAnchor.top - iHeight - 8) : oAnchor.bottom + 8;
                jqWindow.toggleClass('exf-gallery-editor-above', bAbove)
                    .css('--exf-gallery-editor-anchor', (oAnchor.left + oAnchor.width / 2 - iLeft) + 'px');
                jqEditor.dialog('move', {left: window.scrollX + iLeft, top: window.scrollY + iTop});
            });
        })();
JS;
    }

    /**
     * {@inheritDoc}
     * @see AbstractJqueryElement::buildJsDestroy()
     */
    public function buildJsDestroy() : string
    {
        if ($this->getUploadEditorElement() === null) {
            return parent::buildJsDestroy();
        }

        return parent::buildJsDestroy() . <<<JS
        (function() {
            const jqGallery = $('#{$this->getIdOfSlick()}');
            const jqEditor = jqGallery.data('_exfGalleryEditor');
            if (jqEditor?.data('dialog')) {
                jqGallery.removeData('_exfGalleryEditor');
                jqEditor.dialog('destroy');
            }
        })();
JS;
    }
    
    /**
     *
     * @return JsDateFormatter
     */
    protected function getDateFormatter() : JsDateFormatter
    {
        return new JsDateFormatter(DataTypeFactory::createFromString($this->getWorkbench(), DateTimeDataType::class));
    }
    
    /**
     * Generates the acceptedFileTypes option with a corresponding regular expressions if allowed_extensions is set
     * for the widget
     *
     * @return string
     */
    protected function buildJsUploadAcceptedFileTypesFilter()
    {
        $uploader = $this->getWidget()->getUploader();
        if ($uploader->getAllowedFileExtensions()) {
            return 'acceptFileTypes: /(\.|\/)(' . str_replace(array(
                ',',
                ' '
            ), array(
                '|',
                ''
            ), $uploader->getAllowedFileExtensions()) . ')$/i,';
        } else {
            return '';
        }
    }
		   
    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildJsBusyIconShow()
     */
    public function buildJsBusyIconShow()
    {
        return $this->buildJsBusyIconHide() . "$('#{$this->getIdOfSlick()}').prepend('<div class=\"imagecarousel-loading\"><div class=\"datagrid-mask\" style=\"display:block\"></div><div class=\"datagrid-mask-msg\" style=\"display: block; left: 50%; height: 16px; margin-left: -107.555px; line-height: 16px;\"></div></div>');";
    }
    
    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiAbstractElement::buildJsBusyIconHide()
     */
    public function buildJsBusyIconHide()
    {
        return "$('#{$this->getIdOfSlick()} .imagecarousel-loading').remove();";
    }
    
    /**
     * 
     * @see JsUploaderTrait::getUploader()
     */
    protected function getUploader() : Uploader
    {
        return $this->getWidget()->getUploader();
    }
    
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiData::buildJsResize()
     */
    protected function buildJsResize() : string
    {
        return $this->buildJsResizeInnerWidget();
    }
}