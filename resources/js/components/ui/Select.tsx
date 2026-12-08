import { forwardRef, type SelectHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import { ChevronDown } from 'lucide-react';

type SelectProps = SelectHTMLAttributes<HTMLSelectElement> & {
    onValueChange?: (value: string | null) => void;
};

type SelectTriggerProps = SelectHTMLAttributes<HTMLSelectElement>;
type SelectContentProps = React.HTMLAttributes<HTMLDivElement>;
type SelectItemProps = React.OptionHTMLAttributes<HTMLOptionElement> & {
    value?: string;
    disabled?: boolean;
};
type SelectValueProps = React.HTMLAttributes<HTMLSpanElement>;
type SelectLabelProps = React.HTMLAttributes<HTMLLabelElement>;
type SelectGroupProps = React.HTMLAttributes<HTMLDivElement>;
type SelectSeparatorProps = React.HTMLAttributes<HTMLHRElement>;

const Select = forwardRef<HTMLSelectElement, SelectProps>(
    ({ className, children, onValueChange, ...props }, ref) => {
        const handleChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
            onValueChange?.(e.target.value);
        };

        return (
            <select
                ref={ref}
                onChange={handleChange}
                className={cn(
                    'h-11 w-full rounded-xl border border-border bg-input px-3.5 pr-10 text-sm text-foreground shadow-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60 appearance-none',
                    className,
                )}
                {...props}
            >
                {children}
                <div className="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-muted-foreground">
                    <ChevronDown className="h-4 w-4" />
                </div>
            </select>
        );
    },
);

Select.displayName = 'Select';

const SelectTrigger = forwardRef<HTMLSelectElement, SelectTriggerProps>((props, ref) => (
    <Select ref={ref} {...props} />
));
SelectTrigger.displayName = 'SelectTrigger';

const SelectContent = ({ children }: SelectContentProps) => <>{children}</>;
SelectContent.displayName = 'SelectContent';

const SelectItem = forwardRef<HTMLOptionElement, SelectItemProps>((props, ref) => (
    <option ref={ref} {...props} />
));
SelectItem.displayName = 'SelectItem';

const SelectValue = forwardRef<HTMLSpanElement, SelectValueProps & { placeholder?: string }>(({ children, placeholder, ...props }, ref) => (
    <span ref={ref} {...props}>
        {children ?? placeholder}
    </span>
));
SelectValue.displayName = 'SelectValue';

const SelectLabel = ({ children }: SelectLabelProps) => <label>{children}</label>;
SelectLabel.displayName = 'SelectLabel';

const SelectGroup = ({ children }: SelectGroupProps) => <>{children}</>;
SelectGroup.displayName = 'SelectGroup';

const SelectSeparator = () => <hr />;
SelectSeparator.displayName = 'SelectSeparator';

// Attach sub-components to Select
(Select as any).Trigger = SelectTrigger;
(Select as any).Content = SelectContent;
(Select as any).Item = SelectItem;
(Select as any).Value = SelectValue;
(Select as any).Label = SelectLabel;
(Select as any).Group = SelectGroup;
(Select as any).Separator = SelectSeparator;

export type { SelectProps };
export { Select, SelectTrigger, SelectContent, SelectItem, SelectValue, SelectLabel, SelectGroup, SelectSeparator };
