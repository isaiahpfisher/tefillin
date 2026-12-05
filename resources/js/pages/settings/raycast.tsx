import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import RaycastController from '@/actions/App/Http/Controllers/Settings/RaycastController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/dates';

// oxfmt-ignore
type Props = {
    token: { created_on: string | null; last_used_on: string | null } | null;
    /** Only straight after it's made. It can't be shown again. */
    new_token: string | null;
    server: string;
};

export default function Raycast({ token, new_token, server }: Props) {
    return (
        <>
            <Head title="Raycast settings" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Raycast"
                    description="Recite from Raycast on your Mac: pick a verse or text from your library and say it, without opening the browser"
                />

                {new_token ? (
                    <NewToken token={new_token} server={server} />
                ) : token ? (
                    <p className="text-sm">
                        Raycast is signed in
                        {token.created_on &&
                            ` since ${formatDate(token.created_on)}`}
                        .{' '}
                        {token.last_used_on
                            ? `Last used ${formatDate(token.last_used_on)}.`
                            : 'It hasn’t been used yet.'}
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Make a sign-in token, then paste it into the Tefillin
                        extension’s preferences in Raycast.
                    </p>
                )}

                <div className="flex flex-wrap gap-3">
                    <Form {...RaycastController.store.form()}>
                        {({ processing }) => (
                            <Button
                                variant={token ? 'outline' : 'default'}
                                disabled={processing}
                            >
                                {token ? 'Make a new token' : 'Make a token'}
                            </Button>
                        )}
                    </Form>

                    {token && (
                        <Form {...RaycastController.destroy.form()}>
                            {({ processing }) => (
                                <Button variant="ghost" disabled={processing}>
                                    Sign Raycast out
                                </Button>
                            )}
                        </Form>
                    )}
                </div>

                {token && !new_token && (
                    <p className="text-sm text-muted-foreground">
                        A new token signs out the old one.
                    </p>
                )}
            </div>
        </>
    );
}

function NewToken({ token, server }: { token: string; server: string }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(token);
            setCopied(true);
        } catch {
            // Clipboard access was refused, so the user copies it by hand.
        }
    };

    return (
        <div className="space-y-4">
            <div className="grid gap-2">
                <Label htmlFor="raycast-token">Your token</Label>
                <div className="flex gap-2">
                    <Input
                        id="raycast-token"
                        readOnly
                        value={token}
                        onFocus={(event) => event.currentTarget.select()}
                        aria-describedby="raycast-token-help"
                    />
                    <Button type="button" variant="outline" onClick={copy}>
                        {copied ? 'Copied' : 'Copy'}
                    </Button>
                </div>
                <p
                    id="raycast-token-help"
                    className="text-sm text-muted-foreground"
                >
                    Copy it now. It won’t be shown again.
                </p>
            </div>

            <p className="text-sm">
                In Raycast, open the Tefillin extension’s preferences. Paste the
                token, and set the server to{' '}
                <span className="font-medium">{server}</span>.
            </p>
        </div>
    );
}
