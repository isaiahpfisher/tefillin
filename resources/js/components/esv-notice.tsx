import { Link } from '@inertiajs/react';
import { copyright } from '@/routes';

// Crossway's notice and a link to esv.org, required on every screen that
// shows ESV text (§4.3). The full notice is on the copyright page.
export function EsvNotice() {
    return (
        <p className="text-xs text-muted-foreground">
            Scripture quotations marked “ESV” are from the ESV® Bible (The Holy
            Bible, English Standard Version®), © 2001 by Crossway, a publishing
            ministry of Good News Publishers. Used by permission. All rights
            reserved.{' '}
            <a
                href="https://www.esv.org"
                className="underline underline-offset-2 hover:text-foreground"
                target="_blank"
                rel="noreferrer"
            >
                www.esv.org
            </a>
            {' · '}
            <Link
                href={copyright()}
                className="underline underline-offset-2 hover:text-foreground"
            >
                Copyright
            </Link>
        </p>
    );
}
