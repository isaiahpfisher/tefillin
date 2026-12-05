import { Form, Head } from '@inertiajs/react';
import PracticeController from '@/actions/App/Http/Controllers/Settings/PracticeController';
import { GradingModeField } from '@/components/grading-mode';
import type { GradingMode } from '@/components/grading-mode';
import { PassingScore } from '@/components/passing-score';
import { NewPerDayField, ReviewPaceField } from '@/components/schedule-fields';
import type { ReviewPace } from '@/components/schedule-fields';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { errorProps } from '@/lib/utils';

type Props = {
    translations: { id: number; code: string; name: string }[];
    settings: {
        default_translation_id: number | null;
        grading_mode: GradingMode;
        threshold: number;
        live_feedback: boolean;
        auto_end_seconds: number;
        stall_seconds: number;
        new_per_day: number;
        review_pace: ReviewPace;
    };
    usage: {
        used_seconds: number;
        allowance_seconds: number;
        exhausted: boolean;
    };
};

export default function Practice({ translations, settings, usage }: Props) {
    return (
        <>
            <Head title="Practice settings" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Practice"
                    description="Choose how your recitations are checked"
                />

                <Form
                    {...PracticeController.update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-8"
                >
                    {({ processing, errors }) => (
                        <>
                            {translations.length > 1 ? (
                                <div className="grid gap-2">
                                    <Label htmlFor="default_translation_id">
                                        Default translation
                                    </Label>
                                    <Select
                                        name="default_translation_id"
                                        defaultValue={String(
                                            settings.default_translation_id,
                                        )}
                                    >
                                        <SelectTrigger
                                            id="default_translation_id"
                                            {...errorProps(
                                                'default_translation_id',
                                                errors.default_translation_id,
                                            )}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {translations.map((translation) => (
                                                <SelectItem
                                                    key={translation.id}
                                                    value={String(
                                                        translation.id,
                                                    )}
                                                >
                                                    {translation.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <p className="text-sm text-muted-foreground">
                                        Selected first when you add scripture.
                                    </p>
                                    <InputError
                                        id="default_translation_id-error"
                                        message={errors.default_translation_id}
                                    />
                                </div>
                            ) : (
                                <input
                                    type="hidden"
                                    name="default_translation_id"
                                    value={
                                        settings.default_translation_id ?? ''
                                    }
                                />
                            )}

                            <GradingModeField
                                mode={settings.grading_mode}
                                error={errors.grading_mode}
                            />

                            <PassingScore
                                threshold={settings.threshold}
                                error={errors.threshold}
                            />

                            <div className="grid gap-2">
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="live_feedback"
                                        name="live_feedback"
                                        value="1"
                                        defaultChecked={settings.live_feedback}
                                        className="mt-0.5"
                                    />
                                    <div className="grid gap-1">
                                        <Label htmlFor="live_feedback">
                                            Show live feedback
                                        </Label>
                                        <p className="text-sm text-muted-foreground">
                                            See the words heard and how far
                                            through you are as you recite. If
                                            this is off, you’ll need to end each
                                            recitation yourself.
                                        </p>
                                    </div>
                                </div>
                                <InputError message={errors.live_feedback} />
                            </div>

                            <div className="grid gap-6 border-t pt-6">
                                <Heading
                                    variant="small"
                                    title="Schedule"
                                    description="What Today asks of you"
                                />
                                <NewPerDayField
                                    value={settings.new_per_day}
                                    error={errors.new_per_day}
                                />
                                <ReviewPaceField
                                    pace={settings.review_pace}
                                    error={errors.review_pace}
                                />
                            </div>

                            <div className="grid gap-4 border-t pt-6">
                                <Heading
                                    variant="small"
                                    title="Advanced"
                                    description="Change how long Tefillin waits when you go quiet"
                                />

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="auto_end_seconds">
                                            End after (seconds)
                                        </Label>
                                        <Input
                                            id="auto_end_seconds"
                                            {...errorProps(
                                                'auto_end_seconds',
                                                errors.auto_end_seconds,
                                            )}
                                            name="auto_end_seconds"
                                            type="number"
                                            min={1}
                                            max={5}
                                            required
                                            defaultValue={
                                                settings.auto_end_seconds
                                            }
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Silence after your last word, 1–5
                                            seconds.
                                        </p>
                                        <InputError
                                            id="auto_end_seconds-error"
                                            message={errors.auto_end_seconds}
                                        />
                                    </div>

                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="stall_seconds">
                                            Ask “Still going?” after (seconds)
                                        </Label>
                                        <Input
                                            id="stall_seconds"
                                            {...errorProps(
                                                'stall_seconds',
                                                errors.stall_seconds,
                                            )}
                                            name="stall_seconds"
                                            type="number"
                                            min={10}
                                            max={60}
                                            required
                                            defaultValue={
                                                settings.stall_seconds
                                            }
                                        />
                                        <p className="text-sm text-muted-foreground">
                                            Silence before you’ve finished,
                                            10–60 seconds.
                                        </p>
                                        <InputError
                                            id="stall_seconds-error"
                                            message={errors.stall_seconds}
                                        />
                                    </div>
                                </div>
                            </div>

                            <Button
                                disabled={processing}
                                data-test="update-practice-button"
                            >
                                Save
                            </Button>
                        </>
                    )}
                </Form>
            </div>

            <UsageToday usage={usage} />
        </>
    );
}

function UsageToday({ usage }: { usage: Props['usage'] }) {
    const usedMinutes = Math.ceil(usage.used_seconds / 60);
    const allowanceMinutes = Math.round(usage.allowance_seconds / 60);
    const percent = Math.min(
        100,
        (usage.used_seconds / usage.allowance_seconds) * 100,
    );

    return (
        <div className="space-y-4">
            <Heading
                variant="small"
                title="Usage today"
                description="The recording time you have each day"
            />

            <div
                role="meter"
                aria-label="Recording time used today"
                aria-valuemin={0}
                aria-valuemax={allowanceMinutes}
                aria-valuenow={Math.min(usedMinutes, allowanceMinutes)}
                className="h-2 overflow-hidden rounded-sm bg-muted"
            >
                <div
                    className="h-full bg-primary"
                    style={{ width: `${percent}%` }}
                />
            </div>

            <p className="text-sm text-muted-foreground">
                {usedMinutes} of {allowanceMinutes} minutes used.{' '}
                {usage.exhausted
                    ? 'You’ve used today’s allowance. It resets at 4:00 AM.'
                    : 'Resets at 4:00 AM.'}
            </p>
        </div>
    );
}
