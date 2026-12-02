<?php
namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Facades\AbstractAjaxFacade\Elements\JsFileContentEncoderTrait;
use exface\Core\Widgets\FileUploader;

/**
 * A single-file input whose value is the encoded file contents, not the local filename.
 *
 * @method FileUploader getWidget()
 */
class EuiFileUploader extends EuiInput
{
    use JsFileContentEncoderTrait;

    /**
     * {@inheritDoc}
     * @see EuiInput::getElementType()
     */
    public function getElementType() : ?string
    {
        return null;
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildHtml()
     */
    public function buildHtml()
    {
        $widget = $this->getWidget();
        $accept = $this->escapeString(implode(',', array_map(fn ($extension) => '.' . $extension, $this->getAllowedExtensions())), false, true);
        $value = $this->escapeString($widget->getValueWithDefaults(), false, true);
        $disabled = $widget->isDisabled() || $widget->isReadonly() ? 'disabled' : '';
        $required = $widget->isRequired() ? 'required' : '';
        return $this->buildHtmlLabelWrapper(<<<HTML
    <input id="{$this->getId()}" type="hidden" value="{$value}" {$required}>
    <input id="{$this->getId()}_file" type="file" accept="{$accept}" style="width:100%;" {$disabled}>
HTML);
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJs()
     */
    public function buildJs()
    {
        $widget = $this->getWidget();
        $extensions = $this->getAllowedExtensions();
        $extensionsJs = json_encode($extensions, JSON_THROW_ON_ERROR);
        $maxBytesJs = json_encode($widget->getMaxFileSizeBytes(), JSON_THROW_ON_ERROR);
        $translator = $this->getWorkbench()->getCoreApp()->getTranslator();
        $extensionErrorJs = $this->escapeString($translator->translate('WIDGET.UPLOADER.ERROR_EXTENSION_NOT_ALLOWED', ['%extensions%' => implode(', ', $extensions)]), true, false);
        $sizeErrorJs = $this->escapeString($translator->translate('WIDGET.UPLOADER.ERROR_FILE_TOO_BIG', ['%mb%' => $widget->getMaxFileSizeBytes() / 1024 / 1024]), true, false);
        $readErrorJs = $this->escapeString($translator->translate('WIDGET.IMAGEGALLERY.ERROR_PREPARE_UPLOAD'), true, false);
        $encoderJs = $this->buildJsFileContentEncoder($widget->getValueDataType(), 'oReader.result', 'oFile.type');
        return <<<JS
    $('#{$this->getId()}_file').off('change.exfFileUploader').on('change.exfFileUploader', function() {
        const domPicker = this;
        const jqValue = $('#{$this->getId()}');
        const oFile = domPicker.files[0];
        const aExtensions = {$extensionsJs};
        const iMaxBytes = {$maxBytesJs};
        jqValue.removeData('_exfFileReader').val('');
        if (!oFile) {
            jqValue.trigger('change');
            return;
        }
        let sError;
        if (aExtensions.length && !aExtensions.includes(oFile.name.split('.').slice(1).pop()?.toLowerCase())) {
            sError = {$extensionErrorJs};
        }
        if (iMaxBytes > 0 && oFile.size > iMaxBytes) {
            sError = {$sizeErrorJs};
        }
        if (sError) {
            domPicker.value = '';
            jqValue.trigger('change');
            {$this->buildJsShowError('sError')}
            return;
        }
        const oReader = new FileReader();
        jqValue.data('_exfFileReader', oReader).trigger('change');
        oReader.onload = function() {
            if (jqValue.data('_exfFileReader') !== oReader || !domPicker.isConnected) {
                return;
            }
            jqValue.removeData('_exfFileReader').val({$encoderJs}).trigger('change');
        };
        oReader.onerror = oReader.onabort = function() {
            if (jqValue.data('_exfFileReader') !== oReader) {
                return;
            }
            jqValue.removeData('_exfFileReader');
            domPicker.value = '';
            console.error('Could not read the selected file.', oReader.error);
            {$this->buildJsShowError($readErrorJs)}
        };
        oReader.readAsBinaryString(oFile);
    });
    {$this->buildJsEventScripts()}
JS;
    }

    /**
     * Wires normal input events without initializing an EasyUI textbox or validation plugin.
     *
     * {@inheritDoc}
     * @see EuiInput::buildJsEventScripts()
     */
    protected function buildJsEventScripts()
    {
        return $this->buildJsOnChangeHandler() . EuiValue::buildJsEventScripts();
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJsValueSetterMethod()
     */
    public function buildJsValueSetterMethod($value)
    {
        return "removeData('_exfFileReader').each(function() { $('#{$this->getId()}_file').val(''); }).val({$value}).trigger('change')";
    }

    /**
     * {@inheritDoc}
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsResetter()
     */
    public function buildJsResetter() : string
    {
        if ($this->getWidget()->getValueWidgetLink() !== null) {
            return '';
        }
        return $this->buildJsValueSetter($this->escapeString($this->getWidget()->getValueWithDefaults(), true, false));
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJsValidator()
     */
    public function buildJsValidator(?string $valJs = null) : string
    {
        return "(!$('#{$this->getId()}').data('_exfFileReader') && (" . parent::buildJsValidator($valJs) . '))';
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJsRequiredGetter()
     */
    protected function buildJsRequiredGetter() : string
    {
        return "$('#{$this->getId()}').prop('required')";
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJsSetRequired()
     */
    protected function buildJsSetRequired(bool $required) : string
    {
        return "$('#{$this->getId()}').prop('required', " . ($required ? 'true' : 'false') . ');';
    }

    /**
     * {@inheritDoc}
     * @see EuiInput::buildJsSetDisabled()
     */
    public function buildJsSetDisabled(bool $trueOrFalse) : string
    {
        $disabledJs = $trueOrFalse || $this->getWidget()->isReadonly() ? 'true' : 'false';
        return "$('#{$this->getId()}_file').prop('disabled', {$disabledJs})";
    }

    /**
     * Returns normalized extensions for both the picker hint and the actual file validation.
     *
     * @return string[]
     */
    protected function getAllowedExtensions() : array
    {
        return array_values(array_filter(array_map(
            fn ($extension) => ltrim(strtolower($extension), '.'),
            preg_split('/[,\s]+/', $this->getWidget()->getAllowedExtensions(), -1, PREG_SPLIT_NO_EMPTY)
        )));
    }
}
