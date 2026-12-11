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
        $options = $widget->getSelectableOptions();
        $map = $widget->getReachableStateIds();
        $value = $widget->getValueWithDefaults();
        $reachable = $map[(is_scalar($value) && ! is_bool($value)) ? (string) $value : ''] ?? null;
        if ($reachable === null) {
            return $options;
        }
        return array_filter($options, function($key) use ($reachable) {
            $key = (string) $key;
            return $key === '' 
                || $key === EXF_LOGICAL_NULL 
                || ! empty(array_intersect(array_map('trim', explode(',', $key)), $reachable));
        }, ARRAY_FILTER_USE_KEY);
    }
}
