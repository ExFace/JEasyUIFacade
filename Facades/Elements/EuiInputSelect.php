<?php

namespace exface\JEasyUIFacade\Facades\Elements;

use exface\Core\Factories\WidgetLinkFactory;

use exface\Core\Interfaces\Widgets\WidgetLinkCoordinateInterface;

use exface\Core\Interfaces\DataTypes\EnumDataTypeInterface;
use exface\Core\Widgets\InputSelect;

/**
 * The InputSelect widget will be rendered into a combobox in jEasyUI.
 *
 * @method InputSelect getWidget()
 *
 * @author Andrej Kabachnik
 *
 */
class EuiInputSelect extends EuiInput
{
    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInput::getElementType()
     */
    public function getElementType(): ?string
    {
        return 'combobox';
    }

    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInput::buildHtml()
     */
    public function buildHtml()
    {
        $widget = $this->getWidget();
        $options = '';
        $selected_vals = $this->getWidget()->getValuesWithDefaults();
        $selected_cnt = count($selected_vals);
        $multiselect = $this->getWidget()->getMultiSelect();
        $widgetValue = $this->getWidget()->getValueWithDefaults();
        foreach ($this->getSelectableOptions() as $value => $text) {
            if ($multiselect === true && $selected_cnt > 1 && $value !== '' && !is_null($value)) {
                $selected = in_array($value, $selected_vals);
            } else {
                $selected = strcasecmp($widgetValue ?? '', $value ?? '') == 0 ? true : false;
            }
            $options .= '
					<option value="' . $value . '"' . ($selected ? ' selected="selected"' : '') . '>' . $text . '</option>';
        }
        
        // Show a current value, that is not among the selectable options (hidden in the panel, see buildJsOptionHiddenFallback())
        $fallbackValue = $this->getFallbackValue();
        if ($fallbackValue !== null) {
            $options .= '
					<option value="' . htmlspecialchars($fallbackValue) . '" selected="selected">' . htmlspecialchars($this->getFallbackText($fallbackValue)) . '</option>';
        }

        $output = '	<select style="height: 100%; width: 100%;"
						name="' . $widget->getAttributeAlias() . '"  
						id="' . $this->getId() . '"  
						' . ($widget->isRequired() ? 'required="true" ' : '') . '
						' . ($widget->isDisabled() ? 'disabled="disabled" ' : '') . '>
						' . $options . '
					</select>
					';
        return $this->buildHtmlLabelWrapper($output);
    }

    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInput::buildJs()
     */
    public function buildJs()
    {
        // Instantiate the combobox via JS because otherwse all the initializer scripts would fail.
        return <<<JS
            $(function() {
                $('#{$this->getId()}').{$this->getElementType()}({
                    {$this->buildJsInitOptions()}
                });

			    // Initialize the live refs, enablers/disablers, etc.
                {$this->buildJsEventScripts()};
            });
            
JS;
    }

    /**
     * Diese Funktion prueft zunaechst ob das JEasyUi-Element auch vorhanden ist.
     * Wenn
     * ja wird es aufgerufen um den momentanen Wert zurueckzugeben, wenn nein wird die
     * jquery-Funktion .val() verwendet um einen Wert zurueckzugeben. Wird der value-
     * Getter aufgerufen bevor das Element initialisiert ist entsteht sonst ein Fehler.
     *
     * {@inheritdoc}
     *
     * @see \exface\Core\Facades\AbstractAjaxFacade\Elements\AbstractJqueryElement::buildJsValueGetter()
     */
    public function buildJsValueGetter(string|WidgetLinkCoordinateInterface|null $coord = null): string
    {
        $coord = WidgetLinkFactory::createCoordinateFromAnything($coord);
        $this->validateValueGetterCoordinate($coord);
        if ($this->getWidget()->getMultiSelect()) {
            $value_getter = <<<JS
return $("#{$this->getId()}").{$this->getElementType()}("getValues").join();
JS;
        } else {
            $value_getter = <<<JS
return $("#{$this->getId()}").{$this->getElementType()}("getValue");
JS;
        }

        $output = <<<JS

(function(){
	var jqself = $('#{$this->getId()}');
	if (jqself.data("{$this->getElementType()}")) {
		{$value_getter}
	} else {
        var value = '';
        $.each(jqself.children('option[selected=selected]'), function(){
            value += (value !== '' ? '{$this->getWidget()->getMultiSelectValueDelimiter()}' : '') + this.value;
        });
        return value;
	}
})()
JS;
        return $output;
    }

    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInput::buildJsDataOptions()
     */
    public function buildJsDataOptions()
    {
        $parentOptions = parent::buildJsDataOptions();

        $options = ($parentOptions ? $parentOptions . ',' : '') . <<<JS
        
            panelHeight: 'auto'
            {$this->buildJsOptionFormatter()}
            {$this->buildJsOptionMultiple()}
            {$this->buildJsOptionHeight()}
            {$this->buildJsOptionValue()}
            {$this->buildJsOptionHiddenFallback()}
            
JS;
        return rtrim(trim($options), ",");
    }
    
    /**
     * Returns the current value of a single-select if it is not among the selectable options (NULL otherwise)
     * 
     * @return string|NULL
     */
    protected function getFallbackValue() : ?string
    {
        $widget = $this->getWidget();
        if ($widget->getMultiSelect()) {
            return null;
        }
        $val = $widget->getValueWithDefaults();
        if ($val === null || $val === '' || is_array($val) || is_bool($val)) {
            return null;
        }
        $val = (string) $val;
        foreach (array_keys($this->getSelectableOptions()) as $key) {
            if (strcasecmp($val, (string) $key) === 0) {
                return null;
            }
        }
        return $val;
    }
    
    /**
     * Returns the options to render - override to customize them for the current context
     * 
     * @return array
     */
    protected function getSelectableOptions() : array
    {
        return $this->getWidget()->getSelectableOptions();
    }
    
    /**
     * Returns the label of a value from the enum data type or the value itself if there is no label
     * 
     * @param string $value
     * @return string
     */
    protected function getFallbackText(string $value) : string
    {
        $dataType = $this->getWidget()->getValueDataType();
        if ($dataType instanceof EnumDataTypeInterface) {
            $label = $dataType->getLabels()[$value] ?? null;
            if ($label !== null && $label !== '') {
                return (string) $label;
            }
        }
        return $value;
    }
    
    /**
     * Hides the fallback option in the drop-down panel, so it is displayed, but cannot be selected
     * 
     * @return string
     */
    protected function buildJsOptionHiddenFallback() : string
    {
        $fallbackValue = $this->getFallbackValue();
        if ($fallbackValue === null) {
            return '';
        }
        $valueJs = json_encode($fallbackValue);
        return <<<JS
            , onShowPanel: function() {
                var jqSelf = $(this);
                jqSelf.{$this->getElementType()}('options').finder.getEl(this, {$valueJs}).hide();
            }
JS;
    }
    
    protected function buildJsOptionFormatter() : string
    {
        $dataType = $this->getWidget()->getValueDataType();

        if ($dataType instanceof EnumDataTypeInterface) {
            $hints = $dataType->getValueHints();
            if (empty($hints)) return '';

            $hintsJson = json_encode($hints);
            return <<<JS
            , formatter: function (row) {
                let oHints = $hintsJson;
                return '<span title="' + oHints[row.value] + '">' + row.text + '</span>';
            }
JS;
        }
        return '';
    }

    /**
     *
     * @return string
     */
    protected function buildJsOptionMultiple(): string
    {
        // Enable multiselect. Make sure the "none" element is never selected and the selection is cleared when the user clicks on it.
        return $this->getWidget()->getMultiSelect() ? ", multiple:true, onShowPanel: function(){ $(this).{$this->getElementType()}('unselect',''); }, onSelect: function(record){ if(record.value == '') $(this).{$this->getElementType()}('clear'); }" : '';
    }

    protected function buildJsOptionHeight(): string
    {
        $widget = $this->getWidget();
        // Increase hight automatically for multiline selects
        return $widget->getHeight()->isRelative() && $widget->getHeight()->getValue() > 1 ? ", multiline:true" : '';
    }

    /**
     *
     * @return string
     */
    protected function buildJsOptionValue(): string
    {
        $vals = $this->getWidget()->getValues();
        if ($this->getWidget()->getMultiSelect() && count($vals) > 1) {
            return ", value:['" . implode("'" . $this->getWidget()->getMultiSelectValueDelimiter() . "'", $vals) . "']";
        }
        return '';
    }

    /**
     *
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInput::buildJsValidator()
     */
    public function buildJsValidator(?string $valJs = null): string
    {
        // The regular validator (calling `.combobox('isValid')`) throws an exception if called
        // too early - e.g. when checking required filters in a pages root data widget. It seems
        // the combogrid is not yet fully initialized although .combogrid is not undefined already.
        // The solution is to catch the particular error and to fall back to the generic JS validation
        // in this case.
        $regularValidatorJs = parent::buildJsValidator($valJs);
        if ($valJs !== null) {
            return $regularValidatorJs;
        }
        return <<<JS
function(){
                        try {
                            return ({$regularValidatorJs});
                        } catch (e) {
                            if (e.message === "Cannot read properties of undefined (reading 'textbox')") {
                                return ({$this->buildJsValidatorViaTrait($valJs)});
                            }
                            throw e;
                        }
                    }()
JS;
    }
}