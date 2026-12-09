/**
 * Add / remove button of a repeating row (field options, conditional logic
 * rules, pricing options): one square bordered button as tall as the row's
 * inputs (36px), a + or - icon, a red hover on remove and a green one on add.
 *
 * @since WPUF_SINCE
 */
import { cn } from '@wedevs/plugin-ui';
import { Minus, Plus } from 'lucide-react';
import Button from './Button';

/**
 * @param {Object} props
 * @param {string} props.action      add|remove
 * @param {string} props.label       Accessible name ("Add option", "Remove condition").
 * @param {string} [props.className] Extra classes (hooks such as wpuf-repeater-add).
 */
export default function RowActionButton( { action, label, className, ...props } ) {
    const add = 'add' === action;
    const Icon = add ? Plus : Minus;

    return (
        <Button
            variant="secondary"
            size="md"
            aria-label={ label }
            className={ cn(
                'w-9 shrink-0 px-0 text-gray-500',
                add ? 'enabled:hover:border-primary enabled:hover:text-primary' : 'enabled:hover:border-red-300 enabled:hover:bg-red-50 enabled:hover:text-red-600',
                className
            ) }
            { ...props }
        >
            <Icon className="size-4" aria-hidden="true" />
        </Button>
    );
}
