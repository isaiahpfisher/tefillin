import { Head, Link, router, useHttp } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import type { ChangeEvent } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { DocumentEditor, draftSection } from '@/components/document-editor';
import type { DraftSection } from '@/components/document-editor';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index as library } from '@/routes/library';

const MAX_FILE_BYTES = 1024 * 1024;

type Proposal = {
    title: string | null;
    sections: {
        title: string | null;
        units: { prompt: string | null; recitation_text: string }[];
    }[];
};

export default function CreateDocument() {
    const [title, setTitle] = useState('');
    const [sections, setSections] = useState<DraftSection[] | null>(null);
    const http = useHttp<{ text: string }, Proposal>({ text: '' });
    const [fileError, setFileError] = useState<string | null>(null);

    const propose = () => {
        void http.post(DocumentController.split.url(), {
            onSuccess: (proposal: Proposal) => {
                setTitle((current) => current || (proposal.title ?? ''));
                setSections(proposal.sections.map(draftSection));
            },
        });
    };

    const chooseFile = async (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        setFileError(null);

        if (!file) {
            return;
        }

        if (!/\.(txt|md)$/i.test(file.name)) {
            setFileError('Choose a .txt or .md file.');
        } else if (file.size > MAX_FILE_BYTES) {
            setFileError('That file is too large. The limit is 1 MB.');
        } else {
            http.setData('text', await file.text());
            setTitle(
                (current) => current || file.name.replace(/\.(txt|md)$/i, ''),
            );
        }
    };

    return (
        <>
            <Head title="Add a custom text" />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div>
                    <Link
                        href={library()}
                        className="mb-3 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        Library
                    </Link>
                    <Heading
                        title="Add a custom text"
                        description={
                            sections === null
                                ? 'Catechisms, creeds, or anything else you want to memorize.'
                                : 'Check how the text was divided. Each item is reviewed on its own.'
                        }
                    />
                </div>

                {sections === null ? (
                    <div className="grid gap-4 rounded-lg border bg-card p-4">
                        <div className="grid gap-2">
                            <Label htmlFor="text">Paste your text</Label>
                            <Textarea
                                id="text"
                                value={http.data.text}
                                onChange={(event) =>
                                    http.setData('text', event.target.value)
                                }
                                rows={12}
                                placeholder={
                                    'Q. 1. What is the chief end of man?\nA. Man’s chief end is to glorify God, and to enjoy him forever.'
                                }
                                className="font-scripture"
                            />
                            <InputError message={http.errors.text} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="file">Or choose a file</Label>
                            <Input
                                id="file"
                                type="file"
                                accept=".txt,.md"
                                onChange={(event) => void chooseFile(event)}
                                className="h-auto"
                            />
                            <InputError message={fileError ?? undefined} />
                            <p className="text-sm text-muted-foreground">
                                A .txt or .md file, up to 1 MB.
                            </p>
                        </div>

                        <div>
                            <Button
                                type="button"
                                disabled={http.processing}
                                onClick={propose}
                            >
                                Continue
                            </Button>
                        </div>
                    </div>
                ) : (
                    <div className="space-y-6">
                        <DocumentEditor
                            title={title}
                            onTitleChange={setTitle}
                            sections={sections}
                            onSectionsChange={setSections}
                            submit={(data, options) =>
                                router.post(
                                    DocumentController.store.url(),
                                    data,
                                    options,
                                )
                            }
                            onBack={() => setSections(null)}
                            backLabel="Back to text"
                        />
                    </div>
                )}
            </div>
        </>
    );
}

CreateDocument.layout = {
    breadcrumbs: [{ title: 'Library', href: library() }],
};
