import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/DocumentController';
import { DocumentEditor, draftSection } from '@/components/document-editor';
import Heading from '@/components/heading';
import { show } from '@/routes/documents';
import { index as library } from '@/routes/library';

type Props = {
    id: number;
    title: string;
    sections: {
        id: number;
        title: string | null;
        units: {
            id: number;
            prompt: string | null;
            recitation_text: string;
            scheduled: boolean;
        }[];
    }[];
};

export default function EditDocument({
    id,
    title: savedTitle,
    sections: savedSections,
}: Props) {
    const [title, setTitle] = useState(savedTitle);
    const [sections, setSections] = useState(() =>
        savedSections.map(draftSection),
    );

    return (
        <>
            <Head title={`Edit ${savedTitle}`} />

            <div className="w-full space-y-6 p-4 sm:p-6">
                <div>
                    <Link
                        href={show(id)}
                        className="mb-3 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        {savedTitle}
                    </Link>
                    <Heading
                        title="Edit this text"
                        description="An edited item keeps its schedule and past recitations. Splitting or merging makes new items, which start with no history."
                    />
                </div>

                <DocumentEditor
                    title={title}
                    onTitleChange={setTitle}
                    sections={sections}
                    onSectionsChange={setSections}
                    submit={(data, options) =>
                        router.patch(
                            DocumentController.update.url(id),
                            data,
                            options,
                        )
                    }
                    onBack={() => router.visit(show(id))}
                    backLabel="Cancel"
                />
            </div>
        </>
    );
}

EditDocument.layout = {
    breadcrumbs: [{ title: 'Library', href: library() }],
};
