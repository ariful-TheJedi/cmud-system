import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type FormSelectOption = {
    value: string;
    label: string;
    disabled?: boolean;
};

type FormSelectProps = {
    value: string;
    onChange: (value: string) => void;
    options: FormSelectOption[];
    placeholder: string;
    required?: boolean;
    disabled?: boolean;
    invalid?: boolean;
};

/** Shared Radix select with a styled trigger and popover menu for Academy forms. */
export default function FormSelect({
    value,
    onChange,
    options,
    placeholder,
    required,
    disabled,
    invalid,
}: FormSelectProps) {
    return <Select value={value || undefined} onValueChange={onChange} required={required} disabled={disabled}>
        <SelectTrigger
            aria-invalid={invalid}
            className={`h-12 w-full rounded-xl border bg-white px-3.5 text-sm text-[#24364B] shadow-sm transition hover:border-slate-300 focus-visible:border-[#008295] focus-visible:ring-4 focus-visible:ring-[#008295]/10 data-[placeholder]:text-slate-400 ${invalid ? 'border-rose-300' : 'border-slate-200'}`}
        >
            <SelectValue placeholder={placeholder} />
        </SelectTrigger>
        <SelectContent className="z-[100] rounded-xl border-slate-200 bg-white p-1.5 shadow-xl">
            {options.map((option) => <SelectItem
                key={option.value}
                value={option.value}
                disabled={option.disabled}
                className="min-h-10 rounded-lg px-3 text-sm text-slate-700 focus:bg-[#E5F3F4] focus:text-[#1B365D]"
            >{option.label}</SelectItem>)}
        </SelectContent>
    </Select>;
}
