import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type DashboardSelectOption = {
    value: string;
    label: string;
};

type DashboardSelectProps = {
    label: string;
    value: string;
    options: DashboardSelectOption[];
    onChange: (value: string) => void;
    className?: string;
};

/** Standardizes accessible select controls used across dashboard panels. */
export default function DashboardSelect({ label, value, options, onChange, className = '' }: DashboardSelectProps) {
    return (
        <label className={`flex items-center gap-2 text-[11px] font-medium text-slate-500 ${className}`}>
            <span>{label}</span>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger
                    aria-label={label}
                    className="h-8 min-w-28 max-w-48 rounded-lg border-slate-200 bg-white px-2.5 text-xs font-medium text-[#17375C] shadow-sm focus-visible:border-teal-600 focus-visible:ring-2 focus-visible:ring-teal-600/15"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent className="rounded-lg border-slate-200 bg-white">
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value} className="text-xs text-[#17375C]">
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </label>
    );
}
