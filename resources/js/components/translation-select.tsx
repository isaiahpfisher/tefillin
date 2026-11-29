import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type Translation = { id: number; code: string; name?: string };

// A form field for the translation. With only one, there's nothing to choose.
export function TranslationSelect({
    translations,
    defaultId,
}: {
    translations: Translation[];
    defaultId: number | null;
}) {
    if (translations.length <= 1) {
        return (
            <input
                type="hidden"
                name="translation_id"
                value={defaultId ?? ''}
            />
        );
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor="translation_id">Translation</Label>
            <Select name="translation_id" defaultValue={String(defaultId)}>
                <SelectTrigger id="translation_id" className="w-full sm:w-28">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {translations.map((translation) => (
                        <SelectItem
                            key={translation.id}
                            value={String(translation.id)}
                        >
                            {translation.code}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
