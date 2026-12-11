<?php
namespace exface\JEasyUIFacade\Facades\Elements;

/**
 * Renders a StateInputSelect as combobox offering only states reachable from the current one if `exclude_invalid_options` is set.
 * 
 * jEasyUI renders the widget with prefill data, so the current state is the value of the widget.
 * Without a value (new objects), the default state of the StateMachineBehavior is used.
 * 
 * @method \exface\Core\Widgets\StateInputSelect getWidget()
 */
class EuiStateInputSelect extends EuiInputSelect
{
    /**
     * 
     * {@inheritDoc}
     * @see \exface\JEasyUIFacade\Facades\Elements\EuiInputSelect::getSelectableOptions()
     */
    protected function getSelectableOptions() : array
    {
        $widget = $this->getWidget();
        $value = $widget->getValueWithDefaults();
        $currentState = (is_scalar($value) && ! is_bool($value)) ? (string) $value : null;
        return $widget->filterOptionsByState($widget->getSelectableOptions(), $currentState);
    }
}
