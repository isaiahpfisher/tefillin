import { usePage } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

const labels = {
    whisper: 'Fake transcription',
    esv: 'Fake ESV',
} as const;

// Shown only when a service is running without an API key, so it's
// obvious in development that transcripts and ESV text aren't real.
export function FakeServicesBadge() {
    const { fakeServices } = usePage().props;

    if (fakeServices.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-1 px-2 group-data-[collapsible=icon]:hidden">
            {fakeServices.map((service) => (
                <Badge
                    key={service}
                    variant="outline"
                    className="text-amber-700 dark:text-amber-400"
                >
                    <FlaskConical />
                    {labels[service]}
                </Badge>
            ))}
        </div>
    );
}
